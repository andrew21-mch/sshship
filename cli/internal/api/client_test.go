package api

import (
	"context"
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestNormalizeBase(t *testing.T) {
	cases := map[string]string{
		"":                             "https://sshship.cloud",
		"sshship.cloud":                "https://sshship.cloud",
		"https://sshship.cloud/":       "https://sshship.cloud",
		"https://sshship.cloud/api/v1": "https://sshship.cloud",
		"http://127.0.0.1:8000/api":    "http://127.0.0.1:8000",
	}
	for in, want := range cases {
		if got := NormalizeBase(in); got != want {
			t.Errorf("NormalizeBase(%q) = %q, want %q", in, got, want)
		}
	}
}

func TestClientServersAndDeploy(t *testing.T) {
	var hits []string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		hits = append(hits, r.Method+" "+r.URL.RequestURI())
		if r.Header.Get("Authorization") != "Bearer test-token" {
			t.Errorf("auth header = %q", r.Header.Get("Authorization"))
		}
		switch r.URL.Path {
		case "/api/v1/servers":
			if r.URL.Query().Get("page") == "1" {
				w.Header().Set("Content-Type", "application/json")
				_, _ = w.Write([]byte(`{"data":[{"id":3,"public_id":"01ABC","name":"web","host":"203.0.113.10","port":22,"ssh_user":"deploy"}],"last_page":2}`))
				return
			}
			_, _ = w.Write([]byte(`{"data":[{"id":4,"public_id":"01DEF","name":"db","host":"203.0.113.11","port":22,"ssh_user":"deploy"}],"last_page":2}`))
		case "/api/v1/projects/7/deployments":
			if r.Method == http.MethodPost {
				w.WriteHeader(http.StatusAccepted)
				_, _ = w.Write([]byte(`{"id":41,"status":"queued","project_id":7}`))
				return
			}
			_, _ = w.Write([]byte(`{"data":[{"id":41,"status":"success","log":"ok\n"}],"last_page":1}`))
		case "/api/v1/projects/7/deployments/41":
			_, _ = w.Write([]byte(`{"id":41,"status":"success","log":"cloned\n","error_message":null}`))
		default:
			http.NotFound(w, r)
		}
	}))
	defer srv.Close()

	client := New(srv.URL, "test-token")
	servers, err := client.Servers(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(servers) != 2 || servers[0].Name != "web" || servers[0].Ref() != "01ABC" || servers[1].Name != "db" {
		t.Fatalf("servers = %+v", servers)
	}
	deployment, err := client.Deploy(context.Background(), 7)
	if err != nil {
		t.Fatal(err)
	}
	if deployment.ID != 41 || deployment.Status != "queued" {
		t.Fatalf("deploy = %+v", deployment)
	}
	got, err := client.Deployment(context.Background(), 7, 41)
	if err != nil {
		t.Fatal(err)
	}
	if got.Log != "cloned\n" {
		t.Fatalf("log = %q", got.Log)
	}
}

func TestAPIErrorMessage(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusUnprocessableEntity)
		_, _ = w.Write([]byte(`{"message":"The host field is required.","errors":{"host":["The host field is required."]}}`))
	}))
	defer srv.Close()

	_, err := New(srv.URL, "t").Servers(context.Background())
	if err == nil {
		t.Fatal("expected error")
	}
	if err.Error() != "The host field is required." {
		t.Fatalf("error = %q", err.Error())
	}
}

func TestUnauthorizedHint(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusUnauthorized)
		_, _ = w.Write([]byte(`{"message":"Unauthenticated."}`))
	}))
	defer srv.Close()

	_, err := New(srv.URL, "bad").Me(context.Background())
	if err == nil || err.Error() != "Unauthenticated. Run ship login, or set SSHSHIP_TOKEN." {
		t.Fatalf("error = %v", err)
	}
}
