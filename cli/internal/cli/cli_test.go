package cli

import (
	"bytes"
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"path/filepath"
	"strings"
	"testing"
	"time"

	"github.com/stackpilot/ship/internal/api"
)

func TestMatchServerAndProject(t *testing.T) {
	servers := []api.Server{
		{ID: 3, PublicID: "01ABC", Name: "web"},
		{ID: 4, PublicID: "01DEF", Name: "Web"},
	}
	if _, err := matchServer(servers, "web"); err == nil {
		t.Fatal("expected ambiguous name")
	}
	got, err := matchServer(servers, "01DEF")
	if err != nil || got.ID != 4 {
		t.Fatalf("public id: %+v %v", got, err)
	}
	got, err = matchServer(servers, "3")
	if err != nil || got.Name != "web" {
		t.Fatalf("id: %+v %v", got, err)
	}

	projects := []api.Project{{ID: 9, Name: "app"}}
	picked, err := pickProject(projects, "")
	if err != nil || picked.ID != 9 {
		t.Fatalf("only project: %+v %v", picked, err)
	}
	if _, err := pickProject(nil, ""); err == nil {
		t.Fatal("expected no projects error")
	}
}

func TestShipServersDeployAndLogs(t *testing.T) {
	PollInterval = time.Millisecond
	t.Cleanup(func() { PollInterval = time.Second })

	var deployGets int
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch {
		case r.URL.Path == "/api/v1/me":
			_, _ = w.Write([]byte(`{"user":{"id":1,"name":"Ada","email":"ada@example.com"},"plan":"Pro","auth":{"token_name":"laptop"}}`))
		case r.URL.Path == "/api/v1/servers" && r.Method == http.MethodGet:
			_, _ = w.Write([]byte(`{"data":[{"id":3,"public_id":"01ABC","name":"web","host":"203.0.113.10","port":22,"ssh_user":"deploy"}],"last_page":1}`))
		case r.URL.Path == "/api/v1/servers/01ABC/test-ssh":
			w.WriteHeader(http.StatusUnprocessableEntity)
			_, _ = w.Write([]byte(`{"ok":false,"message":"connection refused"}`))
		case r.URL.Path == "/api/v1/projects" && r.Method == http.MethodGet:
			_, _ = w.Write([]byte(`{"data":[{"id":7,"name":"app","deployment_type":"git","branch":"main","deploy_path":"/var/www/app","server":{"id":3,"name":"web","host":"203.0.113.10"}}],"last_page":1}`))
		case r.URL.Path == "/api/v1/projects/7/deployments" && r.Method == http.MethodPost:
			w.WriteHeader(http.StatusAccepted)
			_, _ = w.Write([]byte(`{"id":41,"status":"queued","project_id":7}`))
		case r.URL.Path == "/api/v1/projects/7/deployments" && r.Method == http.MethodGet:
			_, _ = w.Write([]byte(`{"data":[{"id":41,"status":"success","log":"done\n"}],"last_page":1}`))
		case r.URL.Path == "/api/v1/projects/7/deployments/41":
			deployGets++
			if deployGets == 1 {
				_, _ = w.Write([]byte(`{"id":41,"status":"running","log":"clone\n"}`))
				return
			}
			if deployGets == 2 {
				_, _ = w.Write([]byte(`{"id":41,"status":"success","log":"clone\nbuild\n"}`))
				return
			}
			_, _ = w.Write([]byte(`{"id":41,"status":"success","log":"done\n"}`))
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	t.Setenv("SSHSHIP_HOST", srv.URL)
	t.Setenv("SSHSHIP_TOKEN", "test-token")
	t.Setenv("SSHSHIP_CONFIG", filepath.Join(t.TempDir(), "config.json"))

	var out, errb bytes.Buffer
	if code := RunContext(context.Background(), []string{"servers"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("servers exit %d: %s", code, errb.String())
	}
	if !strings.Contains(out.String(), "web") || !strings.Contains(out.String(), "203.0.113.10") {
		t.Fatalf("servers output:\n%s", out.String())
	}

	out.Reset()
	errb.Reset()
	if code := RunContext(context.Background(), []string{"servers", "test", "web"}, &bytes.Buffer{}, &out, &errb); code != 1 {
		t.Fatalf("test exit %d stdout %q stderr %q", code, out.String(), errb.String())
	}
	if !strings.Contains(errb.String(), "connection refused") {
		t.Fatalf("stderr = %q", errb.String())
	}

	out.Reset()
	errb.Reset()
	if code := RunContext(context.Background(), []string{"whoami"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatal(errb.String())
	}
	if !strings.Contains(out.String(), "ada@example.com") || !strings.Contains(out.String(), "plan: Pro") {
		t.Fatalf("whoami:\n%s", out.String())
	}

	out.Reset()
	errb.Reset()
	if code := RunContext(context.Background(), []string{"deploy", "app"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("deploy exit %d\nstdout:\n%s\nstderr:\n%s", code, out.String(), errb.String())
	}
	if out.String() != "clone\nbuild\n" {
		t.Fatalf("deploy log = %q", out.String())
	}
	if !strings.Contains(errb.String(), "deployment 41 success") {
		t.Fatalf("stderr = %q", errb.String())
	}

	out.Reset()
	errb.Reset()
	if code := RunContext(context.Background(), []string{"logs", "app"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("logs exit %d %s", code, errb.String())
	}
	if !strings.Contains(out.String(), "done") || !strings.Contains(errb.String(), "status: success") {
		t.Fatalf("logs stdout %q stderr %q", out.String(), errb.String())
	}
}

func TestLoginSavesToken(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("Authorization") != "Bearer sp_test" {
			w.WriteHeader(http.StatusUnauthorized)
			_, _ = w.Write([]byte(`{"message":"Unauthenticated."}`))
			return
		}
		_, _ = w.Write([]byte(`{"user":{"email":"ada@example.com"},"plan":"Starter"}`))
	}))
	defer srv.Close()

	cfgPath := filepath.Join(t.TempDir(), "config.json")
	t.Setenv("SSHSHIP_CONFIG", cfgPath)
	t.Setenv("SSHSHIP_TOKEN", "")
	t.Setenv("SSHSHIP_HOST", "")

	var out, errb bytes.Buffer
	code := RunContext(context.Background(), []string{"login", "--host", srv.URL, "--token", "sp_test"}, &bytes.Buffer{}, &out, &errb)
	if code != 0 {
		t.Fatalf("login exit %d %s", code, errb.String())
	}
	if !strings.Contains(out.String(), "Logged in as ada@example.com (Starter)") {
		t.Fatalf("stdout = %q", out.String())
	}

	t.Setenv("SSHSHIP_HOST", "")
	out.Reset()
	errb.Reset()
	code = RunContext(context.Background(), []string{"whoami"}, &bytes.Buffer{}, &out, &errb)
	if code != 0 {
		t.Fatalf("whoami after login: %s", errb.String())
	}
	if !strings.Contains(out.String(), "ada@example.com") {
		t.Fatalf("whoami = %q", out.String())
	}
}

func TestCommandsDocsStatusAndAlerts(t *testing.T) {
	var out, errb bytes.Buffer
	if code := RunContext(context.Background(), []string{"commands"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatal(errb.String())
	}
	for _, want := range []string{"ship commands", "ship status", "ship alerts ack", "ship deploy [PROJECT]"} {
		if !strings.Contains(out.String(), want) {
			t.Fatalf("commands output missing %q:\n%s", want, out.String())
		}
	}

	t.Setenv("SSHSHIP_TOKEN", "")
	t.Setenv("SSHSHIP_HOST", "")
	t.Setenv("SSHSHIP_CONFIG", filepath.Join(t.TempDir(), "missing.json"))
	out.Reset()
	if code := RunContext(context.Background(), []string{"docs"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatal(errb.String())
	}
	if strings.TrimSpace(out.String()) != "https://sshship.cloud/docs" {
		t.Fatalf("docs = %q", out.String())
	}

	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/api/v1/monitoring/overview":
			_, _ = w.Write([]byte(`{"metrics_enabled":true,"plan":"Pro","servers":[{"name":"web","host":"203.0.113.10","latest":{"cpu":12.2,"ram_pct":40,"disk_pct":61}}]}`))
		case "/api/v1/monitoring/alerts/recent":
			_, _ = w.Write([]byte(`{"alerts":[{"id":1,"type":"critical","title":"Disk above 90%","created_at":"2026-10-19T11:00:00Z"}]}`))
		case "/api/v1/monitoring/alerts/ack-all":
			_, _ = w.Write([]byte(`{"ok":true,"acknowledged":2}`))
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()
	t.Setenv("SSHSHIP_HOST", srv.URL)
	t.Setenv("SSHSHIP_TOKEN", "test-token")

	out.Reset()
	errb.Reset()
	if code := RunContext(context.Background(), []string{"status"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("status: %s", errb.String())
	}
	if !strings.Contains(out.String(), "web") || !strings.Contains(out.String(), "12%") || !strings.Contains(out.String(), "61%") {
		t.Fatalf("status output:\n%s", out.String())
	}

	out.Reset()
	if code := RunContext(context.Background(), []string{"alerts"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("alerts: %s", errb.String())
	}
	if !strings.Contains(out.String(), "Disk above 90%") || !strings.Contains(out.String(), "critical") {
		t.Fatalf("alerts output:\n%s", out.String())
	}

	out.Reset()
	if code := RunContext(context.Background(), []string{"alerts", "ack"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("ack: %s", errb.String())
	}
	if !strings.Contains(out.String(), "Marked 2 alerts as read.") {
		t.Fatalf("ack output: %q", out.String())
	}
}

func TestObservatoryOpensAServer(t *testing.T) {
	var opened string
	var gotNext string
	previous := openBrowser
	openBrowser = func(raw string) error {
		opened = raw
		return nil
	}
	t.Cleanup(func() { openBrowser = previous })

	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/api/v1/servers":
			_, _ = w.Write([]byte(`{"data":[{"id":3,"public_id":"01ABC","name":"web","host":"203.0.113.10","port":22,"ssh_user":"deploy"}],"last_page":1}`))
		case "/api/v1/observatory/open":
			var body struct {
				Next string `json:"next"`
			}
			_ = json.NewDecoder(r.Body).Decode(&body)
			gotNext = body.Next
			_, _ = w.Write([]byte(`{"url":"https://observatory.sshship.cloud/auth/handoff?code=once"}`))
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()
	t.Setenv("SSHSHIP_HOST", srv.URL)
	t.Setenv("SSHSHIP_TOKEN", "test-token")
	t.Setenv("SSHSHIP_CONFIG", filepath.Join(t.TempDir(), "missing.json"))

	var out, errb bytes.Buffer
	if code := RunContext(context.Background(), []string{"observatory", "web"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("observatory exit %d %s", code, errb.String())
	}
	if opened != "https://observatory.sshship.cloud/auth/handoff?code=once" {
		t.Fatalf("opened %q", opened)
	}
	if gotNext != "/servers/01ABC?range=24h" {
		t.Fatalf("next %q", gotNext)
	}
	if !strings.Contains(out.String(), "Opening Observatory") {
		t.Fatalf("stdout %q", out.String())
	}
}

func TestNotLoggedIn(t *testing.T) {
	t.Setenv("SSHSHIP_TOKEN", "")
	t.Setenv("SSHSHIP_HOST", "")
	t.Setenv("SSHSHIP_CONFIG", filepath.Join(t.TempDir(), "missing.json"))
	var errb bytes.Buffer
	code := RunContext(context.Background(), []string{"servers"}, &bytes.Buffer{}, &bytes.Buffer{}, &errb)
	if code != 1 || !strings.Contains(errb.String(), "not logged in") {
		t.Fatalf("exit %d stderr %q", code, errb.String())
	}
}
