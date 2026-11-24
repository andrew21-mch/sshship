package sshclient

import (
	"crypto/ed25519"
	"crypto/rand"
	"net"
	"strings"
	"testing"

	"golang.org/x/crypto/ssh"
)

func TestUnpinnedHostKeyIsRecorded(t *testing.T) {
	pub, _, _ := ed25519.GenerateKey(rand.Reader)
	key, err := ssh.NewPublicKey(pub)
	if err != nil {
		t.Fatal(err)
	}
	cb, err := hostKeyCallback("")
	if err != nil {
		t.Fatal(err)
	}
	if err := cb("203.0.113.9:2222", &net.TCPAddr{}, key); err != nil {
		t.Fatalf("unpinned host should be accepted: %v", err)
	}
	line := ObservedHostKey("203.0.113.9", 2222)
	if !strings.HasPrefix(line, "[203.0.113.9]:2222 ssh-ed25519 ") {
		t.Fatalf("unexpected known_hosts line %q", line)
	}

	// Once pinned, a different key must be rejected.
	pinned, err := hostKeyCallback(line)
	if err != nil {
		t.Fatal(err)
	}
	otherPub, _, _ := ed25519.GenerateKey(rand.Reader)
	other, _ := ssh.NewPublicKey(otherPub)
	if err := pinned("203.0.113.9:2222", &net.TCPAddr{}, other); err == nil {
		t.Fatal("mismatched host key accepted")
	}
	if err := pinned("203.0.113.9:2222", &net.TCPAddr{}, key); err != nil {
		t.Fatalf("pinned key rejected: %v", err)
	}
}
