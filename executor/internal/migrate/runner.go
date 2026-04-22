package migrate

import (
	"bytes"
	"context"
	"fmt"
	"io"
	"sort"
	"strings"
	"time"

	"github.com/stackpilot/executor/internal/sshclient"
	"golang.org/x/crypto/ssh"
)

type Result struct {
	JobID  string
	Status string
	Logs   string
	Error  string
}

func Run(ctx context.Context, req *Request, sshRetries int) Result {
	jobID := fmt.Sprintf("mig-%s-%d", req.MigrationID, time.Now().Unix())
	var log bytes.Buffer

	write := func(line string) {
		_, _ = log.WriteString(line)
		if !strings.HasSuffix(line, "\n") {
			_, _ = log.WriteString("\n")
		}
	}

	write("== sshship migration ==")
	write(fmt.Sprintf("migration_id=%s", req.MigrationID))
	write("non_destructive=true")

	src, err := sshclient.Dial(ctx, req.Source.Host, req.Source.Port, req.Source.SSHUser, req.Source.SSHPrivateKey, req.Source.SSHKnownHosts, sshRetries)
	if err != nil {
		return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: "source ssh: " + err.Error()}
	}
	defer src.Close()

	dst, err := sshclient.Dial(ctx, req.Target.Host, req.Target.Port, req.Target.SSHUser, req.Target.SSHPrivateKey, req.Target.SSHKnownHosts, sshRetries)
	if err != nil {
		return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: "target ssh: " + err.Error()}
	}
	defer dst.Close()

	// Preflight: ensure required binaries exist; attempt auto-install when possible.
	write("")
	write("--- preflight ---")
	if err := runPreflight(ctx, src, preflightRequirements(req, "source"), write, "source"); err != nil {
		return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: err.Error()}
	}
	if err := runPreflight(ctx, dst, preflightRequirements(req, "target"), write, "target"); err != nil {
		return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: err.Error()}
	}

	if len(req.FilesPaths) > 0 {
		write("")
		write("-- files --")
		for _, p := range req.FilesPaths {
			p = strings.TrimSpace(p)
			if p == "" {
				continue
			}
			if err := copyPathTar(ctx, src, dst, p, write); err != nil {
				return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: err.Error()}
			}
		}

		// After copying files, detect additional toolchain requirements on the target
		// (php/composer, node/npm, git, docker, etc.) and auto-install them when possible.
		write("")
		write("--- requirements (target) ---")
		appReqs, derr := detectRequirementsFromPaths(ctx, dst, req.FilesPaths, write)
		if derr != nil {
			return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: derr.Error()}
		}
		if err := runPreflight(ctx, dst, appReqs, write, "target"); err != nil {
			return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: err.Error()}
		}
	} else {
		write("")
		write("-- files: skipped --")
	}

	if req.DB != nil {
		write("")
		write("-- database --")
		if err := migrateDB(ctx, src, dst, req.DB, write); err != nil {
			return Result{JobID: jobID, Status: "failed", Logs: log.String(), Error: err.Error()}
		}
	} else {
		write("")
		write("-- database: skipped --")
	}

	write("")
	write("== done ==")
	return Result{JobID: jobID, Status: "success", Logs: log.String()}
}

func preflightRequirements(req *Request, side string) []string {
	need := map[string]bool{}

	// Files copy uses tar on both.
	if len(req.FilesPaths) > 0 {
		need["tar"] = true
	}

	// DB clients differ by engine and side.
	if req.DB != nil {
		switch req.DB.Engine {
		case "mysql":
			if side == "source" {
				need["mysqldump"] = true
			}
			if side == "target" {
				need["mysql"] = true
			}
		case "postgres":
			if side == "source" {
				need["pg_dump"] = true
			}
			if side == "target" {
				need["psql"] = true
			}
		case "mongo":
			if side == "source" {
				need["mongodump"] = true
			}
			if side == "target" {
				need["mongorestore"] = true
			}
		}
	}

	out := make([]string, 0, len(need))
	for k := range need {
		out = append(out, k)
	}
	sort.Strings(out)
	return out
}

func runPreflight(ctx context.Context, client *ssh.Client, requirements []string, write func(string), label string) error {
	_ = ctx
	if len(requirements) == 0 {
		write(fmt.Sprintf("==> preflight (%s): ok", label))
		return nil
	}

	req := strings.Join(requirements, " ")
	// Always attempt auto-install when possible (root or passwordless sudo required).
	script := fmt.Sprintf(`set -euo pipefail

REQ=%q
has() { command -v "$1" >/dev/null 2>&1; }
want() { echo "$REQ" | tr ' ' '\n' | grep -qx "$1"; }

SUDO=""
if [ "$(id -u)" -ne 0 ]; then
  # Some servers intentionally restrict NOPASSWD to specific commands (good!).
  # Don't probe with sudo -n true (may be disallowed). Instead probe using commands
  # we actually need for migrations (apt-get/systemctl).
  if sudo -n apt-get -v >/dev/null 2>&1 || sudo -n systemctl --version >/dev/null 2>&1; then
    SUDO="sudo -n "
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
if want docker && ! has docker; then missing="$missing docker"; fi

if want curl_or_wget; then
  if ! has curl && ! has wget; then missing="$missing curl"; fi
fi

if want node && ! has node; then missing="$missing nodejs"; fi
if want npm && ! has npm; then missing="$missing npm"; fi

if want composer && ! has composer; then missing="$missing composer"; fi
if want mysqldump && ! has mysqldump; then missing="$missing mysqldump"; fi
if want mysql && ! has mysql; then missing="$missing mysql"; fi
if want pg_dump && ! has pg_dump; then missing="$missing pg_dump"; fi
if want psql && ! has psql; then missing="$missing psql"; fi
if want mongodump && ! has mongodump; then missing="$missing mongodump"; fi
if want mongorestore && ! has mongorestore; then missing="$missing mongorestore"; fi

if [ -z "${missing// }" ]; then
  echo "==> preflight: ok"
  exit 0
fi

echo "==> preflight: missing:${missing}"

if [ "$(id -u)" -ne 0 ] && [ -z "$SUDO" ]; then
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

# Package mapping
pkgs=""
for item in $missing; do
  case "$item" in
    bash) pkgs="$pkgs bash";;
    tar) pkgs="$pkgs tar";;
    unzip) pkgs="$pkgs unzip";;
    git) pkgs="$pkgs git";;
    php) pkgs="$pkgs php";;
    curl) pkgs="$pkgs curl";;
    nodejs) pkgs="$pkgs nodejs";;
    npm) pkgs="$pkgs npm";;
    docker)
      case "$pm" in
        apt) pkgs="$pkgs docker.io";;
        *) pkgs="$pkgs docker";;
      esac
      ;;
    mysqldump|mysql)
      # Prefer mysql-client; fallback mariadb-client.
      pkgs="$pkgs mysql-client";;
    pg_dump|psql)
      pkgs="$pkgs postgresql-client";;
    mongodump|mongorestore)
      pkgs="$pkgs mongodb-database-tools";;
    composer) ;; # installed via installer below
  esac
done

echo "==> preflight: installing:${pkgs}"
if ! install_pkg $pkgs; then
  # MySQL client fallback for distros without mysql-client
  if echo "$pkgs" | grep -q "mysql-client"; then
    echo "==> preflight: retrying mysql client as mariadb-client"
    install_pkg mariadb-client
  else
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

echo "==> preflight: done"
`, req)

	out, err := sshclient.RunScript(client, script)
	write(fmt.Sprintf("==> preflight (%s):", label))
	write(strings.TrimSpace(string(out)))
	if err != nil {
		return fmt.Errorf("preflight (%s): %w", label, err)
	}
	return nil
}

func detectRequirementsFromPaths(ctx context.Context, client *ssh.Client, paths []string, write func(string)) ([]string, error) {
	_ = ctx
	clean := make([]string, 0, len(paths))
	for _, p := range paths {
		p = strings.TrimSpace(p)
		if p == "" {
			continue
		}
		clean = append(clean, p)
	}
	if len(clean) == 0 {
		write("==> detected: none")
		return nil, nil
	}

	var sb strings.Builder
	sb.WriteString("set -euo pipefail\n")
	sb.WriteString("need=''\n")
	sb.WriteString("add_need() { case \" $need \" in *\" $1 \"*) : ;; *) need=\"$need $1\";; esac }\n")

	for _, p := range clean {
		sb.WriteString(fmt.Sprintf("P=%q\n", p))
		sb.WriteString("if [ -d \"$P/.git\" ]; then add_need git; fi\n")
		sb.WriteString("if [ -f \"$P/composer.json\" ] || [ -f \"$P/artisan\" ]; then add_need php; add_need composer; add_need unzip; add_need curl_or_wget; fi\n")
		sb.WriteString("if [ -f \"$P/package.json\" ]; then add_need node; add_need npm; fi\n")
		sb.WriteString("if [ -f \"$P/docker-compose.yml\" ] || [ -f \"$P/docker-compose.yaml\" ] || [ -f \"$P/compose.yml\" ] || [ -f \"$P/compose.yaml\" ]; then add_need docker; fi\n")
	}

	sb.WriteString("echo \"$need\"\n")

	out, err := sshclient.RunScript(client, sb.String())
	if err != nil {
		return nil, fmt.Errorf("detect requirements: %w", err)
	}
	line := strings.TrimSpace(string(out))
	if line == "" {
		write("==> detected: none")
		return nil, nil
	}
	reqs := strings.Fields(line)
	write("==> detected: " + strings.Join(reqs, " "))
	return reqs, nil
}

func copyPathTar(ctx context.Context, src *ssh.Client, dst *ssh.Client, absPath string, write func(string)) error {
	if !strings.HasPrefix(absPath, "/") {
		return fmt.Errorf("files path must be absolute: %s", absPath)
	}
	if strings.Contains(absPath, "..") {
		return fmt.Errorf("files path contains '..': %s", absPath)
	}

	rel := strings.TrimPrefix(absPath, "/")
	write("copy " + absPath)

	// src: tar path to stdout
	sSrc, err := src.NewSession()
	if err != nil {
		return fmt.Errorf("source session: %w", err)
	}
	defer sSrc.Close()

	stdout, err := sSrc.StdoutPipe()
	if err != nil {
		return fmt.Errorf("source stdout: %w", err)
	}
	stderr, err := sSrc.StderrPipe()
	if err != nil {
		return fmt.Errorf("source stderr: %w", err)
	}

	// dst: ensure root exists then extract from stdin
	sDst, err := dst.NewSession()
	if err != nil {
		return fmt.Errorf("target session: %w", err)
	}
	defer sDst.Close()

	stdin, err := sDst.StdinPipe()
	if err != nil {
		return fmt.Errorf("target stdin: %w", err)
	}
	dstErr, err := sDst.StderrPipe()
	if err != nil {
		return fmt.Errorf("target stderr: %w", err)
	}

	// We extract under /, preserving the absolute path via rel path.
	cmdDst := fmt.Sprintf("set -e; tar -C / -xzf - %q 2>&1", rel)
	cmdSrc := fmt.Sprintf("set -e; tar -C / -czf - %q 2>&1", rel)

	if err := sDst.Start(cmdDst); err != nil {
		return fmt.Errorf("target start: %w", err)
	}
	if err := sSrc.Start(cmdSrc); err != nil {
		return fmt.Errorf("source start: %w", err)
	}

	// Pump tar stream
	copyErrCh := make(chan error, 1)
	go func() {
		_, err := io.Copy(stdin, stdout)
		_ = stdin.Close()
		copyErrCh <- err
	}()

	// Capture stderr tails (avoid huge)
	srcStderrB, _ := io.ReadAll(io.LimitReader(stderr, 64<<10))
	dstStderrB, _ := io.ReadAll(io.LimitReader(dstErr, 64<<10))

	_ = sSrc.Wait()
	_ = sDst.Wait()
	copyErr := <-copyErrCh
	if copyErr != nil {
		return fmt.Errorf("file stream copy failed: %w", copyErr)
	}

	if len(srcStderrB) > 0 {
		write("source: " + strings.TrimSpace(string(srcStderrB)))
	}
	if len(dstStderrB) > 0 {
		write("target: " + strings.TrimSpace(string(dstStderrB)))
	}

	write("ok " + absPath)
	return nil
}

func migrateDB(ctx context.Context, src *ssh.Client, dst *ssh.Client, db *DBParams, write func(string)) error {
	switch db.Engine {
	case "postgres":
		return pipePostgres(ctx, src, dst, db, write)
	case "mysql":
		return pipeMySQL(ctx, src, dst, db, write)
	case "mongo":
		return pipeMongo(ctx, src, dst, db, write)
	default:
		return fmt.Errorf("unsupported db engine: %s", db.Engine)
	}
}

func pipePostgres(ctx context.Context, src *ssh.Client, dst *ssh.Client, db *DBParams, write func(string)) error {
	write("postgres dump → restore (target must already have db/user)")

	sSrc, err := src.NewSession()
	if err != nil {
		return fmt.Errorf("pg source session: %w", err)
	}
	defer sSrc.Close()
	sDst, err := dst.NewSession()
	if err != nil {
		return fmt.Errorf("pg target session: %w", err)
	}
	defer sDst.Close()

	stdout, _ := sSrc.StdoutPipe()
	srcErr, _ := sSrc.StderrPipe()
	stdin, _ := sDst.StdinPipe()
	dstErr, _ := sDst.StderrPipe()

	cmdDump := fmt.Sprintf("export PGPASSWORD=%q; pg_dump -h %q -p %d -U %q --no-owner --no-privileges %q 2>&1", db.Pass, db.Host, db.Port, db.User, db.Name)
	cmdRestore := fmt.Sprintf("export PGPASSWORD=%q; psql -h %q -p %d -U %q %q 2>&1", db.Pass, db.Host, db.Port, db.User, db.Name)

	if err := sDst.Start(cmdRestore); err != nil {
		return fmt.Errorf("pg restore start: %w", err)
	}
	if err := sSrc.Start(cmdDump); err != nil {
		return fmt.Errorf("pg dump start: %w", err)
	}

	copyErrCh := make(chan error, 1)
	go func() {
		_, err := io.Copy(stdin, stdout)
		_ = stdin.Close()
		copyErrCh <- err
	}()

	srcErrB, _ := io.ReadAll(io.LimitReader(srcErr, 64<<10))
	dstErrB, _ := io.ReadAll(io.LimitReader(dstErr, 64<<10))
	_ = sSrc.Wait()
	_ = sDst.Wait()
	if err := <-copyErrCh; err != nil {
		return fmt.Errorf("pg stream copy failed: %w", err)
	}

	if len(srcErrB) > 0 {
		write("source: " + strings.TrimSpace(string(srcErrB)))
	}
	if len(dstErrB) > 0 {
		write("target: " + strings.TrimSpace(string(dstErrB)))
	}
	write("postgres ok")
	return nil
}

func pipeMySQL(ctx context.Context, src *ssh.Client, dst *ssh.Client, db *DBParams, write func(string)) error {
	write("mysql dump → restore (non-destructive)")

	// Ensure target has a running server and the database exists.
	if err := ensureMySQLTargetReady(ctx, dst, db, write); err != nil {
		return err
	}

	sSrc, err := src.NewSession()
	if err != nil {
		return fmt.Errorf("mysql source session: %w", err)
	}
	defer sSrc.Close()
	sDst, err := dst.NewSession()
	if err != nil {
		return fmt.Errorf("mysql target session: %w", err)
	}
	defer sDst.Close()

	stdout, _ := sSrc.StdoutPipe()
	srcErr, _ := sSrc.StderrPipe()
	stdin, _ := sDst.StdinPipe()
	dstErr, _ := sDst.StderrPipe()

	// Note: do NOT redirect stderr to stdout here; we capture stderr separately so we can show real errors.
	// Also: keep it non-destructive (no drop database).
	cmdDump, dumpDesc := buildMySQLDumpCommand(db)
	cmdRestore, restoreDesc := buildMySQLRestoreCommand(db)
	write("mysql dump: " + dumpDesc)
	write("mysql restore: " + restoreDesc)

	if err := sDst.Start(cmdRestore); err != nil {
		return fmt.Errorf("mysql restore start: %w", err)
	}
	if err := sSrc.Start(cmdDump); err != nil {
		return fmt.Errorf("mysql dump start: %w", err)
	}

	copyErrCh := make(chan error, 1)
	go func() {
		_, err := io.Copy(stdin, stdout)
		_ = stdin.Close()
		copyErrCh <- err
	}()

	srcErrB, _ := io.ReadAll(io.LimitReader(srcErr, 64<<10))
	dstErrB, _ := io.ReadAll(io.LimitReader(dstErr, 64<<10))

	waitSrc := sSrc.Wait()
	waitDst := sDst.Wait()
	copyErr := <-copyErrCh

	// Always print stderr if present (it usually contains the real cause: auth, missing client, db missing, etc.)
	if len(srcErrB) > 0 {
		write("source: " + strings.TrimSpace(string(srcErrB)))
	}
	if len(dstErrB) > 0 {
		write("target: " + strings.TrimSpace(string(dstErrB)))
	}

	// Prefer reporting command failures; io.Copy can return EOF when a remote side closes early.
	if waitSrc != nil || waitDst != nil {
		if waitSrc != nil && waitDst != nil {
			return fmt.Errorf("mysql dump+restore failed (source=%v target=%v)", waitSrc, waitDst)
		}
		if waitSrc != nil {
			return fmt.Errorf("mysql dump failed: %v", waitSrc)
		}
		return fmt.Errorf("mysql restore failed: %v", waitDst)
	}
	if copyErr != nil {
		return fmt.Errorf("mysql stream copy failed: %w", copyErr)
	}

	write("mysql ok")
	return nil
}

func buildMySQLDumpCommand(db *DBParams) (cmd string, desc string) {
	isLocal := db.Host == "localhost" || db.Host == "127.0.0.1" || db.Host == "::1"

	// Prefer socket auth for root on local host (Ubuntu often uses auth_socket).
	if db.User == "root" && isLocal {
		return fmt.Sprintf(
			`set -euo pipefail; mysqldump --single-transaction --routines --triggers --events %q`,
			db.Name,
		), "socket (root)"
	}

	return fmt.Sprintf(
		`set -euo pipefail; export MYSQL_PWD=%q; mysqldump -h %q -P %d -u %q --single-transaction --routines --triggers --events %q`,
		db.Pass, db.Host, db.Port, db.User, db.Name,
	), fmt.Sprintf("tcp %s@%s:%d", db.User, db.Host, db.Port)
}

func buildMySQLRestoreCommand(db *DBParams) (cmd string, desc string) {
	isLocal := db.Host == "localhost" || db.Host == "127.0.0.1" || db.Host == "::1"
	if db.User == "root" && isLocal {
		return fmt.Sprintf(
			`set -euo pipefail; mysql %q`,
			db.Name,
		), "socket (root)"
	}
	return fmt.Sprintf(
		`set -euo pipefail; export MYSQL_PWD=%q; mysql -h %q -P %d -u %q %q`,
		db.Pass, db.Host, db.Port, db.User, db.Name,
	), fmt.Sprintf("tcp %s@%s:%d", db.User, db.Host, db.Port)
}

func ensureMySQLTargetReady(ctx context.Context, dst *ssh.Client, db *DBParams, write func(string)) error {
	_ = ctx
	write("mysql target: ensure server + database")

	script := fmt.Sprintf(`set -euo pipefail

DB=%q
HOST=%q
PORT=%d
USER=%q
PASS=%q

has() { command -v "$1" >/dev/null 2>&1; }

SUDO=""
if [ "$(id -u)" -ne 0 ]; then
  # Some servers intentionally restrict NOPASSWD to specific commands (good!).
  # Don't probe with sudo -n true (may be disallowed). Instead probe using commands
  # we actually need for migrations (apt-get/systemctl).
  if sudo -n apt-get -v >/dev/null 2>&1 || sudo -n systemctl --version >/dev/null 2>&1; then
    SUDO="sudo -n "
  fi
fi

pm=""
if has apt-get; then pm="apt"; fi

start_service() {
  if command -v systemctl >/dev/null 2>&1; then
    if systemctl list-unit-files 2>/dev/null | grep -q '^mysql\.service'; then ${SUDO}systemctl enable --now mysql >/dev/null 2>&1 || true; fi
    if systemctl list-unit-files 2>/dev/null | grep -q '^mariadb\.service'; then ${SUDO}systemctl enable --now mariadb >/dev/null 2>&1 || true; fi
  fi
}

mysql_cmd() {
  # Use the actual connection parameters, not an unauthenticated socket probe.
  # If the migration targets a local MySQL and user=root with no password, prefer sudo mysql.
  if [ -z "$HOST" ] || [ "$HOST" = "localhost" ] || [ "$HOST" = "127.0.0.1" ] || [ "$HOST" = "::1" ]; then
    if [ "$USER" = "root" ] && [ -z "$PASS" ]; then
      if [ -n "$SUDO" ]; then
        echo "${SUDO}mysql"
        return 0
      fi
      echo "mysql"
      return 0
    fi
  fi
  # TCP / password auth
  echo "env MYSQL_PWD=\"$PASS\" mysql -h \"$HOST\" -P \"$PORT\" -u \"$USER\""
}

ensure_client() {
  if has mysql; then return 0; fi
  echo "==> mysql: client missing"
  if [ "$pm" = "apt" ]; then
    if [ -z "$SUDO" ] && [ "$(id -u)" -ne 0 ]; then
      echo "ERROR: need root or passwordless sudo to install mysql client"
      exit 1
    fi
    ${SUDO}apt-get update -qq
    ${SUDO}env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mysql-client 2>&1 || ${SUDO}env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mariadb-client 2>&1
    return 0
  fi
  echo "ERROR: missing mysql client and no supported package manager"
  exit 1
}

ensure_server() {
  ensure_client

  CMD="$(mysql_cmd)"
  if bash -c "$CMD -e 'select 1'" >/dev/null 2>&1; then
    return 0
  fi

  echo "==> mysql: server not reachable; attempting install/start"
  if [ -z "$SUDO" ] && [ "$(id -u)" -ne 0 ]; then
    echo "ERROR: need root or passwordless sudo to install mysql-server"
    exit 1
  fi
  if [ "$pm" = "apt" ]; then
    ${SUDO}apt-get update -qq
    ${SUDO}env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mysql-server 2>&1 || ${SUDO}env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mariadb-server 2>&1
    start_service
  else
    echo "ERROR: unsupported package manager for mysql-server auto-install"
    exit 1
  fi

  CMD="$(mysql_cmd)"
  if ! bash -c "$CMD -e 'select 1'" >/dev/null 2>&1; then
    echo "ERROR: mysql server still not reachable after install/start"
    exit 1
  fi
}

ensure_server
echo "==> mysql: create database if missing: $DB"
case "$DB" in
  (*[!A-Za-z0-9_]*|'')
    echo "ERROR: unsupported database name for auto-create: $DB"
    exit 1
    ;;
esac
CMD="$(mysql_cmd)"
bash -c "$CMD -e \"CREATE DATABASE IF NOT EXISTS $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\"" 2>&1
echo "==> mysql: ok"
`, db.Name, db.Host, db.Port, db.User, db.Pass)

	out, err := sshclient.RunScript(dst, script)
	if strings.TrimSpace(string(out)) != "" {
		write(strings.TrimSpace(string(out)))
	}
	if err != nil {
		return fmt.Errorf("mysql target prep: %w", err)
	}
	return nil
}

func pipeMongo(ctx context.Context, src *ssh.Client, dst *ssh.Client, db *DBParams, write func(string)) error {
	write("mongo dump → restore (no drop; existing data may remain)")

	sSrc, err := src.NewSession()
	if err != nil {
		return fmt.Errorf("mongo source session: %w", err)
	}
	defer sSrc.Close()
	sDst, err := dst.NewSession()
	if err != nil {
		return fmt.Errorf("mongo target session: %w", err)
	}
	defer sDst.Close()

	stdout, _ := sSrc.StdoutPipe()
	srcErr, _ := sSrc.StderrPipe()
	stdin, _ := sDst.StdinPipe()
	dstErr, _ := sDst.StderrPipe()

	cmdDump := fmt.Sprintf("mongodump --uri=%q --archive 2>&1", db.MongoURI)
	cmdRestore := fmt.Sprintf("mongorestore --uri=%q --archive 2>&1", db.MongoURI)

	if err := sDst.Start(cmdRestore); err != nil {
		return fmt.Errorf("mongo restore start: %w", err)
	}
	if err := sSrc.Start(cmdDump); err != nil {
		return fmt.Errorf("mongo dump start: %w", err)
	}

	copyErrCh := make(chan error, 1)
	go func() {
		_, err := io.Copy(stdin, stdout)
		_ = stdin.Close()
		copyErrCh <- err
	}()

	srcErrB, _ := io.ReadAll(io.LimitReader(srcErr, 64<<10))
	dstErrB, _ := io.ReadAll(io.LimitReader(dstErr, 64<<10))
	_ = sSrc.Wait()
	_ = sDst.Wait()
	if err := <-copyErrCh; err != nil {
		return fmt.Errorf("mongo stream copy failed: %w", err)
	}
	if len(srcErrB) > 0 {
		write("source: " + strings.TrimSpace(string(srcErrB)))
	}
	if len(dstErrB) > 0 {
		write("target: " + strings.TrimSpace(string(dstErrB)))
	}
	write("mongo ok")
	return nil
}
