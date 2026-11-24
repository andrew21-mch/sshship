package main

import (
	"bufio"
	"bytes"
	"context"
	"crypto/subtle"
	"crypto/tls"
	"crypto/x509"
	"encoding/json"
	"fmt"
	"io"
	"log/slog"
	"net"
	"net/http"
	"os"
	"os/signal"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"github.com/gorilla/websocket"
	"github.com/stackpilot/executor/internal/config"
	"github.com/stackpilot/executor/internal/deploy"
	"github.com/stackpilot/executor/internal/joblog"
	"github.com/stackpilot/executor/internal/migrate"
	"github.com/stackpilot/executor/internal/sshclient"
	"golang.org/x/crypto/ssh"
)

// ── Request structs ────────────────────────────────────────────────────────────

type sshTestReq struct {
	Host          string `json:"host"`
	Port          int    `json:"port"`
	SSHUser       string `json:"ssh_user"`
	SSHPrivateKey string `json:"ssh_private_key"`
	SSHKnownHosts string `json:"ssh_known_hosts"`
}

type execReq struct {
	Host           string `json:"host"`
	Port           int    `json:"port"`
	SSHUser        string `json:"ssh_user"`
	SSHPrivateKey  string `json:"ssh_private_key"`
	SSHKnownHosts  string `json:"ssh_known_hosts"`
	Script         string `json:"script"`
	TimeoutSeconds int    `json:"timeout_seconds"`
}

type terminalCredentials struct {
	Host          string `json:"host"`
	Port          int    `json:"port"`
	SSHUser       string `json:"ssh_user"`
	SSHPrivateKey string `json:"ssh_private_key"`
	SSHKnownHosts string `json:"ssh_known_hosts"`
}

// ── Job store ──────────────────────────────────────────────────────────────────

type jobRecord struct {
	Status string `json:"status"`
	Logs   string `json:"logs"`
	Error  string `json:"error,omitempty"`
	SHA    string `json:"sha,omitempty"`
	at     time.Time
}

// jobStore keeps recent job results for /status and /logs. Laravel's deployment record is the
// source of truth, so entries are bounded by count and age instead of growing forever.
type jobStore struct {
	mu    sync.Mutex
	data  map[string]jobRecord
	order []string
	max   int
	ttl   time.Duration
}

func newJobStore(max int, ttl time.Duration) *jobStore {
	return &jobStore{data: make(map[string]jobRecord), max: max, ttl: ttl}
}

func (s *jobStore) set(id string, r jobRecord) {
	s.mu.Lock()
	defer s.mu.Unlock()
	if s.data == nil {
		s.data = make(map[string]jobRecord)
	}
	r.at = time.Now()
	if _, exists := s.data[id]; !exists {
		s.order = append(s.order, id)
	}
	s.data[id] = r
	s.evictLocked()
}

func (s *jobStore) get(id string) (jobRecord, bool) {
	s.mu.Lock()
	defer s.mu.Unlock()
	s.evictLocked()
	r, ok := s.data[id]
	return r, ok
}

func (s *jobStore) evictLocked() {
	cutoff := time.Now().Add(-s.ttl)
	for len(s.order) > 0 {
		oldest := s.order[0]
		rec, ok := s.data[oldest]
		if ok && (s.max <= 0 || len(s.data) <= s.max) && (s.ttl <= 0 || rec.at.After(cutoff)) {
			return
		}
		delete(s.data, oldest)
		s.order = s.order[1:]
	}
}

// ── WebSocket upgrader ────────────────────────────────────────────────────────

var wsUpgrader = websocket.Upgrader{
	HandshakeTimeout: 10 * time.Second,
	CheckOrigin: func(r *http.Request) bool {
		// Token-based auth — origin check is done via the token
		return true
	},
}

// ── Terminal WebSocket message types ─────────────────────────────────────────

type wsMsg struct {
	Type string `json:"type"` // "data" | "resize"
	Data string `json:"data,omitempty"`
	Cols uint32 `json:"cols,omitempty"`
	Rows uint32 `json:"rows,omitempty"`
}

// ── Main ───────────────────────────────────────────────────────────────────────

func main() {
	cfg, err := config.Load()
	if err != nil {
		fmt.Fprintf(os.Stderr, "executor config: %v\n", err)
		os.Exit(1)
	}
	if cfg.SharedSecret == "" {
		slog.Error("EXECUTOR_SHARED_SECRET is required")
		os.Exit(1)
	}

	logHandler := slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{Level: slog.LevelInfo})
	slog.SetDefault(slog.New(logHandler))

	warnExecutorBindAddress(cfg.Addr)
	if len(cfg.AllowedSourceNets) > 0 {
		slog.Info("HTTP API source restriction enabled — only matching EXECUTOR_ALLOWED_SOURCE_CIDRS may call /deploy, /exec, /ssh-test, /status, /logs (not /ws/terminal or /health)")
	}
	if !cfg.ExecEnabled {
		slog.Info("POST /exec disabled — set EXECUTOR_EXEC_ENABLED=true to allow remote script execution (metrics, file browser, etc.)")
	}

	sem := make(chan struct{}, cfg.MaxConcurrent)
	store := newJobStore(500, 6*time.Hour)
	var live sync.Map // deployment_id → *joblog.Buffer while running

	mux := http.NewServeMux()

	// ── GET /health ────────────────────────────────────────────────────────────
	mux.HandleFunc("GET /health", func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusOK)
		_, _ = w.Write([]byte("ok\n"))
	})

	// ── POST /deploy ───────────────────────────────────────────────────────────
	mux.HandleFunc("POST /deploy", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, false) {
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]string{"error": "unauthorized"})
			return
		}
		body, err := io.ReadAll(io.LimitReader(r.Body, 4<<20))
		if err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]string{"error": "read body"})
			return
		}

		p, err := deploy.DecodeRequest(body)
		if err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]any{
				"error":        "invalid json",
				"detail":       err.Error(),
				"content_type": r.Header.Get("Content-Type"),
				"body_len":     len(body),
			})
			return
		}
		if err := p.Validate(cfg.CommandMaxLen); err != nil {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]string{"error": err.Error()})
			return
		}

		select {
		case sem <- struct{}{}:
			defer func() { <-sem }()
		default:
			writeJSON(w, http.StatusServiceUnavailable, map[string]string{"error": "capacity exceeded"})
			return
		}

		// Detached from the HTTP request: a dropped control-plane connection must not abort a half-applied deploy.
		ctx, cancel := context.WithTimeout(context.WithoutCancel(r.Context()), time.Duration(cfg.DeployTimeoutS)*time.Second)
		defer cancel()

		// Live log: /logs/{deployment_id} serves this buffer while the deploy is running.
		buf := &joblog.Buffer{}
		if p.DeploymentID != "" {
			live.Store(p.DeploymentID, buf)
			store.set(p.DeploymentID, jobRecord{Status: "running"})
		}
		res := deploy.RunWithLog(ctx, p, cfg.SSHRetries, buf)
		store.set(res.JobID, jobRecord{Status: res.Status, Logs: res.Logs, Error: res.Error, SHA: res.SHA})
		if p.DeploymentID != "" {
			live.Delete(p.DeploymentID)
		}

		writeJSON(w, http.StatusOK, map[string]any{
			"job_id": res.JobID,
			"status": res.Status,
			"logs":   res.Logs,
			"error":  res.Error,
			"sha":    res.SHA,
		})
	})

	// ── POST /migrate ──────────────────────────────────────────────────────────
	mux.HandleFunc("POST /migrate", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, false) {
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]string{"error": "unauthorized"})
			return
		}
		body, err := io.ReadAll(io.LimitReader(r.Body, 4<<20))
		if err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]string{"error": "read body"})
			return
		}

		req, err := migrate.DecodeRequest(body)
		if err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]any{
				"error":        "invalid json",
				"detail":       err.Error(),
				"content_type": r.Header.Get("Content-Type"),
				"body_len":     len(body),
			})
			return
		}
		if err := req.Validate(); err != nil {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]string{"error": err.Error()})
			return
		}

		select {
		case sem <- struct{}{}:
			defer func() { <-sem }()
		default:
			writeJSON(w, http.StatusServiceUnavailable, map[string]string{"error": "capacity exceeded"})
			return
		}

		ctx, cancel := context.WithTimeout(context.WithoutCancel(r.Context()), time.Duration(cfg.DeployTimeoutS)*time.Second)
		defer cancel()

		res := migrate.Run(ctx, req, cfg.SSHRetries)
		store.set(res.JobID, jobRecord{Status: res.Status, Logs: res.Logs, Error: res.Error})

		writeJSON(w, http.StatusOK, map[string]any{
			"job_id": res.JobID,
			"status": res.Status,
			"logs":   res.Logs,
			"error":  res.Error,
		})
	})

	// ── GET /status/{id} ──────────────────────────────────────────────────────
	mux.HandleFunc("GET /status/{id}", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, false) {
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]string{"error": "unauthorized"})
			return
		}
		id := r.PathValue("id")
		rec, ok := store.get(id)
		if !ok {
			http.NotFound(w, r)
			return
		}
		writeJSON(w, http.StatusOK, map[string]any{
			"job_id": id,
			"status": rec.Status,
			"error":  rec.Error,
		})
	})

	// ── GET /logs/{id} ────────────────────────────────────────────────────────
	mux.HandleFunc("GET /logs/{id}", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, false) {
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]string{"error": "unauthorized"})
			return
		}
		id := r.PathValue("id")
		// ?offset=N returns only bytes after N (cheap incremental polling on slow links).
		offset, _ := strconv.Atoi(r.URL.Query().Get("offset"))
		w.Header().Set("Content-Type", "text/plain; charset=utf-8")
		if v, ok := live.Load(id); ok {
			buf := v.(*joblog.Buffer)
			w.Header().Set("X-Log-Length", strconv.Itoa(buf.Len()))
			w.Header().Set("X-Job-Status", "running")
			_, _ = w.Write([]byte(buf.From(offset)))
			return
		}
		rec, ok := store.get(id)
		if !ok {
			http.NotFound(w, r)
			return
		}
		w.Header().Set("X-Log-Length", strconv.Itoa(len(rec.Logs)))
		w.Header().Set("X-Job-Status", rec.Status)
		logs := rec.Logs
		if offset > 0 && offset <= len(logs) {
			logs = logs[offset:]
		}
		_, _ = w.Write([]byte(logs))
	})

	// ── POST /exec ────────────────────────────────────────────────────────────
	mux.HandleFunc("POST /exec", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, true) {
			return
		}
		if !cfg.ExecEnabled {
			writeJSON(w, http.StatusForbidden, map[string]any{
				"ok":      false,
				"message": "exec disabled on this executor (EXECUTOR_EXEC_ENABLED=false)",
			})
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "message": "unauthorized"})
			return
		}
		var req execReq
		// Large scripts for remote file writes (base64 payload) — keep below reverse-proxy limits.
		if err := json.NewDecoder(io.LimitReader(r.Body, 4<<20)).Decode(&req); err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "invalid json"})
			return
		}
		if req.Host == "" || req.SSHUser == "" || req.SSHPrivateKey == "" || req.Script == "" {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"ok": false, "message": "missing fields"})
			return
		}
		if req.Port <= 0 {
			req.Port = 22
		}
		timeoutS := cfg.DeployTimeoutS
		if req.TimeoutSeconds > 0 && req.TimeoutSeconds < timeoutS {
			timeoutS = req.TimeoutSeconds
		}
		if timeoutS < 5 {
			timeoutS = 5
		}
		ctx, cancel := context.WithTimeout(r.Context(), time.Duration(timeoutS)*time.Second)
		defer cancel()
		c, err := sshclient.Dial(ctx, req.Host, req.Port, req.SSHUser, req.SSHPrivateKey, req.SSHKnownHosts, cfg.SSHRetries)
		if err != nil {
			writeJSON(w, http.StatusOK, map[string]any{"ok": false, "output": "", "message": err.Error()})
			return
		}
		defer c.Close()
		out, runErr := sshclient.RunScript(c, req.Script)
		if runErr != nil {
			writeJSON(w, http.StatusOK, map[string]any{
				"ok":      false,
				"output":  string(out),
				"message": runErr.Error(),
			})
			return
		}
		resp := map[string]any{"ok": true, "output": string(out)}
		if strings.TrimSpace(req.SSHKnownHosts) == "" {
			resp["host_key"] = sshclient.ObservedHostKey(req.Host, req.Port)
		}
		writeJSON(w, http.StatusOK, resp)
	})

	// ── POST /ssh-test ────────────────────────────────────────────────────────
	mux.HandleFunc("POST /ssh-test", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, false) {
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "message": "unauthorized"})
			return
		}
		var req sshTestReq
		if err := json.NewDecoder(io.LimitReader(r.Body, 1<<20)).Decode(&req); err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "invalid json"})
			return
		}
		if req.Host == "" || req.SSHUser == "" || req.SSHPrivateKey == "" {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"ok": false, "message": "missing fields"})
			return
		}
		if req.Port <= 0 {
			req.Port = 22
		}
		ctx, cancel := context.WithTimeout(r.Context(), 25*time.Second)
		defer cancel()
		c, err := sshclient.Dial(ctx, req.Host, req.Port, req.SSHUser, req.SSHPrivateKey, req.SSHKnownHosts, cfg.SSHRetries)
		if err != nil {
			writeJSON(w, http.StatusOK, map[string]any{"ok": false, "message": err.Error()})
			return
		}
		_ = c.Close()
		resp := map[string]any{"ok": true}
		if strings.TrimSpace(req.SSHKnownHosts) == "" {
			resp["host_key"] = sshclient.ObservedHostKey(req.Host, req.Port)
		}
		writeJSON(w, http.StatusOK, resp)
	})

	// ── POST /stream/docker ───────────────────────────────────────────────────
	// Streams docker logs (follow) as Server-Sent Events (SSE).
	mux.HandleFunc("POST /stream/docker", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, true) {
			return
		}
		if !cfg.ExecEnabled {
			writeJSON(w, http.StatusForbidden, map[string]any{
				"ok":      false,
				"output":  "",
				"message": "exec disabled on this executor (EXECUTOR_EXEC_ENABLED=false)",
			})
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "message": "unauthorized"})
			return
		}

		q := r.URL.Query()
		container := strings.TrimSpace(q.Get("container"))
		if container == "" {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "missing container"})
			return
		}
		tail := strings.TrimSpace(q.Get("tail"))
		if tail == "" {
			tail = "200"
		}

		var req execReq
		if err := json.NewDecoder(io.LimitReader(r.Body, 1<<20)).Decode(&req); err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "invalid json"})
			return
		}
		if req.Host == "" || req.SSHUser == "" || req.SSHPrivateKey == "" {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"ok": false, "message": "missing fields"})
			return
		}
		if req.Port <= 0 {
			req.Port = 22
		}

		ctx, cancel := context.WithTimeout(r.Context(), time.Duration(cfg.DeployTimeoutS)*time.Second)
		defer cancel()
		c, err := sshclient.Dial(ctx, req.Host, req.Port, req.SSHUser, req.SSHPrivateKey, req.SSHKnownHosts, cfg.SSHRetries)
		if err != nil {
			writeJSON(w, http.StatusOK, map[string]any{"ok": false, "message": err.Error()})
			return
		}
		defer c.Close()

		cmd := fmt.Sprintf("docker logs --follow --tail %s %s 2>&1", tail, shellQuote(container))
		streamSSE(w, r, c, cmd)
	})

	// ── POST /stream/journal ──────────────────────────────────────────────────
	mux.HandleFunc("POST /stream/journal", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, true) {
			return
		}
		if !cfg.ExecEnabled {
			writeJSON(w, http.StatusForbidden, map[string]any{
				"ok":      false,
				"output":  "",
				"message": "exec disabled on this executor (EXECUTOR_EXEC_ENABLED=false)",
			})
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "message": "unauthorized"})
			return
		}

		q := r.URL.Query()
		unit := strings.TrimSpace(q.Get("unit"))
		if unit == "" {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "missing unit"})
			return
		}
		lines := strings.TrimSpace(q.Get("lines"))
		if lines == "" {
			lines = "200"
		}

		var req execReq
		if err := json.NewDecoder(io.LimitReader(r.Body, 1<<20)).Decode(&req); err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "invalid json"})
			return
		}
		if req.Host == "" || req.SSHUser == "" || req.SSHPrivateKey == "" {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"ok": false, "message": "missing fields"})
			return
		}
		if req.Port <= 0 {
			req.Port = 22
		}

		ctx, cancel := context.WithTimeout(r.Context(), time.Duration(cfg.DeployTimeoutS)*time.Second)
		defer cancel()
		c, err := sshclient.Dial(ctx, req.Host, req.Port, req.SSHUser, req.SSHPrivateKey, req.SSHKnownHosts, cfg.SSHRetries)
		if err != nil {
			writeJSON(w, http.StatusOK, map[string]any{"ok": false, "message": err.Error()})
			return
		}
		defer c.Close()

		cmd := fmt.Sprintf("journalctl -u %s -f -n %s --no-pager 2>&1", shellQuote(unit), lines)
		streamSSE(w, r, c, cmd)
	})

	// ── POST /stream/pm2 ──────────────────────────────────────────────────────
	mux.HandleFunc("POST /stream/pm2", func(w http.ResponseWriter, r *http.Request) {
		if rejectIfSourceDisallowed(w, r, cfg.AllowedSourceNets, true) {
			return
		}
		if !cfg.ExecEnabled {
			writeJSON(w, http.StatusForbidden, map[string]any{
				"ok":      false,
				"output":  "",
				"message": "exec disabled on this executor (EXECUTOR_EXEC_ENABLED=false)",
			})
			return
		}
		if !checkAuth(r, cfg.SharedSecret) {
			writeJSON(w, http.StatusUnauthorized, map[string]any{"ok": false, "message": "unauthorized"})
			return
		}

		q := r.URL.Query()
		process := strings.TrimSpace(q.Get("process"))
		if process == "" {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "missing process"})
			return
		}
		lines := strings.TrimSpace(q.Get("lines"))
		if lines == "" {
			lines = "200"
		}

		var req execReq
		if err := json.NewDecoder(io.LimitReader(r.Body, 1<<20)).Decode(&req); err != nil {
			writeJSON(w, http.StatusBadRequest, map[string]any{"ok": false, "message": "invalid json"})
			return
		}
		if req.Host == "" || req.SSHUser == "" || req.SSHPrivateKey == "" {
			writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"ok": false, "message": "missing fields"})
			return
		}
		if req.Port <= 0 {
			req.Port = 22
		}

		ctx, cancel := context.WithTimeout(r.Context(), time.Duration(cfg.DeployTimeoutS)*time.Second)
		defer cancel()
		c, err := sshclient.Dial(ctx, req.Host, req.Port, req.SSHUser, req.SSHPrivateKey, req.SSHKnownHosts, cfg.SSHRetries)
		if err != nil {
			writeJSON(w, http.StatusOK, map[string]any{"ok": false, "message": err.Error()})
			return
		}
		defer c.Close()

		cmd := fmt.Sprintf("pm2 logs %s --lines %s --raw 2>&1", shellQuote(process), lines)
		streamSSE(w, r, c, cmd)
	})

	// ── GET /ws/terminal ─────────────────────────────────────────────────────
	// Browser connects with ?token=<one-time-token>.
	// We call Laravel to exchange the token for SSH credentials, then open a PTY.
	mux.HandleFunc("GET /ws/terminal", func(w http.ResponseWriter, r *http.Request) {
		token := r.URL.Query().Get("token")
		if token == "" {
			http.Error(w, "missing token", http.StatusUnauthorized)
			return
		}

		creds, err := fetchTerminalCreds(token, cfg)
		if err != nil {
			slog.Warn("terminal auth failed", "err", err)
			http.Error(w, "unauthorized", http.StatusUnauthorized)
			return
		}

		conn, err := wsUpgrader.Upgrade(w, r, nil)
		if err != nil {
			slog.Warn("ws upgrade failed", "err", err)
			return
		}
		defer conn.Close()

		wsSend := func(msgType, data string) {
			b, _ := json.Marshal(map[string]string{"type": msgType, "data": data})
			_ = conn.WriteMessage(websocket.TextMessage, b)
		}

		ctx, cancel := context.WithTimeout(context.Background(), 30*time.Second)
		sshConn, err := sshclient.Dial(ctx, creds.Host, creds.Port, creds.SSHUser, creds.SSHPrivateKey, creds.SSHKnownHosts, 2)
		cancel()
		if err != nil {
			wsSend("error", "SSH connection failed: "+err.Error())
			return
		}
		defer sshConn.Close()

		session, err := sshConn.NewSession()
		if err != nil {
			wsSend("error", "Session creation failed: "+err.Error())
			return
		}
		defer session.Close()

		modes := ssh.TerminalModes{
			ssh.ECHO:          1,
			ssh.TTY_OP_ISPEED: 14400,
			ssh.TTY_OP_OSPEED: 14400,
		}
		if err := session.RequestPty("xterm-256color", 24, 80, modes); err != nil {
			wsSend("error", "PTY request failed: "+err.Error())
			return
		}

		stdinPipe, err := session.StdinPipe()
		if err != nil {
			wsSend("error", "Stdin pipe failed")
			return
		}
		stdoutPipe, err := session.StdoutPipe()
		if err != nil {
			wsSend("error", "Stdout pipe failed")
			return
		}
		stderrPipe, err := session.StderrPipe()
		if err != nil {
			wsSend("error", "Stderr pipe failed")
			return
		}

		if err := session.Shell(); err != nil {
			wsSend("error", "Shell start failed: "+err.Error())
			return
		}

		// sshDone is closed when both SSH output pipes reach EOF (i.e. the shell exited).
		sshDone := make(chan struct{})

		// SSH → WebSocket output relay
		relayDone := make(chan struct{}, 2)
		relay := func(r io.Reader) {
			defer func() { relayDone <- struct{}{} }()
			buf := make([]byte, 4096)
			for {
				n, err := r.Read(buf)
				if n > 0 {
					wsSend("output", string(buf[:n]))
				}
				if err != nil {
					return
				}
			}
		}
		go relay(stdoutPipe)
		go relay(stderrPipe)

		// Close the WebSocket once both SSH pipes are drained so the browser
		// sees a clean disconnect when the user runs `exit`.
		go func() {
			<-relayDone
			<-relayDone
			close(sshDone)
			// Send a normal close frame; the browser ws.onclose will fire.
			_ = conn.WriteMessage(websocket.CloseMessage,
				websocket.FormatCloseMessage(websocket.CloseNormalClosure, "shell exited"))
			conn.Close()
		}()

		// WebSocket → SSH stdin / resize
		conn.SetReadDeadline(time.Now().Add(30 * time.Minute))
		for {
			_, raw, err := conn.ReadMessage()
			if err != nil {
				break
			}
			var msg wsMsg
			if err := json.Unmarshal(raw, &msg); err != nil {
				continue
			}
			switch msg.Type {
			case "data":
				_, _ = stdinPipe.Write([]byte(msg.Data))
			case "resize":
				if msg.Cols > 0 && msg.Rows > 0 {
					_ = session.WindowChange(int(msg.Rows), int(msg.Cols))
				}
			case "ping":
				conn.SetReadDeadline(time.Now().Add(30 * time.Minute))
			}
		}

		stdinPipe.Close()
		session.Close()
		<-sshDone // wait for relay goroutines to finish (already done if SSH exited first)
	})

	// ── Server ─────────────────────────────────────────────────────────────────
	srv := &http.Server{
		Addr:              cfg.Addr,
		Handler:           withLogging(mux),
		ReadHeaderTimeout: 10 * time.Second,
	}
	tlsOn := cfg.TLSCertFile != "" && cfg.TLSKeyFile != ""
	if tlsOn {
		srv.TLSConfig = executorTLSConfig(cfg.TLSClientCAFile)
	}

	go func() {
		slog.Info("executor listening", "addr", cfg.Addr, "tls", tlsOn, "mtls", cfg.TLSClientCAFile != "")
		var err error
		if tlsOn {
			err = srv.ListenAndServeTLS(cfg.TLSCertFile, cfg.TLSKeyFile)
		} else {
			err = srv.ListenAndServe()
		}
		if err != nil && err != http.ErrServerClosed {
			slog.Error("server error", "err", err.Error())
			os.Exit(1)
		}
	}()

	ch := make(chan os.Signal, 1)
	signal.Notify(ch, syscall.SIGINT, syscall.SIGTERM)
	<-ch
	_ = srv.Close()
}

// ── Helpers ───────────────────────────────────────────────────────────────────

// fetchTerminalCreds calls Laravel to exchange a one-time token for SSH credentials.
func fetchTerminalCreds(token string, cfg config.Config) (*terminalCredentials, error) {
	body, _ := json.Marshal(map[string]string{"token": token})
	req, _ := http.NewRequest("POST", cfg.ControlPlaneURL+"/api/internal/terminal/credentials", bytes.NewReader(body))
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Authorization", "Bearer "+cfg.SharedSecret)
	req.Header.Set("X-Executor-Secret", cfg.SharedSecret) // fallback auth header

	client := &http.Client{Timeout: 10 * time.Second}
	resp, err := client.Do(req)
	if err != nil {
		return nil, fmt.Errorf("control plane request failed: %w", err)
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return nil, fmt.Errorf("control plane returned %d", resp.StatusCode)
	}

	var creds terminalCredentials
	if err := json.NewDecoder(resp.Body).Decode(&creds); err != nil {
		return nil, fmt.Errorf("decode credentials: %w", err)
	}
	if creds.Host == "" || creds.SSHUser == "" || creds.SSHPrivateKey == "" {
		return nil, fmt.Errorf("incomplete credentials in response")
	}
	if creds.Port <= 0 {
		creds.Port = 22
	}
	return &creds, nil
}

func writeJSON(w http.ResponseWriter, status int, v any) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(v)
}

func executorTLSConfig(clientCAPath string) *tls.Config {
	c := &tls.Config{
		MinVersion: tls.VersionTLS12,
	}
	if clientCAPath == "" {
		return c
	}
	b, err := os.ReadFile(clientCAPath)
	if err != nil {
		slog.Error("read EXECUTOR_TLS_CLIENT_CA", "err", err.Error())
		os.Exit(1)
	}
	pool := x509.NewCertPool()
	if !pool.AppendCertsFromPEM(b) {
		slog.Error("parse EXECUTOR_TLS_CLIENT_CA PEM")
		os.Exit(1)
	}
	c.ClientAuth = tls.RequireAndVerifyClientCert
	c.ClientCAs = pool
	return c
}

// warnExecutorBindAddress logs if the HTTP listener is likely reachable from every interface.
func warnExecutorBindAddress(addr string) {
	host, _, err := net.SplitHostPort(addr)
	if err != nil {
		slog.Warn("could not parse EXECUTOR_ADDR; confirm it is not unintentionally exposed", "addr", addr, "err", err)
		return
	}
	switch host {
	case "":
		slog.Warn("executor binds all IPv4 and IPv6 interfaces — firewall or private network required; prefer EXECUTOR_ADDR=127.0.0.1:9090 on single-host installs", "addr", addr)
	case "0.0.0.0":
		slog.Warn("executor binds all IPv4 interfaces — firewall or private network required; prefer EXECUTOR_ADDR=127.0.0.1:9090 on single-host installs", "addr", addr)
	case "[::]":
		slog.Warn("executor binds all IPv6 interfaces — ensure this is intended", "addr", addr)
	case "127.0.0.1", "localhost", "::1":
		slog.Info("executor bind restricted to loopback", "addr", addr)
	default:
		slog.Info("executor listening on specific host — ensure firewall policy matches", "addr", addr)
	}
}

func clientIPFromRequest(r *http.Request) net.IP {
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return net.ParseIP(r.RemoteAddr)
	}
	return net.ParseIP(host)
}

func ipAllowedInNets(ip net.IP, nets []*net.IPNet) bool {
	if ip == nil {
		return false
	}
	if ip4 := ip.To4(); ip4 != nil {
		ip = ip4
	}
	for _, n := range nets {
		if n.Contains(ip) {
			return true
		}
	}
	return false
}

// rejectIfSourceDisallowed enforces EXECUTOR_ALLOWED_SOURCE_CIDRS for Bearer API routes.
// execStyle uses the /exec JSON shape (ok/message); otherwise {"error": "..."}.
func rejectIfSourceDisallowed(w http.ResponseWriter, r *http.Request, nets []*net.IPNet, execStyle bool) bool {
	if len(nets) == 0 {
		return false
	}
	if ipAllowedInNets(clientIPFromRequest(r), nets) {
		return false
	}
	if execStyle {
		writeJSON(w, http.StatusForbidden, map[string]any{
			"ok":      false,
			"output":  "",
			"message": "client address not allowed (EXECUTOR_ALLOWED_SOURCE_CIDRS)",
		})
	} else {
		writeJSON(w, http.StatusForbidden, map[string]string{
			"error": "client address not allowed (EXECUTOR_ALLOWED_SOURCE_CIDRS)",
		})
	}
	return true
}

// checkAuth compares in constant time so the shared secret can't be recovered by timing.
func checkAuth(r *http.Request, secret string) bool {
	if secret == "" {
		return false
	}
	h := r.Header.Get("Authorization")
	if strings.HasPrefix(h, "Bearer ") && secretEqual(strings.TrimPrefix(h, "Bearer "), secret) {
		return true
	}
	return secretEqual(r.Header.Get("X-Executor-Secret"), secret)
}

func secretEqual(got, want string) bool {
	return subtle.ConstantTimeCompare([]byte(got), []byte(want)) == 1
}

func shellQuote(s string) string {
	// single-quote escape for sh/bash
	return "'" + strings.ReplaceAll(s, "'", `'"'"'`) + "'"
}

func streamSSE(w http.ResponseWriter, r *http.Request, c *ssh.Client, cmd string) {
	fl, ok := w.(http.Flusher)
	if !ok {
		http.Error(w, "streaming unsupported", http.StatusInternalServerError)
		return
	}
	w.Header().Set("Content-Type", "text/event-stream")
	w.Header().Set("Cache-Control", "no-cache")
	w.Header().Set("Connection", "keep-alive")
	w.Header().Set("X-Accel-Buffering", "no")

	s, err := c.NewSession()
	if err != nil {
		writeSSE(w, "error", "ssh session failed: "+err.Error())
		fl.Flush()
		return
	}
	defer s.Close()

	stdout, err := s.StdoutPipe()
	if err != nil {
		writeSSE(w, "error", "stdout pipe: "+err.Error())
		fl.Flush()
		return
	}
	stderr, err := s.StderrPipe()
	if err != nil {
		writeSSE(w, "error", "stderr pipe: "+err.Error())
		fl.Flush()
		return
	}

	if err := s.Start(cmd); err != nil {
		writeSSE(w, "error", "start failed: "+err.Error())
		fl.Flush()
		return
	}

	writeSSE(w, "info", "stream started")
	fl.Flush()

	done := make(chan struct{})
	go func() {
		defer close(done)
		sc := bufio.NewScanner(io.MultiReader(stdout, stderr))
		buf := make([]byte, 0, 64*1024)
		sc.Buffer(buf, 1024*1024)
		for sc.Scan() {
			writeSSE(w, "data", sc.Text())
			fl.Flush()
		}
	}()

	select {
	case <-r.Context().Done():
		_ = s.Signal(ssh.Signal("KILL"))
		_ = s.Close()
	case <-done:
	}
}

func writeSSE(w http.ResponseWriter, event string, data string) {
	// SSE format: "event: x" + "data: y" lines
	_, _ = io.WriteString(w, "event: "+event+"\n")
	for _, line := range strings.Split(data, "\n") {
		_, _ = io.WriteString(w, "data: "+line+"\n")
	}
	_, _ = io.WriteString(w, "\n")
}

func withLogging(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		start := time.Now()
		next.ServeHTTP(w, r)
		slog.Info("request", "method", r.Method, "path", r.URL.Path, "dur_ms", time.Since(start).Milliseconds())
	})
}
