package cli

import (
	"archive/tar"
	"bytes"
	"compress/gzip"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"fmt"
	"io"
	"net/http"
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"time"

	"github.com/stackpilot/ship/internal/api"
)

var currentExecutable = os.Executable

func cmdUpdate(ctx context.Context, hostFlag, tokenFlag string, args []string, stdout, stderr io.Writer) int {
	force := false
	for _, arg := range args {
		if arg == "--force" {
			force = true
			continue
		}
		fmt.Fprintln(stderr, "Usage: ship update [--force]")
		return 2
	}

	base, err := updateBase(hostFlag, tokenFlag)
	if err != nil {
		return fail(stderr, err)
	}
	client := &http.Client{Timeout: 2 * time.Minute}

	latest, err := fetchText(ctx, client, base+"/cli/latest.txt")
	if err != nil {
		return fail(stderr, fmt.Errorf("could not read %s/cli/latest.txt: %w", base, err))
	}
	latest = strings.TrimSpace(latest)
	if latest == "" {
		return fail(stderr, fmt.Errorf("empty version at %s/cli/latest.txt", base))
	}
	if latest == Version && !force {
		fmt.Fprintf(stdout, "ship %s is already current.\n", Version)
		return 0
	}

	archive := fmt.Sprintf("ship_%s_%s_%s.tar.gz", latest, runtime.GOOS, runtime.GOARCH)
	body, err := fetchBytes(ctx, client, base+"/cli/"+archive)
	if err != nil {
		return fail(stderr, fmt.Errorf("could not download %s: %w", archive, err))
	}
	sums, err := fetchText(ctx, client, base+"/cli/checksums.txt")
	if err != nil {
		return fail(stderr, fmt.Errorf("could not read checksums: %w", err))
	}
	if err := verifySHA256(body, sums, archive); err != nil {
		return fail(stderr, err)
	}
	bin, err := binaryFromTar(body)
	if err != nil {
		return fail(stderr, err)
	}
	dest, err := currentExecutable()
	if err != nil {
		return fail(stderr, err)
	}
	if err := installBinary(bin, dest); err != nil {
		return fail(stderr, err)
	}
	fmt.Fprintf(stdout, "Updated ship %s → %s\n", Version, latest)
	fmt.Fprintf(stdout, "%s\n", dest)
	return 0
}

func updateBase(hostFlag, tokenFlag string) (string, error) {
	if base := strings.TrimSpace(os.Getenv("SHIP_BASE_URL")); base != "" {
		return strings.TrimRight(api.NormalizeBase(base), "/"), nil
	}
	host, _, err := credentials(hostFlag, tokenFlag)
	return host, err
}

func fetchText(ctx context.Context, client *http.Client, rawURL string) (string, error) {
	b, err := fetchBytes(ctx, client, rawURL)
	if err != nil {
		return "", err
	}
	return string(b), nil
}

func fetchBytes(ctx context.Context, client *http.Client, rawURL string) ([]byte, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, rawURL, nil)
	if err != nil {
		return nil, err
	}
	req.Header.Set("User-Agent", "ship")
	resp, err := client.Do(req)
	if err != nil {
		return nil, err
	}
	defer resp.Body.Close()
	body, err := io.ReadAll(io.LimitReader(resp.Body, 64<<20))
	if err != nil {
		return nil, err
	}
	if resp.StatusCode < 200 || resp.StatusCode >= 300 {
		return nil, fmt.Errorf("%s returned %d", rawURL, resp.StatusCode)
	}
	return body, nil
}

func verifySHA256(body []byte, sums, archive string) error {
	sum := sha256.Sum256(body)
	got := hex.EncodeToString(sum[:])
	for _, line := range strings.Split(sums, "\n") {
		fields := strings.Fields(line)
		if len(fields) >= 2 && fields[1] == archive {
			if !strings.EqualFold(fields[0], got) {
				return fmt.Errorf("checksum mismatch for %s", archive)
			}
			return nil
		}
	}
	return fmt.Errorf("checksums.txt has no entry for %s", archive)
}

func binaryFromTar(body []byte) ([]byte, error) {
	gz, err := gzip.NewReader(bytes.NewReader(body))
	if err != nil {
		return nil, fmt.Errorf("read archive: %w", err)
	}
	defer gz.Close()
	tr := tar.NewReader(gz)
	want := "ship"
	if runtime.GOOS == "windows" {
		want = "ship.exe"
	}
	for {
		header, err := tr.Next()
		if err == io.EOF {
			break
		}
		if err != nil {
			return nil, err
		}
		name := filepath.Base(header.Name)
		if name != want || header.Typeflag != tar.TypeReg {
			continue
		}
		bin, err := io.ReadAll(io.LimitReader(tr, 64<<20))
		if err != nil {
			return nil, err
		}
		return bin, nil
	}
	return nil, fmt.Errorf("archive did not contain %s", want)
}

func installBinary(contents []byte, dest string) error {
	mode := os.FileMode(0o755)
	if info, err := os.Stat(dest); err == nil {
		mode = info.Mode().Perm()
		if mode&0o111 == 0 {
			mode |= 0o755
		}
	}
	tmp := dest + ".new"
	if err := os.WriteFile(tmp, contents, mode); err != nil {
		return err
	}
	if err := os.Chmod(tmp, mode); err != nil {
		_ = os.Remove(tmp)
		return err
	}
	if err := os.Rename(tmp, dest); err != nil {
		_ = os.Remove(tmp)
		return err
	}
	return nil
}
