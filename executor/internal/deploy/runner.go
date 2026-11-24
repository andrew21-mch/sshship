package deploy

import (
	"context"
	"encoding/base64"
	"errors"
	"fmt"
	"net"
	"path/filepath"
	"sort"
	"strings"
	"time"

	"github.com/stackpilot/executor/internal/joblog"
	"github.com/stackpilot/executor/internal/sshclient"
	"golang.org/x/crypto/ssh"
)

func timeNow() int64 { return time.Now().Unix() }

type Result struct {
	Status string
	Logs   string
	Error  string
	JobID  string
	SHA    string
}

func bashSingleQuoted(s string) string {
	return "'" + strings.ReplaceAll(s, "'", "'\\''") + "'"
}

func allowCreateDeployPath(p *Payload) bool {
	if p.CreateDeployPathIfMissing == nil {
		return true
	}
	return *p.CreateDeployPathIfMissing
}

func runPreflight(ctx context.Context, client *ssh.Client, p *Payload, log *joblog.Buffer) error {
	_ = ctx
	req := preflightRequirements(p)
	if len(req) == 0 {
		return nil
	}

	log.WriteString("--- preflight ---\n")

	// Default: attempt auto-install when possible (root or passwordless sudo required).
	script := buildPreflightScript(req, true)
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("preflight: %w", err)
	}
	return nil
}

func preflightRequirements(p *Payload) []string {
	need := map[string]bool{}

	// Baseline utilities.
	need["bash"] = true
	need["tar"] = true

	switch p.Type {
	case "git", "docker":
		need["git"] = true
	case "upload":
		need["curl_or_wget"] = true
		need["unzip"] = true
	}

	// Infer runtimes from configured commands.
	joined := strings.ToLower(strings.Join(p.Commands, "\n") + "\n" + strings.ToLower(p.RestartCommand))

	if strings.Contains(joined, "composer ") || strings.Contains(joined, "\ncomposer") {
		need["php"] = true
		need["composer"] = true
	}
	if strings.Contains(joined, "php artisan") || strings.Contains(joined, "phpunit") {
		need["php"] = true
	}
	// If restart command touches PHP-FPM, ensure it's installed.
	if strings.Contains(joined, "fpm") && (strings.Contains(joined, "systemctl") || strings.Contains(joined, "service ")) {
		if strings.Contains(joined, "php") {
			need["phpfpm"] = true
		}
	}
	if strings.Contains(joined, "npm ") || strings.Contains(joined, "pnpm ") || strings.Contains(joined, "yarn ") || strings.Contains(joined, "node ") {
		need["node"] = true
		need["npm"] = true
	}
	if strings.Contains(joined, "pm2") {
		need["node"] = true
		need["npm"] = true
		need["pm2"] = true
	}

	if p.Type == "docker" {
		need["docker"] = true
		need["curl_or_wget"] = true
	}
	if p.NginxEnabled {
		need["nginx"] = true
	}

	out := make([]string, 0, len(need))
	for k := range need {
		out = append(out, k)
	}
	sort.Strings(out)
	return out
}

func buildPreflightScript(requirements []string, autoInstall bool) string {
	req := strings.Join(requirements, " ")
	auto := "0"
	if autoInstall {
		auto = "1"
	}

	return fmt.Sprintf(`set -euo pipefail

REQ=%s
AUTO_INSTALL=%s

has() { command -v "$1" >/dev/null 2>&1; }
want() { echo "$REQ" | tr ' ' '\n' | grep -qx "$1"; }

SUDO=""
if [[ $(id -u) -ne 0 ]]; then
  # Some servers intentionally restrict NOPASSWD to specific commands (good!).
  # Don't probe with sudo -n true (may be disallowed). Instead probe with commands
  # we actually need for deploy preflight auto-install (apt-get/systemctl).
  if sudo -n apt-get -v >/dev/null 2>&1 || sudo -n systemctl --version >/dev/null 2>&1; then
    SUDO="sudo -n "
  else
    SUDO=""
  fi
fi

pm=""
if has apt-get; then pm="apt"
elif has apk; then pm="apk"
elif has dnf; then pm="dnf"
elif has yum; then pm="yum"
fi

missing=""

if want bash && ! has bash; then missing="$missing bash"; fi
if want tar && ! has tar; then missing="$missing tar"; fi
if want unzip && ! has unzip; then missing="$missing unzip"; fi
if want git && ! has git; then missing="$missing git"; fi
if want php && ! has php; then missing="$missing php"; fi
if want nginx && ! has nginx; then missing="$missing nginx"; fi
if want docker && ! has docker; then missing="$missing docker"; fi

if want curl_or_wget; then
  if ! has curl && ! has wget; then missing="$missing curl"; fi
fi

if want node; then
  if ! has node; then missing="$missing nodejs"; fi
fi
if want npm; then
  if ! has npm; then missing="$missing npm"; fi
fi
if want pm2; then
  if ! has pm2; then missing="$missing pm2"; fi
fi

if want composer; then
  if ! has composer; then missing="$missing composer"; fi
fi

echo "==> preflight: missing:${missing}"

if [[ "$AUTO_INSTALL" != "1" ]]; then
  echo "ERROR: missing required packages. Install them on the server and retry."
  exit 1
fi

if [[ $(id -u) -ne 0 && -z "$SUDO" ]]; then
  echo "ERROR: need root or passwordless sudo to auto-install missing packages."
  exit 1
fi

install_pkg() {
  case "$pm" in
    apt)
      ${SUDO}apt-get update -qq
      # When running via sudo, environment variable assignment must be done via env.
      ${SUDO}env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "$@" 2>&1
      ;;
    apk)
      ${SUDO}apk add --no-cache "$@" 2>&1
      ;;
    dnf)
      ${SUDO}dnf install -y "$@" 2>&1
      ;;
    yum)
      ${SUDO}yum install -y "$@" 2>&1
      ;;
    *)
      echo "ERROR: unsupported package manager. Install packages manually: $*"
      return 1
      ;;
  esac
}

pkgs=""
for item in $missing; do
  case "$item" in
    composer) ;; # handled below
    curl) pkgs="$pkgs curl";;
    nodejs) pkgs="$pkgs nodejs";;
    npm) pkgs="$pkgs npm";;
    nginx) pkgs="$pkgs nginx";;
    *) pkgs="$pkgs $item";;
  esac
done

if [[ -n "${pkgs// }" ]]; then
  echo "==> preflight: installing:${pkgs}"
  install_pkg $pkgs
fi

if want pm2 && ! has pm2; then
  echo "==> preflight: installing pm2 (npm -g)"
  if ! has npm; then
    echo "ERROR: npm is required to install pm2"
    exit 1
  fi
  if [[ $(id -u) -eq 0 ]]; then
    npm install -g pm2 2>&1
  else
    # Best-effort without sudo first.
    npm install -g pm2 2>&1 || true
    if ! has pm2 && sudo -n npm -v >/dev/null 2>&1; then
      sudo -n npm install -g pm2 2>&1 || true
    fi
  fi
  if ! has pm2; then
    echo "ERROR: pm2 is required but could not be installed automatically."
    echo "Fix: install it manually on the server: npm install -g pm2"
    exit 1
  fi
fi

if want composer && ! has composer; then
  echo "==> preflight: installing composer"
  if ! has php; then
    echo "ERROR: php is required to install composer. Install php then retry."
    exit 1
  fi
  if has curl; then
    curl -fsSL https://getcomposer.org/installer | ${SUDO}php -- --install-dir=/usr/local/bin --filename=composer
  elif has wget; then
    wget -qO- https://getcomposer.org/installer | ${SUDO}php -- --install-dir=/usr/local/bin --filename=composer
  else
    echo "ERROR: curl or wget required to install composer"
    exit 1
  fi
fi

if want php && has php && [[ "$pm" = "apt" ]]; then
  # Many Laravel apps require these extensions; Composer will fail without them.
  PHPVER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
  if [[ -z "$PHPVER" ]]; then PHPVER="8.3"; fi

  need_ext=""
  php -m 2>/dev/null | grep -qi '^intl$' || need_ext="$need_ext php${PHPVER}-intl"
  php -m 2>/dev/null | grep -qi '^dom$' || need_ext="$need_ext php${PHPVER}-xml"
  php -m 2>/dev/null | grep -qi '^curl$' || need_ext="$need_ext php${PHPVER}-curl"
  php -m 2>/dev/null | grep -qi '^mbstring$' || need_ext="$need_ext php${PHPVER}-mbstring"
  php -m 2>/dev/null | grep -qi '^zip$' || need_ext="$need_ext php${PHPVER}-zip"
  php -m 2>/dev/null | grep -qi '^gd$' || need_ext="$need_ext php${PHPVER}-gd"
  php -m 2>/dev/null | grep -qi '^pdo_mysql$' || need_ext="$need_ext php${PHPVER}-mysql"
  php -m 2>/dev/null | grep -qi '^pdo_sqlite$' || need_ext="$need_ext php${PHPVER}-sqlite3"

  if [[ -n "${need_ext// }" ]]; then
    echo "==> preflight: installing php extensions:${need_ext}"
    install_pkg $need_ext
  fi
fi

if want phpfpm && [[ "$pm" = "apt" ]]; then
  PHPVER="$(php -r 'echo PHP_MAJOR_VERSION\".\"PHP_MINOR_VERSION;' 2>/dev/null || true)"
  if [[ -z "$PHPVER" ]]; then PHPVER="8.3"; fi
  echo "==> preflight: ensuring php-fpm (php${PHPVER}-fpm)"
  install_pkg "php${PHPVER}-fpm"
  ${SUDO}systemctl enable --now "php${PHPVER}-fpm" >/dev/null 2>&1 || true
fi

if want nginx; then
  echo "==> preflight: ensuring nginx"
  install_pkg nginx
  ${SUDO}systemctl enable --now nginx >/dev/null 2>&1 || true
fi

if [[ -z "${missing// }" ]]; then
  echo "==> preflight: ok"
  exit 0
fi

echo "==> preflight: done"
`, bashSingleQuoted(req), bashSingleQuoted(auto))
}

var _ = errors.New

func ensureDeployPath(client *ssh.Client, workDir string, allowCreate bool, log *joblog.Buffer) error {
	wd := bashSingleQuoted(workDir)
	cf := "0"
	if allowCreate {
		cf = "1"
	}
	script := fmt.Sprintf(`set -euo pipefail
CREATE=%s
TARGET=%s
if [ -d "$TARGET" ]; then
  echo "==> deploy directory exists: $TARGET"
  exit 0
fi
if [ -e "$TARGET" ]; then
  echo "ERROR: deploy path exists but is not a directory: $TARGET"
  exit 1
fi
if [ "$CREATE" = "1" ]; then
  mkdir -p "$TARGET"
  echo "==> created deploy directory: $TARGET"
  exit 0
fi
echo "ERROR: deploy path does not exist (create it on the server or confirm create in StackPilot)"
exit 1
`, cf, wd)

	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("deploy path: %w", err)
	}
	return nil
}

func Run(ctx context.Context, p *Payload, sshRetries int) Result {
	return RunWithLog(ctx, p, sshRetries, &joblog.Buffer{})
}

// RunWithLog is Run with a caller-owned buffer, so the log can be read live while the deploy runs.
func RunWithLog(ctx context.Context, p *Payload, sshRetries int, log *joblog.Buffer) Result {
	jobID := p.DeploymentID
	if jobID == "" {
		jobID = "unknown"
	}

	client, err := sshclient.Dial(ctx, p.Host, p.Port, p.SSHUser, p.SSHPrivateKey, p.SSHKnownHosts, sshRetries)
	if err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: fmt.Sprintf("ssh: %v", err), JobID: jobID}
	}
	defer client.Close()

	if p.ZeroDowntime {
		return runZeroDowntime(ctx, client, p, jobID, log)
	}
	return runStandard(ctx, client, p, jobID, log)
}

// runStandard is the classic mutable-directory deploy.
func runStandard(ctx context.Context, client *ssh.Client, p *Payload, jobID string, log *joblog.Buffer) Result {
	workDir := p.WorkDir()
	log.WriteString(fmt.Sprintf("==> deploy path: %s\n", workDir))

	// Preflight: ensure required tooling exists (and optionally install).
	if err := runPreflight(ctx, client, p, log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	if err := ensureDeployPath(client, workDir, allowCreateDeployPath(p), log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	var err error

	// 1. Clone / pull source
	switch p.Type {
	case "git":
		err = runGit(ctx, client, p, workDir, log)
	case "upload":
		err = runUpload(ctx, client, p, workDir, log)
	case "docker":
		// Docker deploy: git clone/pull then docker compose up
		err = runGit(ctx, client, p, workDir, log)
	default:
		err = fmt.Errorf("unknown type")
	}
	if err != nil {
		log.WriteString(err.Error() + "\n")
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	// 2. Write .env file
	if len(p.EnvVars) > 0 {
		if err = runWriteEnv(ctx, client, workDir, p.EnvVars, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
	} else {
		// If sshship did not provide env vars, require a .env in the repo to avoid Laravel
		// falling back to defaults (often sqlite), causing confusing runtime errors.
		if err = ensureEnvExists(client, workDir, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
	}

	// 3. If this repo has a frontend build (package.json), make sure node/npm exist.
	if err = ensureNodeIfPackageJSON(client, workDir, log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	// 3. Capture SHA
	var deployedSHA string
	if p.Type == "git" || p.Type == "docker" {
		deployedSHA, _ = captureGitSHA(client, workDir)
		if deployedSHA != "" {
			log.WriteString(fmt.Sprintf("==> SHA: %s\n", deployedSHA))
		}
	}

	// 4. Build commands (and docker compose for docker type)
	if err = runCommands(ctx, client, workDir, p.Commands, log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}
	if p.Type == "docker" {
		if err = runEnsureDocker(ctx, client, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
		if err = runDockerCompose(ctx, client, workDir, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
	}

	// 5. Process restart
	if p.RestartCommand != "" {
		if err = runRestartCommand(ctx, client, workDir, p.RestartCommand, log); err != nil {
			log.WriteString(fmt.Sprintf("WARN: restart command failed: %v\n", err))
		}
	}

	// 6. NGINX
	if p.NginxEnabled && p.NginxDomain != "" {
		if err = runNginx(ctx, client, p, workDir, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
	}

	// 7. SSL
	if p.SslEnabled && p.NginxEnabled && p.NginxDomain != "" {
		if err = runCertbot(ctx, client, p, log); err != nil {
			log.WriteString(fmt.Sprintf("WARN: SSL setup failed: %v\n", err))
		}
	}

	return Result{Status: "success", Logs: log.String(), JobID: jobID, SHA: deployedSHA}
}

// runZeroDowntime deploys into a timestamped releases/ folder, then atomically
// swaps a `current` symlink pointing at the new release. Old releases are pruned.
func runZeroDowntime(ctx context.Context, client *ssh.Client, p *Payload, jobID string, log *joblog.Buffer) Result {
	if p.Type == "docker" {
		log.WriteString("ERROR: Zero-downtime deploy is not supported for Docker Compose projects. Disable zero-downtime in project settings or use a Git (non-Docker) deployment.\n")
		return Result{Status: "failed", Logs: log.String(), Error: "zero-downtime not supported for docker type", JobID: jobID}
	}

	baseDir := p.WorkDir()
	timestamp := fmt.Sprintf("%d", timeNow())
	releaseDir := baseDir + "/releases/" + timestamp
	currentLink := baseDir + "/current"
	keepN := p.KeepReleases
	if keepN <= 0 {
		keepN = 5
	}

	log.WriteString(fmt.Sprintf("==> zero-downtime deploy, release: %s\n", timestamp))
	log.WriteString(fmt.Sprintf("==> base: %s\n", baseDir))

	// Preflight: ensure required tooling exists (and optionally install).
	if err := runPreflight(ctx, client, p, log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	if err := ensureDeployPath(client, baseDir, allowCreateDeployPath(p), log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	var err error

	// 1. Create release dir
	mkScript := fmt.Sprintf("mkdir -p %s", bashSingleQuoted(releaseDir))
	if out, e := sshclient.RunScript(client, mkScript); e != nil {
		log.Write(out)
		return Result{Status: "failed", Logs: log.String(), Error: "mkdir release: " + e.Error(), JobID: jobID}
	}

	// 2. Source code into release dir
	switch p.Type {
	case "git":
		err = runGit(ctx, client, p, releaseDir, log)
	case "upload":
		err = runUpload(ctx, client, p, releaseDir, log)
	default:
		err = fmt.Errorf("unknown type")
	}
	if err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	// 3. Shared .env → symlink into release (or write directly)
	if len(p.EnvVars) > 0 {
		sharedEnv := baseDir + "/shared/.env"
		mkShared := fmt.Sprintf("mkdir -p %s", bashSingleQuoted(baseDir+"/shared"))
		sshclient.RunScript(client, mkShared) //nolint
		if err = runWriteEnv(ctx, client, baseDir+"/shared", p.EnvVars, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
		// Symlink shared/.env into release
		lnScript := fmt.Sprintf("ln -sf %s %s/.env", bashSingleQuoted(sharedEnv), bashSingleQuoted(releaseDir))
		sshclient.RunScript(client, lnScript) //nolint
	} else {
		if err = ensureEnvExists(client, releaseDir, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
	}

	// 4. If this repo has a frontend build (package.json), make sure node/npm exist.
	if err = ensureNodeIfPackageJSON(client, releaseDir, log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	// 4. SHA
	var deployedSHA string
	if p.Type == "git" {
		deployedSHA, _ = captureGitSHA(client, releaseDir)
		if deployedSHA != "" {
			log.WriteString(fmt.Sprintf("==> SHA: %s\n", deployedSHA))
		}
	}

	// 5. Build commands (run inside release dir)
	if err = runCommands(ctx, client, releaseDir, p.Commands, log); err != nil {
		return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
	}

	// 6. Atomic symlink swap
	swapScript := fmt.Sprintf(
		"ln -sfn %s %s && echo 'symlink swapped'",
		bashSingleQuoted(releaseDir),
		bashSingleQuoted(currentLink),
	)
	log.WriteString("--- symlink swap ---\n")
	out, swapErr := sshclient.RunScript(client, swapScript)
	log.Write(out)
	if swapErr != nil {
		return Result{Status: "failed", Logs: log.String(), Error: "symlink swap: " + swapErr.Error(), JobID: jobID}
	}

	// 7. Process restart
	if p.RestartCommand != "" {
		if err = runRestartCommand(ctx, client, currentLink, p.RestartCommand, log); err != nil {
			log.WriteString(fmt.Sprintf("WARN: restart command failed: %v\n", err))
		}
	}

	// 8. NGINX (point at current/ symlink)
	if p.NginxEnabled && p.NginxDomain != "" {
		if err = runNginx(ctx, client, p, currentLink, log); err != nil {
			return Result{Status: "failed", Logs: log.String(), Error: err.Error(), JobID: jobID}
		}
	}

	// 9. SSL
	if p.SslEnabled && p.NginxEnabled && p.NginxDomain != "" {
		if err = runCertbot(ctx, client, p, log); err != nil {
			log.WriteString(fmt.Sprintf("WARN: SSL setup failed: %v\n", err))
		}
	}

	// 10. Prune old releases
	pruneScript := fmt.Sprintf(`
set -euo pipefail
RELEASES_DIR=%s
cd "$RELEASES_DIR"
ls -1dt */ 2>/dev/null | tail -n +%d | xargs -r rm -rf
echo "==> pruned old releases (kept %d)"
`,
		bashSingleQuoted(baseDir+"/releases"),
		keepN+1,
		keepN,
	)
	pruneOut, _ := sshclient.RunScript(client, pruneScript)
	log.Write(pruneOut)

	return Result{Status: "success", Logs: log.String(), JobID: jobID, SHA: deployedSHA}
}

func runGit(ctx context.Context, client *ssh.Client, p *Payload, workDir string, log *joblog.Buffer) error {
	keyMaterial := p.GitDeployKey
	keySource := "project"
	if keyMaterial == "" {
		keyMaterial = p.SSHPrivateKey
		keySource = "server"
	}
	httpToken := strings.TrimSpace(p.GitHTTPToken)

	log.WriteString(fmt.Sprintf("==> git auth: ssh_key_source=%s https_token=%t\n", keySource, httpToken != ""))

	keyB64 := base64.StdEncoding.EncodeToString([]byte(keyMaterial))
	tokenB64 := base64.StdEncoding.EncodeToString([]byte(httpToken))
	repoB64 := base64.StdEncoding.EncodeToString([]byte(p.Repo))
	dp := bashSingleQuoted(workDir)
	dgit := bashSingleQuoted(workDir + "/.git")
	br := bashSingleQuoted(p.Branch)
	keyLine := bashSingleQuoted(keyB64)
	tokenLine := bashSingleQuoted(tokenB64)
	repoLine := bashSingleQuoted(repoB64)

	// If rollback SHA provided, checkout that specific commit
	updateCmd := fmt.Sprintf(`gitx checkout %s && gitx pull origin %s`, br, br)
	if p.RollbackSha != "" {
		sha := bashSingleQuoted(p.RollbackSha)
		updateCmd = fmt.Sprintf(`gitx fetch origin && gitx checkout %s`, sha)
		log.WriteString(fmt.Sprintf("==> Rolling back to SHA: %s\n", p.RollbackSha))
	}

	script := fmt.Sprintf(`set -euo pipefail
KEY_PATH="/tmp/stackpilot-git-$$.key"
ASKPASS_PATH="/tmp/stackpilot-askpass-$$.sh"
cleanup() { rm -f "$KEY_PATH" "$ASKPASS_PATH"; }
trap cleanup EXIT
printf '%%s' %s | base64 -d | tr -d '\r' > "$KEY_PATH"
chmod 600 "$KEY_PATH"
export GIT_TERMINAL_PROMPT=0
REPO="$(printf '%%s' %s | base64 -d | tr -d '\r')"
TOKEN="$(printf '%%s' %s | base64 -d | tr -d '\r')"

if echo "$REPO" | grep -q '^https://'; then
  if ! echo "$TOKEN" | grep -q .; then
    echo "ERROR: https repo URL requires a Git HTTPS token (PAT)."
    echo "TIP: add a token in the project settings (Git HTTPS token) or use an SSH repo URL."
    exit 1
  fi
  cat >"$ASKPASS_PATH" <<'SH'
#!/bin/sh
case "$1" in
  *sername*|*Username*) echo "x-access-token" ;;
  *assword*|*Password*) echo "$TOKEN" ;;
  *) echo "" ;;
esac
SH
  chmod 700 "$ASKPASS_PATH"
  export TOKEN
  export GIT_ASKPASS="$ASKPASS_PATH"
  export SSH_ASKPASS="$ASKPASS_PATH"
  export DISPLAY=:0
  GIT_FLAGS=()
else
  export GIT_SSH_COMMAND="ssh -i $KEY_PATH -o StrictHostKeyChecking=accept-new -o IdentitiesOnly=yes"
  if command -v ssh-keygen >/dev/null 2>&1; then
    if ! ssh-keygen -y -f "$KEY_PATH" >/dev/null 2>&1; then
      echo "ERROR: invalid git deploy key (bad format or passphrase-protected)."
      if head -n 1 "$KEY_PATH" 2>/dev/null | grep -q "BEGIN PRIVATE KEY"; then
        echo "TIP: this looks like a PKCS#8 key (BEGIN PRIVATE KEY). Generate an OpenSSH key with: ssh-keygen -t ed25519 -N \"\""
      else
        echo "TIP: generate an ed25519 key with no passphrase and paste the FULL private key including BEGIN/END lines."
      fi
      echo "ssh-keygen error:"
      ERR="$(ssh-keygen -y -f "$KEY_PATH" 2>&1 1>/dev/null || true)"
      echo "$ERR"
      echo "key preview:"
      head -n 2 "$KEY_PATH" || true
      tail -n 2 "$KEY_PATH" || true
      exit 1
    fi
  fi
  GIT_FLAGS=()
fi

gitx() { git "${GIT_FLAGS[@]}" "$@"; }
git config --global --add safe.directory %s 2>/dev/null || true
if [ ! -d %s ]; then
  mkdir -p %s
  gitx clone --branch %s --single-branch "$REPO" %s
else
  cd %s && %s
fi
`, keyLine, repoLine, tokenLine, dp, dgit, dp, br, dp, dp, updateCmd)

	_ = ctx
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("git prepare: %w", err)
	}
	return nil
}

func captureGitSHA(client *ssh.Client, workDir string) (string, error) {
	dp := bashSingleQuoted(workDir)
	script := fmt.Sprintf("cd %s && git rev-parse HEAD 2>/dev/null || true", dp)
	out, err := sshclient.RunScript(client, script)
	if err != nil {
		return "", err
	}
	return strings.TrimSpace(string(out)), nil
}

func runRestartCommand(ctx context.Context, client *ssh.Client, workDir, cmd string, log *joblog.Buffer) error {
	_ = ctx
	dp := bashSingleQuoted(workDir)
	script := fmt.Sprintf("set -euo pipefail\ncd %s\n%s\n", dp, cmd)
	log.WriteString("--- restart ---\n")
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("restart: %w", err)
	}
	return nil
}

func runUpload(ctx context.Context, client *ssh.Client, p *Payload, workDir string, log *joblog.Buffer) error {
	_ = ctx
	dp := bashSingleQuoted(workDir)
	fu := bashSingleQuoted(p.FileURL)
	script := fmt.Sprintf(`set -euo pipefail
mkdir -p %s
TMP="/tmp/stackpilot-upload-$$.zip"
curl -fsSL %s -o "$TMP"
unzip -o "$TMP" -d %s
rm -f "$TMP"
`, dp, fu, dp)

	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("upload extract: %w", err)
	}
	return nil
}

// runWriteEnv writes a .env file to the deploy directory with all key=value pairs.
func runWriteEnv(ctx context.Context, client *ssh.Client, workDir string, envVars map[string]string, log *joblog.Buffer) error {
	_ = ctx

	// Build the .env content deterministically
	keys := make([]string, 0, len(envVars))
	for k := range envVars {
		keys = append(keys, k)
	}
	sort.Strings(keys)

	var sb strings.Builder
	for _, k := range keys {
		v := envVars[k]
		// Wrap value in double-quotes, escaping existing quotes and backslashes
		v = strings.ReplaceAll(v, `\`, `\\`)
		v = strings.ReplaceAll(v, `"`, `\"`)
		sb.WriteString(k + `="` + v + `"` + "\n")
	}

	envContent := sb.String()
	envB64 := base64.StdEncoding.EncodeToString([]byte(envContent))
	dp := bashSingleQuoted(workDir)
	b64 := bashSingleQuoted(envB64)

	script := fmt.Sprintf(`set -euo pipefail
marker=%s/.sshship_env_bootstrapped
if [ -f %s/.env ]; then
  echo "==> .env: exists; not overwriting"
  exit 0
fi
echo "==> Writing .env (%d vars)"
echo %s | base64 -d > %s/.env
chmod 600 %s/.env
touch "$marker" || true
`, dp, dp, len(envVars), b64, dp, dp)

	log.WriteString("--- env vars ---\n")
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("write .env: %w", err)
	}
	return nil
}

func ensureEnvExists(client *ssh.Client, workDir string, log *joblog.Buffer) error {
	dp := bashSingleQuoted(workDir)
	script := fmt.Sprintf(`set -euo pipefail
# Only bootstrap from .env.example once (first-time init).
# If .env gets deleted later, do NOT recreate it automatically.
marker=%s/.sshship_env_bootstrapped
if [ -f %s/.env ]; then
  echo "==> .env: found"
  exit 0
fi
if [ -f "$marker" ]; then
  echo "ERROR: .env is missing. (bootstrap already ran once; not recreating)"
  echo "Fix: restore .env (or add env vars in sshship so it can generate .env), then redeploy."
  exit 1
fi
if [ -f %s/.env.example ]; then
  echo "==> .env: missing, copying from .env.example"
  cp -n %s/.env.example %s/.env 2>/dev/null || cp %s/.env.example %s/.env
  chmod 600 %s/.env || true
  touch "$marker" || true
  exit 0
fi
echo "ERROR: .env is missing and sshship did not provide env vars."
echo "Fix: add env vars in the sshship project so it can generate .env, then redeploy."
exit 1
`, dp, dp, dp, dp, dp, dp, dp, dp)
	log.WriteString("--- env vars ---\n")
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf(".env missing: %w", err)
	}
	return nil
}

func ensureNodeIfPackageJSON(client *ssh.Client, workDir string, log *joblog.Buffer) error {
	dp := bashSingleQuoted(workDir)
	script := fmt.Sprintf(`set -euo pipefail
cd %s
if [ ! -f package.json ]; then
  exit 0
fi
echo "==> detected package.json; ensuring node/npm"
`, dp)
	log.WriteString("--- node preflight ---\n")
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("node preflight check: %w", err)
	}

	pre := buildPreflightScript([]string{"node", "npm"}, true)
	out, err = sshclient.RunScript(client, pre)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("node/npm install: %w", err)
	}
	return nil
}

func runCommands(ctx context.Context, client *ssh.Client, deployPath string, commands []string, log *joblog.Buffer) error {
	_ = ctx
	dp := bashSingleQuoted(deployPath)
	for i, cmd := range commands {
		cmd = strings.TrimSpace(cmd)
		if cmd == "" {
			continue
		}
		script := fmt.Sprintf("set -euo pipefail\ncd %s\n%s\n", dp, cmd)
		log.WriteString(fmt.Sprintf("--- command %d ---\n", i+1))
		out, err := sshclient.RunScript(client, script)
		log.Write(out)
		if err != nil {
			return fmt.Errorf("command %d failed: %w", i+1, err)
		}
	}
	return nil
}

// runNginx writes the nginx server block, enables the site, tests config, and reloads.
func runNginx(ctx context.Context, client *ssh.Client, p *Payload, workDir string, log *joblog.Buffer) error {
	_ = ctx

	siteName := sanitizeSiteName(p.NginxDomain)
	configContent := p.NginxConfig
	// IMPORTANT: If nginx_config is blank, we should not overwrite an existing vhost on
	// subsequent deploys. Users (or certbot --nginx) may have modified the live file
	// (e.g. added SSL blocks). In that case, we only test + reload.
	//
	// If there's no existing vhost file yet, we fall back to our default template.
	usingDefault := false
	if strings.TrimSpace(configContent) == "" {
		usingDefault = true
		configContent = defaultNginxConfig(p.NginxDomain, workDir)
	}

	configB64 := base64.StdEncoding.EncodeToString([]byte(configContent))
	configLine := bashSingleQuoted(configB64)

	acmeSetup := ""
	if w := strings.TrimSpace(p.NginxAcmeWebroot); w != "" {
		d := bashSingleQuoted(w)
		acmeSetup = fmt.Sprintf("echo '==> ACME webroot (balancer only, not deploy_path): %s'\nmkdir -p %s\nchmod 755 %s\n", w, d, d)
	}

	script := fmt.Sprintf(`set -euo pipefail
echo "==> NGINX: site=%s"
%s
# Only write the vhost file when content actually changes.
desired="$(echo %s | base64 -d)"
site_name=%s
default_avail=%s
default_enabled=%s

find_match() {
  local domain="$1"
  local d="$2"
  [ -d "$d" ] || return 1
  for f in "$d"/*; do
    [ -e "$f" ] || continue
    [ -f "$f" ] || continue
    if grep -E "^[[:space:]]*server_name[[:space:]]+.*(^|[[:space:]])${domain}([[:space:]]|;)" "$f" >/dev/null 2>&1; then
      echo "$f"
      return 0
    fi
  done
  return 1
}

domain_lc="$(echo %s | tr -d '\r' | tr '[:upper:]' '[:lower:]')"
match=""
real=""
if [ %d -eq 1 ]; then
  match="$(find_match "$domain_lc" /etc/nginx/sites-enabled || true)"
  if [ -z "$match" ]; then
    match="$(find_match "$domain_lc" /etc/nginx/sites-available || true)"
  fi
  if [ -n "$match" ]; then
    if command -v readlink >/dev/null 2>&1; then
      real="$(readlink -f "$match" 2>/dev/null || echo "$match")"
    else
      real="$match"
    fi
  fi
fi

target="$default_avail"
if [ -n "$real" ] && [ -f "$real" ]; then
  target="$real"
fi

current=""
if [ -f "$target" ]; then
  current="$(cat "$target")"
fi

if [ %d -eq 1 ] && [ -n "$real" ] && [ -f "$real" ]; then
  echo "==> NGINX: nginx_config is blank; preserving existing vhost (no rewrite)"
elif [ "$current" != "$desired" ]; then
  # If a vhost already exists (often modified by certbot), never overwrite it on redeploy.
  if [ -n "$real" ] && [ -f "$real" ]; then
    echo "==> NGINX: existing vhost detected; preserving (no rewrite)"
  else
    echo "==> NGINX: config changed; writing vhost"
    echo "$desired" > "$default_avail"
    ln -sf "$default_avail" "$default_enabled"
  fi
else
  echo "==> NGINX: config unchanged; not rewriting"
  # Ensure it's enabled when using managed config
  if [ %d -eq 0 ]; then
    ln -sf "$default_avail" "$default_enabled"
  fi
fi
if [ "$(id -u)" -eq 0 ]; then
  nginx -t
else
  if command -v sudo >/dev/null 2>&1; then
    if sudo -n nginx -t >/dev/null 2>&1; then
      sudo -n nginx -t
    else
      nginx -t
    fi
  else
    nginx -t
  fi
fi
if command -v systemctl >/dev/null 2>&1; then
  if [ "$(id -u)" -eq 0 ]; then
    systemctl reload nginx 2>/dev/null || systemctl restart nginx 2>/dev/null || true
  else
    if command -v sudo >/dev/null 2>&1; then
      sudo -n systemctl reload nginx 2>/dev/null || sudo -n systemctl restart nginx 2>/dev/null || true
    fi
    systemctl reload nginx 2>/dev/null || systemctl restart nginx 2>/dev/null || true
  fi
fi
if nginx -s reload 2>/dev/null; then
  echo "==> NGINX reloaded successfully"
  exit 0
fi
echo "==> NGINX reload failed; attempting start"
nginx 2>/dev/null || true
nginx -s reload 2>/dev/null || true
echo "==> NGINX configured"
`, p.NginxDomain,
		acmeSetup,
		configLine,
		bashSingleQuoted(siteName),
		bashSingleQuoted("/etc/nginx/sites-available/"+siteName),
		bashSingleQuoted("/etc/nginx/sites-enabled/"+siteName),
		bashSingleQuoted(p.NginxDomain),
		boolToInt(usingDefault),
		boolToInt(usingDefault),
		boolToInt(usingDefault),
	)

	log.WriteString("--- nginx ---\n")
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("nginx setup failed: %w", err)
	}
	return nil
}

func boolToInt(b bool) int {
	if b {
		return 1
	}
	return 0
}

// runCertbot obtains/renews an SSL certificate via certbot.
// Every hostname and the email are shell-quoted; Validate() has already rejected anything odd.
func runCertbot(ctx context.Context, client *ssh.Client, p *Payload, log *joblog.Buffer) error {
	_ = ctx

	names, err := DomainNames(p.NginxDomain)
	if err != nil {
		return err
	}
	var dFlags []string
	for _, n := range names {
		if strings.HasPrefix(n, "*.") || net.ParseIP(n) != nil {
			continue // wildcards need DNS-01, and IPs can't get a standard certificate
		}
		dFlags = append(dFlags, "-d "+ShellQuote(n))
	}
	if len(dFlags) == 0 {
		return fmt.Errorf("no hostnames eligible for HTTP validation (wildcards need DNS validation)")
	}
	account := "--register-unsafely-without-email"
	if p.SslEmail != "" {
		account = "-m " + ShellQuote(p.SslEmail)
	}

	script := fmt.Sprintf(`set -euo pipefail
echo "==> Obtaining SSL certificate for %s"
certbot --nginx %s --non-interactive --agree-tos %s --redirect --keep-until-expiring
echo "==> SSL certificate obtained/renewed successfully"
`, ShellQuote(strings.Join(names, " ")), strings.Join(dFlags, " "), account)

	log.WriteString("--- ssl/certbot ---\n")
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("certbot: %w", err)
	}
	return nil
}

// ensureDockerBash installs Docker Engine + Compose when missing (Debian/Ubuntu plugin or get.docker.com).
// Requires root SSH or passwordless sudo. Idempotent if Compose is already usable.
const ensureDockerBash = `set -euo pipefail

has_compose() {
	if docker compose version >/dev/null 2>&1; then return 0; fi
	if sudo -n docker compose version >/dev/null 2>&1; then return 0; fi
	if command -v docker-compose >/dev/null 2>&1 && docker-compose version >/dev/null 2>&1; then return 0; fi
	if sudo -n docker-compose version >/dev/null 2>&1; then return 0; fi
	return 1
}

if has_compose; then
	echo "==> docker: Engine and Compose already available"
	exit 0
fi

echo "==> docker: Compose not found; attempting bootstrap..."

SUDO=""
if [[ $(id -u) -ne 0 ]]; then
	# Some servers intentionally restrict NOPASSWD to specific commands (good!).
	# Don't probe with sudo -n true (may be disallowed). Instead probe with commands
	# we actually need here (apt-get/systemctl).
	if sudo -n apt-get -v >/dev/null 2>&1 || sudo -n systemctl --version >/dev/null 2>&1; then
		SUDO="sudo -n "
	else
		echo "ERROR: need root or passwordless sudo to install Docker. See https://docs.docker.com/engine/install/"
		exit 1
	fi
fi

if command -v docker >/dev/null 2>&1 || ${SUDO}bash -c 'command -v docker' >/dev/null 2>&1; then
	if command -v apt-get >/dev/null 2>&1; then
		echo "==> docker: trying docker-compose-plugin via apt..."
		${SUDO}apt-get update -qq
		${SUDO}env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq docker-compose-plugin 2>&1 || true
	fi
fi

if has_compose; then
	echo "==> docker: Compose available after plugin install"
	exit 0
fi

if ! command -v curl >/dev/null 2>&1 && ! command -v wget >/dev/null 2>&1; then
	echo "ERROR: curl or wget required to download the Docker installer"
	exit 1
fi

echo "==> docker: running get.docker.com installer (requires outbound HTTPS)..."
if command -v curl >/dev/null 2>&1; then
	curl -fsSL https://get.docker.com | ${SUDO}sh
else
	wget -qO- https://get.docker.com | ${SUDO}sh
fi

${SUDO}systemctl enable --now docker 2>/dev/null || ${SUDO}service docker start 2>/dev/null || true

if ! has_compose; then
	echo "ERROR: Docker is installed but Compose is still unavailable. Install the Compose plugin manually."
	exit 1
fi
echo "==> docker: bootstrap complete"
`

func runEnsureDocker(ctx context.Context, client *ssh.Client, log *joblog.Buffer) error {
	_ = ctx
	log.WriteString("--- docker bootstrap ---\n")
	out, err := sshclient.RunScript(client, ensureDockerBash)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("docker bootstrap: %w", err)
	}
	return nil
}

// runDockerCompose runs docker compose up --build in the working directory (builds images per compose file).
func runDockerCompose(ctx context.Context, client *ssh.Client, workDir string, log *joblog.Buffer) error {
	_ = ctx
	log.WriteString("==> docker: compose up --build -d (image build + start)\n")
	script := fmt.Sprintf(`
set -euo pipefail
cd %s
run_up() {
	if docker compose version >/dev/null 2>&1; then docker compose up --build -d --remove-orphans; return $?; fi
	if sudo -n docker compose version >/dev/null 2>&1; then sudo -n docker compose up --build -d --remove-orphans; return $?; fi
	if command -v docker-compose >/dev/null 2>&1; then docker-compose up --build -d --remove-orphans; return $?; fi
	if sudo -n docker-compose version >/dev/null 2>&1; then sudo -n docker-compose up --build -d --remove-orphans; return $?; fi
	return 1
}
if ! run_up; then
	echo "ERROR: could not run docker compose; ensure Docker is installed and this user can run it (or passwordless sudo)."
	exit 1
fi
`, bashSingleQuoted(workDir))
	out, err := sshclient.RunScript(client, script)
	log.Write(out)
	if err != nil {
		return fmt.Errorf("docker compose: %w", err)
	}
	return nil
}

func sanitizeSiteName(domain string) string {
	host := domain
	if idx := strings.LastIndex(domain, ":"); idx != -1 {
		host = domain[:idx]
	}
	safe := strings.NewReplacer("/", "_", " ", "_", "\\", "_").Replace(host)
	return filepath.Base(safe)
}

func defaultNginxConfig(domain, deployPath string) string {
	return fmt.Sprintf(`map $http_upgrade $connection_upgrade {
    default upgrade;
    '' close;
}

server {
    listen 80;
    server_name %s;

    root %s;
    index index.html index.htm;

    location / {
        # Safe default when no custom NGINX config is provided:
        # - serve static files from the deploy path when present
        # - otherwise reverse-proxy to a local app (common for Node.js)
        try_files $uri $uri/ @app;
    }

    location @app {
        proxy_pass http://127.0.0.1:3000;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_cache_bypass $http_upgrade;
    }

    access_log /var/log/nginx/%s-access.log;
    error_log  /var/log/nginx/%s-error.log;
}
`, domain, deployPath, domain, domain)
}
