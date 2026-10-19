// Package cli is the ship command: a terminal client for sshship.
package cli

import (
	"context"
	"errors"
	"fmt"
	"io"
	"os"
	"os/signal"
	"strings"
	"syscall"
	"time"

	"github.com/stackpilot/ship/internal/api"
	"github.com/stackpilot/ship/internal/config"
	"golang.org/x/term"
)

// Version is the CLI release. The release build overwrites it.
var Version = "0.1.0"

const usage = `ship — sshship from the terminal

Usage:
  ship login
  ship logout
  ship whoami
  ship servers
  ship servers add --name NAME --host HOST --user USER --key FILE
  ship servers test NAME
  ship projects
  ship projects add --name NAME --server SERVER --repo URL --path PATH
  ship deploy [PROJECT]
  ship logs [PROJECT]
  ship version

Login:
  Create a token in Settings → API tokens (Starter and above), then:
    ship login
  The token is saved to ~/.config/sshship/config.json.

  SSHSHIP_TOKEN and SSHSHIP_HOST override the saved login.
  Pass --host and --token on any command to override both.

Servers, projects, and deploys use the same API as the dashboard.
A read token can list and follow logs. Adding a server or deploying
needs a deploy or admin token.
`

// PollInterval is how often deploy logs are fetched. Tests shorten it.
var PollInterval = time.Second

// Run executes the CLI and returns the process exit code.
func Run(args []string) int {
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	return RunContext(ctx, args, os.Stdin, os.Stdout, os.Stderr)
}

// RunContext is Run with explicit streams, for tests.
func RunContext(ctx context.Context, args []string, stdin io.Reader, stdout, stderr io.Writer) int {
	hostFlag, tokenFlag, rest, err := splitGlobals(args)
	if err != nil {
		fmt.Fprintf(stderr, "ship: %s\n", err)
		return 2
	}
	if len(rest) == 0 || rest[0] == "help" || rest[0] == "-h" || rest[0] == "--help" {
		fmt.Fprint(stdout, usage)
		return 0
	}

	cmd, sub := rest[0], rest[1:]
	switch cmd {
	case "version", "--version", "-v":
		fmt.Fprintln(stdout, Version)
		return 0
	case "login":
		return cmdLogin(ctx, hostFlag, tokenFlag, stdin, stdout, stderr)
	case "logout":
		return cmdLogout(stdout, stderr)
	case "whoami":
		return cmdWhoami(ctx, hostFlag, tokenFlag, stdout, stderr)
	case "servers":
		return cmdServers(ctx, hostFlag, tokenFlag, sub, stdin, stdout, stderr)
	case "projects":
		return cmdProjects(ctx, hostFlag, tokenFlag, sub, stdout, stderr)
	case "deploy":
		return cmdDeploy(ctx, hostFlag, tokenFlag, sub, stdout, stderr)
	case "logs":
		return cmdLogs(ctx, hostFlag, tokenFlag, sub, stdout, stderr)
	default:
		fmt.Fprintf(stderr, "ship: unknown command %q\n\n", cmd)
		fmt.Fprint(stderr, usage)
		return 2
	}
}

func splitGlobals(args []string) (host, token string, rest []string, err error) {
	for i := 0; i < len(args); i++ {
		a := args[i]
		switch {
		case a == "--host" || a == "--token":
			if i+1 >= len(args) || strings.HasPrefix(args[i+1], "-") {
				return "", "", nil, fmt.Errorf("%s needs a value", a)
			}
			i++
			if a == "--host" {
				host = args[i]
			} else {
				token = args[i]
			}
		case strings.HasPrefix(a, "--host="):
			host = strings.TrimPrefix(a, "--host=")
		case strings.HasPrefix(a, "--token="):
			token = strings.TrimPrefix(a, "--token=")
		default:
			rest = append(rest, a)
		}
	}
	return host, token, rest, nil
}

func credentials(hostFlag, tokenFlag string) (string, string, error) {
	cfg, err := config.Load()
	if err != nil {
		return "", "", err
	}
	host := first(hostFlag, os.Getenv("SSHSHIP_HOST"), cfg.Host, "https://sshship.cloud")
	token := first(tokenFlag, os.Getenv("SSHSHIP_TOKEN"), cfg.Token)
	return api.NormalizeBase(host), token, nil
}

func clientFrom(hostFlag, tokenFlag string) (*api.Client, string, error) {
	host, token, err := credentials(hostFlag, tokenFlag)
	if err != nil {
		return nil, "", err
	}
	if token == "" {
		return nil, host, errors.New("not logged in. Run ship login, or set SSHSHIP_TOKEN")
	}
	return api.New(host, token), host, nil
}

func first(vals ...string) string {
	for _, v := range vals {
		if strings.TrimSpace(v) != "" {
			return strings.TrimSpace(v)
		}
	}
	return ""
}

func fail(stderr io.Writer, err error) int {
	if err == nil {
		return 0
	}
	fmt.Fprintf(stderr, "ship: %s\n", err)
	return 1
}

type prompter struct {
	in  io.Reader
	err io.Writer
}

func (p prompter) line(prompt string) (string, error) {
	fmt.Fprint(p.err, prompt)
	return readLine(p.in)
}

func (p prompter) secret(prompt string) (string, error) {
	fmt.Fprint(p.err, prompt)
	if f, ok := p.in.(*os.File); ok && term.IsTerminal(int(f.Fd())) {
		b, err := term.ReadPassword(int(f.Fd()))
		fmt.Fprintln(p.err)
		if err != nil {
			return "", err
		}
		return strings.TrimSpace(string(b)), nil
	}
	return readLine(p.in)
}

func readLine(r io.Reader) (string, error) {
	var buf strings.Builder
	tmp := make([]byte, 1)
	for {
		n, err := r.Read(tmp)
		if n == 1 {
			if tmp[0] == '\n' {
				break
			}
			if tmp[0] != '\r' {
				buf.WriteByte(tmp[0])
			}
		}
		if err != nil {
			if errors.Is(err, io.EOF) && buf.Len() > 0 {
				break
			}
			if errors.Is(err, io.EOF) {
				return "", io.ErrUnexpectedEOF
			}
			return "", err
		}
	}
	return strings.TrimSpace(buf.String()), nil
}

func isTerminal(r io.Reader) bool {
	f, ok := r.(*os.File)
	return ok && term.IsTerminal(int(f.Fd()))
}
