package cli

import (
	"context"
	"errors"
	"flag"
	"fmt"
	"io"
	"os"
	"os/exec"
	"runtime"
	"strings"
	"time"

	"github.com/stackpilot/ship/internal/api"
	"github.com/stackpilot/ship/internal/config"
)

func cmdLogin(ctx context.Context, hostFlag, tokenFlag string, stdin io.Reader, stdout, stderr io.Writer) int {
	cfg, err := config.Load()
	if err != nil {
		return fail(stderr, err)
	}
	host := first(hostFlag, os.Getenv("SSHSHIP_HOST"), cfg.Host, "https://sshship.cloud")
	token := tokenFlag
	p := prompter{in: stdin, err: stderr}
	if token == "" {
		if !isTerminal(stdin) {
			fmt.Fprintf(stderr, "ship: pass --token, or run ship login in a terminal.\nCreate a token in Settings → API tokens (%s/settings/tokens).\n", api.NormalizeBase(host))
			return 2
		}
		if hostFlag == "" && os.Getenv("SSHSHIP_HOST") == "" {
			entered, err := p.line(fmt.Sprintf("Host [%s]: ", api.NormalizeBase(host)))
			if err != nil {
				return fail(stderr, err)
			}
			if entered != "" {
				host = entered
			}
		}
		token, err = p.secret("API token: ")
		if err != nil {
			return fail(stderr, err)
		}
	}
	if token == "" {
		fmt.Fprintln(stderr, "ship: a token is required")
		return 2
	}
	host = api.NormalizeBase(host)
	account, err := api.New(host, token).Me(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	cfg.Host = host
	cfg.Token = token
	if err := config.Save(cfg); err != nil {
		return fail(stderr, err)
	}
	path, _ := config.Path()
	email := account.User.Email
	if email == "" {
		email = account.User.Name
	}
	fmt.Fprintf(stdout, "Logged in as %s (%s)\n", email, account.Plan)
	fmt.Fprintf(stdout, "Token saved to %s\n", path)
	return 0
}

func cmdLogout(stdout, stderr io.Writer) int {
	cfg, err := config.Load()
	if err != nil {
		return fail(stderr, err)
	}
	cfg.Token = ""
	if err := config.Save(cfg); err != nil {
		return fail(stderr, err)
	}
	fmt.Fprintln(stdout, "Logged out on this machine. The token still works until you revoke it in Settings → API tokens.")
	if os.Getenv("SSHSHIP_TOKEN") != "" {
		fmt.Fprintln(stdout, "SSHSHIP_TOKEN is still set in this shell.")
	}
	return 0
}

func cmdWhoami(ctx context.Context, hostFlag, tokenFlag string, stdout, stderr io.Writer) int {
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	account, err := client.Me(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	if account.User.Email != "" {
		fmt.Fprintln(stdout, account.User.Email)
	}
	if account.User.Name != "" {
		fmt.Fprintln(stdout, account.User.Name)
	}
	if account.Plan != "" {
		fmt.Fprintf(stdout, "plan: %s\n", account.Plan)
	}
	if account.Auth.TokenName != "" {
		fmt.Fprintf(stdout, "token: %s\n", account.Auth.TokenName)
	}
	return 0
}

func cmdDocs(hostFlag, tokenFlag string, stdout, stderr io.Writer) int {
	host, _, err := credentials(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	fmt.Fprintf(stdout, "%s/docs\n", host)
	return 0
}

var openBrowser = func(raw string) error {
	var command *exec.Cmd
	switch runtime.GOOS {
	case "darwin":
		command = exec.Command("open", raw)
	case "windows":
		command = exec.Command("rundll32", "url.dll,FileProtocolHandler", raw)
	default:
		command = exec.Command("xdg-open", raw)
	}
	return command.Start()
}

func cmdObservatory(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	if len(args) > 1 {
		fmt.Fprintln(stderr, "Usage: ship observatory [SERVER|/path]")
		return 2
	}
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	next := ""
	if len(args) == 1 {
		arg := strings.TrimSpace(args[0])
		if strings.HasPrefix(arg, "/") {
			next = arg
		} else {
			servers, err := client.Servers(ctx)
			if err != nil {
				return fail(stderr, err)
			}
			server, err := matchServer(servers, arg)
			if err != nil {
				return fail(stderr, err)
			}
			next = "/servers/" + server.Ref() + "?range=24h"
		}
	}
	link, err := client.ObservatoryOpen(ctx, next)
	if err != nil {
		return fail(stderr, err)
	}
	fmt.Fprintln(stdout, "Opening Observatory")
	if err := openBrowser(link); err != nil {
		fmt.Fprintf(stderr, "ship: could not open a browser. Open this link within the next minute:\n%s\n", link)
		return 1
	}
	return 0
}

func cmdStatus(ctx context.Context, hostFlag, tokenFlag string, stdout, stderr io.Writer) int {
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	overview, err := client.Overview(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	if len(overview.Servers) == 0 {
		fmt.Fprintln(stdout, "No servers yet.")
		return 0
	}
	rows := make([][]string, len(overview.Servers))
	for i, server := range overview.Servers {
		cpu, ram, disk := "—", "—", "—"
		if server.Latest != nil {
			cpu = fmt.Sprintf("%.0f%%", server.Latest.CPU)
			ram = fmt.Sprintf("%.0f%%", server.Latest.RAM)
			disk = fmt.Sprintf("%.0f%%", server.Latest.Disk)
		}
		rows[i] = []string{server.Name, server.Host, cpu, ram, disk}
	}
	printTable(stdout, []string{"NAME", "HOST", "CPU", "RAM", "DISK"}, rows)
	if !overview.MetricsEnabled {
		fmt.Fprintln(stderr, "Metrics are off on this plan. Server names are listed without CPU, memory, or disk.")
	}
	return 0
}

func cmdAlerts(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	action := "list"
	rest := args
	if len(args) > 0 && !strings.HasPrefix(args[0], "-") {
		action, rest = args[0], args[1:]
	}
	if action == "ack" {
		if len(rest) > 0 {
			fmt.Fprintln(stderr, "Usage: ship alerts ack")
			return 2
		}
		client, _, err := clientFrom(hostFlag, tokenFlag)
		if err != nil {
			return fail(stderr, err)
		}
		n, err := client.AckAlerts(ctx)
		if err != nil {
			return fail(stderr, err)
		}
		fmt.Fprintf(stdout, "Marked %d alerts as read.\n", n)
		return 0
	}
	if action != "list" {
		fmt.Fprintf(stderr, "ship: unknown alerts command %q\n", action)
		return 2
	}
	if len(rest) > 0 {
		fmt.Fprintln(stderr, "Usage: ship alerts")
		return 2
	}
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	alerts, err := client.Alerts(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	if len(alerts) == 0 {
		fmt.Fprintln(stdout, "No alerts.")
		return 0
	}
	rows := make([][]string, len(alerts))
	for i, alert := range alerts {
		title := alert.Title
		if title == "" {
			title = alert.Body
		}
		rows[i] = []string{shortTime(alert.CreatedAt), alert.Type, title}
	}
	printTable(stdout, []string{"WHEN", "TYPE", "ALERT"}, rows)
	return 0
}

func shortTime(value string) string {
	parsed, err := time.Parse(time.RFC3339, value)
	if err != nil {
		if len(value) > 16 {
			return value[:16]
		}
		if value == "" {
			return "—"
		}
		return value
	}
	return parsed.Local().Format("2006-01-02 15:04")
}

func cmdServers(ctx context.Context, hostFlag, tokenFlag string, args []string, stdin io.Reader, stdout, stderr io.Writer) int {
	action := "list"
	rest := args
	if len(args) > 0 && !strings.HasPrefix(args[0], "-") {
		action, rest = args[0], args[1:]
	}
	switch action {
	case "list":
		if len(rest) > 0 {
			fmt.Fprintln(stderr, "ship: servers does not take arguments")
			return 2
		}
		return cmdServersList(ctx, hostFlag, tokenFlag, stdout, stderr)
	case "add":
		return cmdServersAdd(ctx, hostFlag, tokenFlag, rest, stdin, stdout, stderr)
	case "test":
		return cmdServersTest(ctx, hostFlag, tokenFlag, rest, stdout, stderr)
	default:
		fmt.Fprintf(stderr, "ship: unknown servers command %q\n", action)
		return 2
	}
}

func cmdServersList(ctx context.Context, hostFlag, tokenFlag string, stdout, stderr io.Writer) int {
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	servers, err := client.Servers(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	if len(servers) == 0 {
		fmt.Fprintln(stdout, "No servers yet.")
		fmt.Fprintln(stdout, "ship servers add --name web --host 203.0.113.10 --user deploy --key ~/.ssh/id_ed25519")
		return 0
	}
	rows := make([][]string, len(servers))
	for i, s := range servers {
		port := fmt.Sprintf("%d", s.Port)
		if s.Port == 0 {
			port = "22"
		}
		rows[i] = []string{s.Name, s.Host, s.SSHUser, port}
	}
	printTable(stdout, []string{"NAME", "HOST", "USER", "PORT"}, rows)
	return 0
}

func cmdServersAdd(ctx context.Context, hostFlag, tokenFlag string, args []string, stdin io.Reader, stdout, stderr io.Writer) int {
	fs := flag.NewFlagSet("servers add", flag.ContinueOnError)
	fs.SetOutput(stderr)
	name := fs.String("name", "", "name shown in sshship")
	host := fs.String("host", "", "hostname or IP")
	user := fs.String("user", "", "SSH user")
	port := fs.Int("port", 22, "SSH port")
	keyPath := fs.String("key", "", "path to the SSH private key")
	fs.Usage = func() {
		fmt.Fprint(stderr, "Usage: ship servers add --name NAME --host HOST --user USER --key FILE [--port 22]\n")
	}
	if err := fs.Parse(args); err != nil {
		return 2
	}
	p := prompter{in: stdin, err: stderr}
	interactive := isTerminal(stdin)
	var err error
	if *name == "" && interactive {
		*name, err = p.line("Name: ")
		if err != nil {
			return fail(stderr, err)
		}
	}
	if *host == "" && interactive {
		*host, err = p.line("Host: ")
		if err != nil {
			return fail(stderr, err)
		}
	}
	if *user == "" && interactive {
		*user, err = p.line("SSH user: ")
		if err != nil {
			return fail(stderr, err)
		}
	}
	if *keyPath == "" && interactive {
		*keyPath, err = p.line("Private key path: ")
		if err != nil {
			return fail(stderr, err)
		}
	}
	var missing []string
	if strings.TrimSpace(*name) == "" {
		missing = append(missing, "--name")
	}
	if strings.TrimSpace(*host) == "" {
		missing = append(missing, "--host")
	}
	if strings.TrimSpace(*user) == "" {
		missing = append(missing, "--user")
	}
	if strings.TrimSpace(*keyPath) == "" {
		missing = append(missing, "--key")
	}
	if len(missing) > 0 {
		fmt.Fprintf(stderr, "ship: missing %s\n", strings.Join(missing, ", "))
		fs.Usage()
		return 2
	}
	key, err := os.ReadFile(expandHome(*keyPath))
	if err != nil {
		return fail(stderr, err)
	}
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	created, err := client.CreateServer(ctx, api.NewServer{
		Name:          strings.TrimSpace(*name),
		Host:          strings.TrimSpace(*host),
		Port:          *port,
		SSHUser:       strings.TrimSpace(*user),
		SSHPrivateKey: string(key),
	})
	if err != nil {
		return fail(stderr, err)
	}
	fmt.Fprintf(stdout, "Added %s (%s) %s@%s:%d\n", created.Name, created.Ref(), created.SSHUser, created.Host, created.Port)
	return 0
}

func cmdServersTest(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	if len(args) != 1 || strings.HasPrefix(args[0], "-") {
		fmt.Fprintln(stderr, "Usage: ship servers test NAME")
		return 2
	}
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	servers, err := client.Servers(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	server, err := matchServer(servers, args[0])
	if err != nil {
		return fail(stderr, err)
	}
	result, err := client.TestSSH(ctx, server.Ref())
	if err != nil && result.Message == "" {
		return fail(stderr, err)
	}
	if result.OK {
		msg := result.Message
		if msg == "" {
			msg = "SSH connection ok"
		}
		fmt.Fprintf(stdout, "%s: %s\n", server.Name, msg)
		return 0
	}
	msg := result.Message
	if msg == "" && err != nil {
		msg = err.Error()
	}
	if msg == "" {
		msg = "SSH connection failed"
	}
	fmt.Fprintf(stderr, "ship: %s: %s\n", server.Name, msg)
	return 1
}

func cmdProjects(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	action := "list"
	rest := args
	if len(args) > 0 && !strings.HasPrefix(args[0], "-") {
		action, rest = args[0], args[1:]
	}
	switch action {
	case "list":
		if len(rest) > 0 {
			fmt.Fprintln(stderr, "ship: projects does not take arguments")
			return 2
		}
		return cmdProjectsList(ctx, hostFlag, tokenFlag, stdout, stderr)
	case "add":
		return cmdProjectsAdd(ctx, hostFlag, tokenFlag, rest, stdout, stderr)
	default:
		fmt.Fprintf(stderr, "ship: unknown projects command %q\n", action)
		return 2
	}
}

func cmdProjectsList(ctx context.Context, hostFlag, tokenFlag string, stdout, stderr io.Writer) int {
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	projects, err := client.Projects(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	if len(projects) == 0 {
		fmt.Fprintln(stdout, "No projects yet.")
		fmt.Fprintln(stdout, "ship projects add --name app --server web --repo git@github.com:org/app.git --path /var/www/app")
		return 0
	}
	rows := make([][]string, len(projects))
	for i, project := range projects {
		server := "-"
		if project.Server != nil && project.Server.Name != "" {
			server = project.Server.Name
		}
		branch := project.Branch
		if branch == "" {
			branch = "-"
		}
		rows[i] = []string{fmt.Sprintf("%d", project.ID), project.Name, project.DeploymentType, branch, server, project.DeployPath}
	}
	printTable(stdout, []string{"ID", "NAME", "TYPE", "BRANCH", "SERVER", "PATH"}, rows)
	return 0
}

func cmdProjectsAdd(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	fs := flag.NewFlagSet("projects add", flag.ContinueOnError)
	fs.SetOutput(stderr)
	name := fs.String("name", "", "project name")
	serverName := fs.String("server", "", "server name or id")
	repo := fs.String("repo", "", "git remote URL")
	branch := fs.String("branch", "main", "git branch")
	path := fs.String("path", "", "deploy path on the server")
	var commands stringList
	fs.Var(&commands, "command", "build command (repeat for more than one)")
	fs.Usage = func() {
		fmt.Fprint(stderr, "Usage: ship projects add --name NAME --server SERVER --repo URL --path PATH [--branch main] [--command CMD]\n")
	}
	if err := fs.Parse(args); err != nil {
		return 2
	}
	var missing []string
	if strings.TrimSpace(*name) == "" {
		missing = append(missing, "--name")
	}
	if strings.TrimSpace(*serverName) == "" {
		missing = append(missing, "--server")
	}
	if strings.TrimSpace(*repo) == "" {
		missing = append(missing, "--repo")
	}
	if strings.TrimSpace(*path) == "" {
		missing = append(missing, "--path")
	}
	if strings.TrimSpace(*branch) == "" {
		missing = append(missing, "--branch")
	}
	if len(missing) > 0 {
		fmt.Fprintf(stderr, "ship: missing %s\n", strings.Join(missing, ", "))
		fs.Usage()
		return 2
	}
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	servers, err := client.Servers(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	server, err := matchServer(servers, *serverName)
	if err != nil {
		return fail(stderr, err)
	}
	created, err := client.CreateProject(ctx, api.NewProject{
		ServerID:       server.ID,
		Name:           strings.TrimSpace(*name),
		DeploymentType: "git",
		RepoURL:        strings.TrimSpace(*repo),
		Branch:         strings.TrimSpace(*branch),
		DeployPath:     strings.TrimSpace(*path),
		BuildCommands:  []string(commands),
	})
	if err != nil {
		return fail(stderr, err)
	}
	fmt.Fprintf(stdout, "Created %s (#%d) on %s\n", created.Name, created.ID, server.Name)
	if created.Meta.WebhookURL != "" {
		fmt.Fprintf(stdout, "Webhook: %s\n", created.Meta.WebhookURL)
	}
	if created.Meta.WebhookSecret != "" {
		fmt.Fprintf(stdout, "Webhook secret: %s\n", created.Meta.WebhookSecret)
		fmt.Fprintln(stdout, "The secret is shown once. Keep it if a push should start the deploy.")
	}
	return 0
}

func cmdDeploy(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	fs := flag.NewFlagSet("deploy", flag.ContinueOnError)
	fs.SetOutput(stderr)
	noFollow := fs.Bool("no-follow", false, "return after the deploy is queued")
	timeout := fs.Duration("timeout", 30*time.Minute, "how long to follow the log")
	fs.Usage = func() {
		fmt.Fprintln(stderr, "Usage: ship deploy [PROJECT] [--no-follow] [--timeout 30m]")
	}
	if err := fs.Parse(args); err != nil {
		return 2
	}
	query := ""
	if fs.NArg() > 0 {
		query = fs.Arg(0)
	}
	if fs.NArg() > 1 {
		fmt.Fprintln(stderr, "Usage: ship deploy [PROJECT]")
		return 2
	}
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	projects, err := client.Projects(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	project, err := pickProject(projects, query)
	if err != nil {
		return fail(stderr, err)
	}
	deployment, err := client.Deploy(ctx, project.ID)
	if err != nil {
		return fail(stderr, err)
	}
	fmt.Fprintf(stderr, "deployment %d %s\n", deployment.ID, deployment.Status)
	if *noFollow {
		fmt.Fprintf(stdout, "%d %s\n", deployment.ID, deployment.Status)
		return 0
	}
	followCtx, cancel := context.WithTimeout(ctx, *timeout)
	defer cancel()
	err = follow(followCtx, client, project.ID, deployment.ID, stdout)
	return finishFollow(stderr, deployment.ID, err)
}

func cmdLogs(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	fs := flag.NewFlagSet("logs", flag.ContinueOnError)
	fs.SetOutput(stderr)
	followLogs := fs.Bool("follow", false, "keep printing until the deploy finishes")
	deploymentID := fs.Int("deployment", 0, "deployment id (default: latest)")
	timeout := fs.Duration("timeout", 30*time.Minute, "how long to follow")
	fs.Usage = func() {
		fmt.Fprintln(stderr, "Usage: ship logs [PROJECT] [--follow] [--deployment ID]")
	}
	if err := fs.Parse(args); err != nil {
		return 2
	}
	query := ""
	if fs.NArg() > 0 {
		query = fs.Arg(0)
	}
	if fs.NArg() > 1 {
		fmt.Fprintln(stderr, "Usage: ship logs [PROJECT]")
		return 2
	}
	client, _, err := clientFrom(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	projects, err := client.Projects(ctx)
	if err != nil {
		return fail(stderr, err)
	}
	project, err := pickProject(projects, query)
	if err != nil {
		return fail(stderr, err)
	}
	id := *deploymentID
	if id == 0 {
		list, err := client.Deployments(ctx, project.ID)
		if err != nil {
			return fail(stderr, err)
		}
		if len(list) == 0 {
			fmt.Fprintf(stderr, "ship: %s has no deployments yet. Run ship deploy %s\n", project.Name, project.Name)
			return 1
		}
		id = list[0].ID
	}
	if *followLogs {
		followCtx, cancel := context.WithTimeout(ctx, *timeout)
		defer cancel()
		err = follow(followCtx, client, project.ID, id, stdout)
		return finishFollow(stderr, id, err)
	}
	deployment, err := client.Deployment(ctx, project.ID, id)
	if err != nil {
		return fail(stderr, err)
	}
	writeLog(stdout, deployment.Log)
	fmt.Fprintf(stderr, "status: %s\n", deployment.Status)
	if deployment.Status == "failed" {
		return 1
	}
	return 0
}

func finishFollow(stderr io.Writer, id int, err error) int {
	if err == nil {
		fmt.Fprintf(stderr, "deployment %d success\n", id)
		return 0
	}
	if errors.Is(err, errDeployFailed) {
		msg := strings.TrimPrefix(err.Error(), errDeployFailed.Error())
		msg = strings.TrimPrefix(msg, ": ")
		if msg == "" {
			fmt.Fprintf(stderr, "ship: deployment %d failed\n", id)
		} else {
			fmt.Fprintf(stderr, "ship: deployment %d failed: %s\n", id, msg)
		}
		return 1
	}
	if errors.Is(err, context.Canceled) {
		fmt.Fprintln(stderr, "ship: stopped following. The deploy keeps running.")
		return 1
	}
	if errors.Is(err, context.DeadlineExceeded) {
		fmt.Fprintf(stderr, "ship: timed out waiting for deployment %d. It may still be running.\n", id)
		return 1
	}
	return fail(stderr, err)
}

func expandHome(path string) string {
	path = strings.TrimSpace(path)
	if path == "~" || strings.HasPrefix(path, "~/") {
		home, err := os.UserHomeDir()
		if err != nil {
			return path
		}
		if path == "~" {
			return home
		}
		return home + path[1:]
	}
	return path
}

type stringList []string

func (s *stringList) String() string { return strings.Join(*s, ",") }

func (s *stringList) Set(v string) error {
	*s = append(*s, v)
	return nil
}
