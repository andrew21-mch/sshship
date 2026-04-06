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

func (l *Buffer) String() string {
	l.mu.Lock()
	defer l.mu.Unlock()
	return l.b.String()
}
