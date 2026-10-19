package cli

import (
	"archive/tar"
	"bytes"
	"compress/gzip"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"testing"
)

func TestUpdateReplacesTheBinary(t *testing.T) {
	payload := []byte("#!/bin/sh\necho updated\n")
	var raw bytes.Buffer
	gz := gzip.NewWriter(&raw)
	tw := tar.NewWriter(gz)
	name := "ship"
	if runtime.GOOS == "windows" {
		name = "ship.exe"
	}
	if err := tw.WriteHeader(&tar.Header{Name: name, Mode: 0o755, Size: int64(len(payload))}); err != nil {
		t.Fatal(err)
	}
	if _, err := tw.Write(payload); err != nil {
		t.Fatal(err)
	}
	if err := tw.Close(); err != nil {
		t.Fatal(err)
	}
	if err := gz.Close(); err != nil {
		t.Fatal(err)
	}
	archive := raw.Bytes()
	sum := sha256.Sum256(archive)
	file := "ship_0.2.0_" + runtime.GOOS + "_" + runtime.GOARCH + ".tar.gz"

	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch r.URL.Path {
		case "/cli/latest.txt":
			_, _ = w.Write([]byte("0.2.0\n"))
		case "/cli/checksums.txt":
			_, _ = w.Write([]byte(hex.EncodeToString(sum[:]) + "  " + file + "\n"))
		case "/cli/" + file:
			_, _ = w.Write(archive)
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	dest := filepath.Join(t.TempDir(), "ship")
	if err := os.WriteFile(dest, []byte("old"), 0o755); err != nil {
		t.Fatal(err)
	}
	previous := currentExecutable
	currentExecutable = func() (string, error) { return dest, nil }
	t.Cleanup(func() { currentExecutable = previous })

	t.Setenv("SHIP_BASE_URL", srv.URL)
	var out, errb bytes.Buffer
	if code := RunContext(context.Background(), []string{"update"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("update exit %d %s", code, errb.String())
	}
	got, err := os.ReadFile(dest)
	if err != nil {
		t.Fatal(err)
	}
	if !bytes.Equal(got, payload) {
		t.Fatalf("binary = %q", got)
	}
	if !strings.Contains(out.String(), "Updated ship 0.1.0 → 0.2.0") {
		t.Fatalf("stdout %q", out.String())
	}
}

func TestUpdateAlreadyCurrent(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/cli/latest.txt" {
			t.Errorf("unexpected %s", r.URL.Path)
		}
		_, _ = w.Write([]byte(Version + "\n"))
	}))
	defer srv.Close()
	t.Setenv("SHIP_BASE_URL", srv.URL)
	var out, errb bytes.Buffer
	if code := RunContext(context.Background(), []string{"update"}, &bytes.Buffer{}, &out, &errb); code != 0 {
		t.Fatalf("exit %d %s", code, errb.String())
	}
	if !strings.Contains(out.String(), "already current") {
		t.Fatalf("stdout %q", out.String())
	}
}
