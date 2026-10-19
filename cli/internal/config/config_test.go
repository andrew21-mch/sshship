package config

import (
	"os"
	"path/filepath"
	"testing"
)

func TestSaveLoadRoundTrip(t *testing.T) {
	path := filepath.Join(t.TempDir(), "sshship", "config.json")
	t.Setenv("SSHSHIP_CONFIG", path)

	if err := Save(Config{Host: "http://127.0.0.1:8000", Token: "secret-token"}); err != nil {
		t.Fatal(err)
	}
	info, err := os.Stat(path)
	if err != nil {
		t.Fatal(err)
	}
	if info.Mode().Perm()&0o077 != 0 {
		t.Fatalf("config mode = %o, want owner-only", info.Mode().Perm())
	}
	cfg, err := Load()
	if err != nil {
		t.Fatal(err)
	}
	if cfg.Host != "http://127.0.0.1:8000" || cfg.Token != "secret-token" {
		t.Fatalf("cfg = %+v", cfg)
	}
}

func TestLoadMissing(t *testing.T) {
	t.Setenv("SSHSHIP_CONFIG", filepath.Join(t.TempDir(), "missing.json"))
	cfg, err := Load()
	if err != nil {
		t.Fatal(err)
	}
	if cfg.Host != "" || cfg.Token != "" {
		t.Fatalf("cfg = %+v", cfg)
	}
}
