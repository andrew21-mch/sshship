package sshclient

import (
	"context"
	"fmt"
	"net"
	"os"
	"strings"
	"sync"
	"time"

	"golang.org/x/crypto/ssh"
	"golang.org/x/crypto/ssh/knownhosts"
)

// observed holds the host key presented by servers that have no pinned known_hosts yet, so the
// control plane can pin it (trust on first use). Keyed by "host:port".
var observed sync.Map

// ObservedHostKey returns the known_hosts line last seen for an unpinned host, or "".
func ObservedHostKey(host string, port int) string {
	if v, ok := observed.Load(fmt.Sprintf("%s:%d", host, port)); ok {
		return v.(string)
	}
	return ""
}

func hostKeyCallback(knownHosts string) (ssh.HostKeyCallback, error) {
	knownHosts = strings.TrimSpace(knownHosts)
	if knownHosts == "" {
		// Not pinned yet: accept, but record the key so the control plane can pin it.
		return func(hostname string, remote net.Addr, key ssh.PublicKey) error {
			h, p, err := net.SplitHostPort(hostname)
			if err != nil {
				h, p = hostname, "22"
			}
			line := knownhosts.Line([]string{knownhosts.Normalize(hostname)}, key)
			observed.Store(h+":"+p, line)
			return nil
		}, nil
	}
	// OpenSSH known_hosts format (e.g. output of ssh-keyscan -p PORT HOST).
	// golang.org/x/crypto/knownhosts.New reads from file paths only.
	f, err := os.CreateTemp("", "stackpilot-known_hosts-")
	if err != nil {
		return nil, fmt.Errorf("known_hosts temp file: %w", err)
	}
	path := f.Name()
	if _, err := f.WriteString(knownHosts + "\n"); err != nil {
		_ = f.Close()
		_ = os.Remove(path)
		return nil, fmt.Errorf("write known_hosts temp: %w", err)
	}
	if err := f.Close(); err != nil {
		_ = os.Remove(path)
		return nil, err
	}
	cb, err := knownhosts.New(path)
	_ = os.Remove(path)
	if err != nil {
		return nil, fmt.Errorf("invalid ssh_known_hosts: %w", err)
	}
	return cb, nil
}

func Dial(ctx context.Context, host string, port int, user, privateKeyPEM, knownHosts string, retries int) (*ssh.Client, error) {
	signer, err := ssh.ParsePrivateKey([]byte(privateKeyPEM))
	if err != nil {
		return nil, fmt.Errorf("parse ssh key: %w", err)
	}

	hk, err := hostKeyCallback(knownHosts)
	if err != nil {
		return nil, err
	}

	cfg := &ssh.ClientConfig{
		User:            user,
		Auth:            []ssh.AuthMethod{ssh.PublicKeys(signer)},
		HostKeyCallback: hk,
		Timeout:         15 * time.Second,
	}

	addr := fmt.Sprintf("%s:%d", host, port)
	var lastErr error
	for attempt := 0; attempt < retries; attempt++ {
		if attempt > 0 {
			select {
			case <-ctx.Done():
				return nil, ctx.Err()
			case <-time.After(time.Duration(attempt) * 500 * time.Millisecond):
			}
		}
		d := net.Dialer{Timeout: 15 * time.Second}
		conn, err := d.DialContext(ctx, "tcp", addr)
		if err != nil {
			lastErr = err
			continue
		}
		cch, chans, reqs, err := ssh.NewClientConn(conn, addr, cfg)
		if err != nil {
			_ = conn.Close()
			lastErr = err
			continue
		}
		return ssh.NewClient(cch, chans, reqs), nil
	}
	if lastErr == nil {
		lastErr = fmt.Errorf("ssh dial failed")
	}
	return nil, lastErr
}

func RunCombined(client *ssh.Client, cmd string) ([]byte, error) {
	s, err := client.NewSession()
	if err != nil {
		return nil, err
	}
	defer s.Close()
	return s.CombinedOutput(cmd)
}

// RunScript runs a bash script from stdin (avoids shell quoting issues).
func RunScript(client *ssh.Client, script string) ([]byte, error) {
	s, err := client.NewSession()
	if err != nil {
		return nil, err
	}
	defer s.Close()
	s.Stdin = strings.NewReader(script)
	return s.CombinedOutput("bash -se")
}
