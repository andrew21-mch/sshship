package joblog

import (
	"bytes"
	"sync"
)

type Buffer struct {
	mu sync.Mutex
	b  bytes.Buffer
}

func (l *Buffer) Write(p []byte) (int, error) {
	l.mu.Lock()
	defer l.mu.Unlock()
	return l.b.Write(p)
}

func (l *Buffer) WriteString(s string) {
	l.mu.Lock()
	defer l.mu.Unlock()
	_, _ = l.b.WriteString(s)
}

// Len returns the number of bytes written so far.
func (l *Buffer) Len() int {
	l.mu.Lock()
	defer l.mu.Unlock()
	return l.b.Len()
}

// From returns everything written after byte offset (for incremental live-log reads).
func (l *Buffer) From(offset int) string {
	l.mu.Lock()
	defer l.mu.Unlock()
	data := l.b.Bytes()
	if offset < 0 || offset >= len(data) {
		if offset < 0 {
			return string(data)
		}
		return ""
	}
	return string(data[offset:])
}

func (l *Buffer) String() string {
	l.mu.Lock()
	defer l.mu.Unlock()
	return l.b.String()
}
