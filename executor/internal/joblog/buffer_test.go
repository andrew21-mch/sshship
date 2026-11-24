package joblog

import "testing"

func TestFromOffset(t *testing.T) {
	var b Buffer
	b.WriteString("hello ")
	if b.Len() != 6 {
		t.Fatalf("len=%d", b.Len())
	}
	b.WriteString("world")
	if got := b.From(6); got != "world" {
		t.Fatalf("From(6)=%q", got)
	}
	if got := b.From(99); got != "" {
		t.Fatalf("From past end=%q", got)
	}
	if got := b.From(0); got != "hello world" {
		t.Fatalf("From(0)=%q", got)
	}
}
