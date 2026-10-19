package api

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"sort"
	"strings"
	"time"
)

const maxBody = 32 << 20

// Client calls the sshship /api/v1 endpoints.
type Client struct {
	base  string
	token string
	http  *http.Client
}

func New(host, token string) *Client {
	return &Client{
		base:  NormalizeBase(host),
		token: strings.TrimSpace(token),
		http:  &http.Client{Timeout: 60 * time.Second},
	}
}

// NormalizeBase accepts a site origin or an /api/v1 URL and returns the origin.
func NormalizeBase(host string) string {
	host = strings.TrimSpace(host)
	host = strings.TrimRight(host, "/")
	if host == "" {
		host = "https://sshship.cloud"
	}
	if !strings.Contains(host, "://") {
		host = "https://" + host
	}
	host = strings.TrimSuffix(host, "/api/v1")
	host = strings.TrimSuffix(host, "/api")
	return strings.TrimRight(host, "/")
}

type APIError struct {
	Status  int
	Message string
}

func (e *APIError) Error() string { return e.Message }

type Account struct {
	User struct {
		ID    int    `json:"id"`
		Name  string `json:"name"`
		Email string `json:"email"`
	} `json:"user"`
	Plan string `json:"plan"`
	Auth struct {
		TokenName string   `json:"token_name"`
		Abilities []string `json:"abilities"`
	} `json:"auth"`
}

type Server struct {
	ID            int    `json:"id"`
	PublicID      string `json:"public_id"`
	Name          string `json:"name"`
	Host          string `json:"host"`
	Port          int    `json:"port"`
	SSHUser       string `json:"ssh_user"`
	ProviderLabel string `json:"provider_label"`
}

func (s Server) Ref() string {
	if s.PublicID != "" {
		return s.PublicID
	}
	return fmt.Sprintf("%d", s.ID)
}

type NewServer struct {
	Name          string `json:"name"`
	Host          string `json:"host"`
	Port          int    `json:"port"`
	SSHUser       string `json:"ssh_user"`
	SSHPrivateKey string `json:"ssh_private_key"`
}

type SSHTest struct {
	OK      bool   `json:"ok"`
	Message string `json:"message"`
}

type Project struct {
	ID             int      `json:"id"`
	ServerID       int      `json:"server_id"`
	Name           string   `json:"name"`
	DeploymentType string   `json:"deployment_type"`
	RepoURL        string   `json:"repo_url"`
	Branch         string   `json:"branch"`
	DeployPath     string   `json:"deploy_path"`
	BuildCommands  []string `json:"build_commands"`
	Server         *struct {
		ID   int    `json:"id"`
		Name string `json:"name"`
		Host string `json:"host"`
	} `json:"server"`
}

type NewProject struct {
	ServerID       int      `json:"server_id"`
	Name           string   `json:"name"`
	DeploymentType string   `json:"deployment_type"`
	RepoURL        string   `json:"repo_url"`
	Branch         string   `json:"branch"`
	DeployPath     string   `json:"deploy_path"`
	BuildCommands  []string `json:"build_commands,omitempty"`
}

type ProjectCreated struct {
	Project
	Meta struct {
		WebhookURL    string `json:"webhook_url"`
		WebhookSecret string `json:"webhook_secret"`
	} `json:"meta"`
}

type Deployment struct {
	ID           int    `json:"id"`
	Status       string `json:"status"`
	ProjectID    int    `json:"project_id"`
	Log          string `json:"log"`
	ErrorMessage string `json:"error_message"`
}

func (c *Client) Me(ctx context.Context) (Account, error) {
	var out Account
	err := c.do(ctx, http.MethodGet, "/api/v1/me", nil, &out)
	return out, err
}

func (c *Client) Servers(ctx context.Context) ([]Server, error) {
	return getAll[Server](ctx, c, "/api/v1/servers")
}

func (c *Client) CreateServer(ctx context.Context, in NewServer) (Server, error) {
	var out Server
	err := c.do(ctx, http.MethodPost, "/api/v1/servers", in, &out)
	return out, err
}

func (c *Client) TestSSH(ctx context.Context, ref string) (SSHTest, error) {
	var out SSHTest
	err := c.do(ctx, http.MethodPost, "/api/v1/servers/"+url.PathEscape(ref)+"/test-ssh", map[string]any{}, &out)
	return out, err
}

func (c *Client) Projects(ctx context.Context) ([]Project, error) {
	return getAll[Project](ctx, c, "/api/v1/projects")
}

func (c *Client) CreateProject(ctx context.Context, in NewProject) (ProjectCreated, error) {
	var out ProjectCreated
	err := c.do(ctx, http.MethodPost, "/api/v1/projects", in, &out)
	return out, err
}

func (c *Client) Deploy(ctx context.Context, projectID int) (Deployment, error) {
	var out Deployment
	err := c.do(ctx, http.MethodPost, fmt.Sprintf("/api/v1/projects/%d/deployments", projectID), map[string]any{}, &out)
	return out, err
}

func (c *Client) Deployment(ctx context.Context, projectID, id int) (Deployment, error) {
	var out Deployment
	err := c.do(ctx, http.MethodGet, fmt.Sprintf("/api/v1/projects/%d/deployments/%d", projectID, id), nil, &out)
	return out, err
}

func (c *Client) Deployments(ctx context.Context, projectID int) ([]Deployment, error) {
	return getAll[Deployment](ctx, c, fmt.Sprintf("/api/v1/projects/%d/deployments", projectID))
}

type Overview struct {
	MetricsEnabled bool             `json:"metrics_enabled"`
	Plan           string           `json:"plan"`
	Servers        []OverviewServer `json:"servers"`
}

type OverviewServer struct {
	Name   string `json:"name"`
	Host   string `json:"host"`
	Latest *struct {
		CPU  float64 `json:"cpu"`
		RAM  float64 `json:"ram_pct"`
		Disk float64 `json:"disk_pct"`
	} `json:"latest"`
}

type Alert struct {
	ID        int    `json:"id"`
	Type      string `json:"type"`
	Title     string `json:"title"`
	Body      string `json:"body"`
	ReadAt    string `json:"read_at"`
	CreatedAt string `json:"created_at"`
}

func (c *Client) Overview(ctx context.Context) (Overview, error) {
	var out Overview
	err := c.do(ctx, http.MethodGet, "/api/v1/monitoring/overview", nil, &out)
	return out, err
}

func (c *Client) Alerts(ctx context.Context) ([]Alert, error) {
	var out struct {
		Alerts []Alert `json:"alerts"`
	}
	err := c.do(ctx, http.MethodGet, "/api/v1/monitoring/alerts/recent", nil, &out)
	return out.Alerts, err
}

func (c *Client) ObservatoryOpen(ctx context.Context, next string) (string, error) {
	body := map[string]any{}
	if strings.TrimSpace(next) != "" {
		body["next"] = next
	}
	var out struct {
		URL string `json:"url"`
	}
	err := c.do(ctx, http.MethodPost, "/api/v1/observatory/open", body, &out)
	if err != nil {
		return "", err
	}
	if strings.TrimSpace(out.URL) == "" {
		return "", fmt.Errorf("observatory link was empty")
	}
	return out.URL, nil
}

func (c *Client) AckAlerts(ctx context.Context) (int, error) {
	var out struct {
		Acknowledged int `json:"acknowledged"`
	}
	err := c.do(ctx, http.MethodPost, "/api/v1/monitoring/alerts/ack-all", map[string]any{}, &out)
	return out.Acknowledged, err
}

func getAll[T any](ctx context.Context, c *Client, path string) ([]T, error) {
	var all []T
	for page := 1; page <= 20; page++ {
		sep := "?"
		if strings.Contains(path, "?") {
			sep = "&"
		}
		var envelope struct {
			Data     []T `json:"data"`
			LastPage int `json:"last_page"`
		}
		if err := c.do(ctx, http.MethodGet, fmt.Sprintf("%s%spage=%d", path, sep, page), nil, &envelope); err != nil {
			return nil, err
		}
		all = append(all, envelope.Data...)
		if envelope.LastPage <= page {
			break
		}
	}
	return all, nil
}

func (c *Client) do(ctx context.Context, method, path string, body any, out any) error {
	var r io.Reader
	if body != nil {
		b, err := json.Marshal(body)
		if err != nil {
			return err
		}
		r = bytes.NewReader(b)
	}
	req, err := http.NewRequestWithContext(ctx, method, c.base+path, r)
	if err != nil {
		return err
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("User-Agent", "ship")
	if c.token != "" {
		req.Header.Set("Authorization", "Bearer "+c.token)
	}
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	resp, err := c.http.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	slurp, err := io.ReadAll(io.LimitReader(resp.Body, maxBody+1))
	if err != nil {
		return err
	}
	if len(slurp) > maxBody {
		return fmt.Errorf("response from %s is larger than %d bytes", path, maxBody)
	}
	if resp.StatusCode < 200 || resp.StatusCode >= 300 {
		return &APIError{Status: resp.StatusCode, Message: apiMessage(slurp, resp.StatusCode)}
	}
	if out == nil || len(bytes.TrimSpace(slurp)) == 0 {
		return nil
	}
	if err := json.Unmarshal(slurp, out); err != nil {
		return fmt.Errorf("read %s: %w", path, err)
	}
	return nil
}

func apiMessage(body []byte, status int) string {
	var payload struct {
		Message string              `json:"message"`
		Error   string              `json:"error"`
		Errors  map[string][]string `json:"errors"`
	}
	msg := ""
	if json.Unmarshal(body, &payload) == nil {
		msg = strings.TrimSpace(payload.Message)
		if msg == "" {
			msg = strings.TrimSpace(payload.Error)
		}
		fields := make([]string, 0, len(payload.Errors))
		for field := range payload.Errors {
			fields = append(fields, field)
		}
		sort.Strings(fields)
		var parts []string
		for _, field := range fields {
			for _, m := range payload.Errors[field] {
				parts = append(parts, field+": "+m)
			}
		}
		if len(parts) > 0 {
			var fresh []string
			for _, part := range parts {
				text := part
				if i := strings.Index(part, ": "); i >= 0 {
					text = part[i+2:]
				}
				if msg == "" || !strings.Contains(msg, text) {
					fresh = append(fresh, part)
				}
			}
			extra := strings.Join(fresh, "; ")
			if msg == "" {
				msg = extra
			} else if extra != "" {
				msg = msg + ": " + extra
			}
		}
	}
	if msg == "" {
		msg = strings.TrimSpace(string(body))
	}
	if msg == "" {
		msg = fmt.Sprintf("request failed (%d)", status)
	}
	if len(msg) > 500 {
		msg = msg[:500]
	}
	if status == http.StatusUnauthorized {
		msg = strings.TrimRight(msg, ".") + ". Run ship login, or set SSHSHIP_TOKEN."
	}
	return msg
}
