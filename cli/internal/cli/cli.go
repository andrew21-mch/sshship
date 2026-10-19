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

type catalogEntry struct {
	Use  string
	Desc string
}

// catalog is the list `ship commands` prints.
var catalog = []catalogEntry{
	{"ship login", "Save an API token on this machine"},
	{"ship logout", "Forget the saved token"},
	{"ship whoami", "Show the account for the current token"},
	{"ship commands", "List every command"},
	{"ship docs", "Print the docs address"},
	{"ship observatory [SERVER]", "Open Observatory in the browser"},
	{"ship servers", "List servers"},
	{"ship servers add", "Add a Linux VPS over SSH"},
	{"ship servers test NAME", "Test the SSH connection"},
	{"ship status", "CPU, memory, and disk for each server"},
	{"ship alerts", "Show recent alerts"},
	{"ship alerts ack", "Mark every alert as read"},
	{"ship projects", "List projects"},
	{"ship projects add", "Create a git project"},
	{"ship deploy [PROJECT]", "Start a deploy and follow the log"},
	{"ship logs [PROJECT]", "Print a deploy log"},
	{"ship version", "Print the CLI version"},
	{"ship update", "Install the latest ship on this machine"},
}

func writeUsage(w io.Writer) {
	fmt.Fprintln(w, "ship — sshship from the terminal")
	fmt.Fprintln(w)
	rows := make([][]string, len(catalog))
	for i, entry := range catalog {
		rows[i] = []string{entry.Use, entry.Desc}
	}
	printTable(w, []string{"COMMAND", "WHAT IT DOES"}, rows)
	fmt.Fprintln(w)
	fmt.Fprintln(w, "Create a token in Settings → API tokens (Starter and above), then run ship login.")
	fmt.Fprintln(w, "SSHSHIP_TOKEN and SSHSHIP_HOST override the saved login.")
	fmt.Fprintln(w, "A read token can list, follow logs, and see status. Adding a server or deploying needs a deploy or admin token.")
}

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
	if len(rest) == 0 || rest[0] == "help" || rest[0] == "commands" || rest[0] == "-h" || rest[0] == "--help" {
		writeUsage(stdout)
		return 0
	}

	cmd, sub := rest[0], rest[1:]
	switch cmd {
	case "version", "--version", "-v":
		fmt.Fprintln(stdout, Version)
		return 0
	case "update":
		return cmdUpdate(ctx, hostFlag, tokenFlag, sub, stdout, stderr)
	case "login":
		return cmdLogin(ctx, hostFlag, tokenFlag, stdin, stdout, stderr)
	case "logout":
		return cmdLogout(stdout, stderr)
	case "whoami":
		return cmdWhoami(ctx, hostFlag, tokenFlag, stdout, stderr)
	case "docs":
		return cmdDocs(hostFlag, tokenFlag, stdout, stderr)
	case "observatory":
		return cmdObservatory(ctx, hostFlag, tokenFlag, sub, stdout, stderr)
	case "status":
		return cmdStatus(ctx, hostFlag, tokenFlag, stdout, stderr)
	case "alerts":
		return cmdAlerts(ctx, hostFlag, tokenFlag, sub, stdout, stderr)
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
		writeUsage(stderr)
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
