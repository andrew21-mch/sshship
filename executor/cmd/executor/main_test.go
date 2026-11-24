package main

import (
	"net/http/httptest"
	"testing"
	"time"
)

func TestJobStoreEvictsByCount(t *testing.T) {
	s := newJobStore(3, time.Hour)
	for _, id := range []string{"a", "b", "c", "d"} {
		s.set(id, jobRecord{Status: "success"})
	}
	if _, ok := s.get("a"); ok {
		t.Fatal("oldest job should have been evicted")
	}
	if _, ok := s.get("d"); !ok {
		t.Fatal("newest job missing")
	}
}

func TestJobStoreEvictsByAge(t *testing.T) {
	s := newJobStore(100, 10*time.Millisecond)
	s.set("old", jobRecord{Status: "success"})
	time.Sleep(20 * time.Millisecond)
	if _, ok := s.get("old"); ok {
		t.Fatal("expired job should have been evicted")
	}
}

func TestCheckAuth(t *testing.T) {
	r := httptest.NewRequest("POST", "/deploy", nil)
	r.Header.Set("Authorization", "Bearer s3cret")
	if !checkAuth(r, "s3cret") {
		t.Fatal("valid bearer rejected")
	}
	r.Header.Set("Authorization", "Bearer wrong")
	if checkAuth(r, "s3cret") {
		t.Fatal("invalid bearer accepted")
	}
	r2 := httptest.NewRequest("POST", "/deploy", nil)
	r2.Header.Set("X-Executor-Secret", "s3cret")
	if !checkAuth(r2, "s3cret") {
		t.Fatal("valid X-Executor-Secret rejected")
	}
	if checkAuth(httptest.NewRequest("POST", "/deploy", nil), "") {
		t.Fatal("empty secret must never authenticate")
	}
}
