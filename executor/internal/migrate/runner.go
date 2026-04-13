package migrate

import (
	"bytes"
	"context"
	"fmt"
	"io"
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
	write("mysql dump → restore (target must already have db/user)")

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
	cmdDump := fmt.Sprintf(
		`set -euo pipefail; export MYSQL_PWD=%q; mysqldump -h %q -P %d -u %q --single-transaction --routines --triggers --events %q`,
		db.Pass, db.Host, db.Port, db.User, db.Name,
	)
	cmdRestore := fmt.Sprintf(
		`set -euo pipefail; export MYSQL_PWD=%q; mysql -h %q -P %d -u %q %q`,
		db.Pass, db.Host, db.Port, db.User, db.Name,
	)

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

