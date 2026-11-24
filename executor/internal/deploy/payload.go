package deploy

import (
	"encoding/json"
	"fmt"
	"net"
	"regexp"
	"strings"
)

// EnvVarsMap accepts either:
// - {"KEY":"VALUE"} (preferred)
// - [{"key":"KEY","value":"VALUE"}, ...] (legacy UI shape)
// - ["KEY=VALUE", ...] (legacy CLI shape)
type EnvVarsMap map[string]string

func (e *EnvVarsMap) UnmarshalJSON(b []byte) error {
	b = []byte(strings.TrimSpace(string(b)))
	if len(b) == 0 || string(b) == "null" {
		*e = EnvVarsMap{}
		return nil
	}

	// Preferred: object map
	var obj map[string]string
	if err := json.Unmarshal(b, &obj); err == nil {
		*e = EnvVarsMap(obj)
		return nil
	}

	// Legacy: array of objects {key,value}
	var kvs []struct {
		Key   string `json:"key"`
		Value string `json:"value"`
	}
	if err := json.Unmarshal(b, &kvs); err == nil {
		out := EnvVarsMap{}
		for _, kv := range kvs {
			if kv.Key == "" {
				continue
			}
			out[kv.Key] = kv.Value
		}
		*e = out
		return nil
	}

	// Legacy: array of "KEY=VALUE"
	var lines []string
	if err := json.Unmarshal(b, &lines); err == nil {
		out := EnvVarsMap{}
		for _, line := range lines {
			line = strings.TrimSpace(line)
			if line == "" {
				continue
			}
			k, v, ok := strings.Cut(line, "=")
			k = strings.TrimSpace(k)
			if !ok || k == "" {
				continue
			}
			out[k] = v
		}
		*e = out
		return nil
	}

	return fmt.Errorf("env_vars must be object or list")
}

type Payload struct {
	DeploymentID   string     `json:"deployment_id"`
	Host           string     `json:"host"`
	Port           int        `json:"port"`
	SSHUser        string     `json:"ssh_user"`
	SSHPrivateKey  string     `json:"ssh_private_key"`
	SSHKnownHosts  string     `json:"ssh_known_hosts"`
	Type           string     `json:"type"`
	DeployPath     string     `json:"deploy_path"`
	ProjectName    string     `json:"project_name"`
	EnvVars        EnvVarsMap `json:"env_vars"`
	Commands       []string   `json:"commands"`
	Repo           string     `json:"repo"`
	Branch         string     `json:"branch"`
	GitDeployKey   string     `json:"git_deploy_key"`
	GitHTTPToken   string     `json:"git_http_token"`
	FileURL        string     `json:"file_url"`
	Wait           bool       `json:"wait"`
	NginxEnabled   bool       `json:"nginx_enabled"`
	NginxDomain    string     `json:"nginx_domain"`
	NginxConfig    string     `json:"nginx_config"`
	SslEnabled     bool       `json:"ssl_enabled"`
	SslEmail       string     `json:"ssl_email"`
	RollbackSha    string     `json:"rollback_sha"`
	RestartCommand string     `json:"restart_command"`
	ZeroDowntime   bool       `json:"zero_downtime"`
	KeepReleases   int        `json:"keep_releases"`
	// When false, deployment fails if WorkDir does not exist (dashboard can confirm mkdir first).
	// Omitted or true keeps previous behaviour (mkdir allowed).
	CreateDeployPathIfMissing *bool `json:"create_deploy_path_if_missing,omitempty"`
	// Load-balancer SSL only: directory for HTTP-01 challenges (not app deploy_path).
	NginxAcmeWebroot string `json:"nginx_acme_webroot,omitempty"`
}

var nonAlnum = regexp.MustCompile(`[^a-z0-9]+`)

// slugify converts a project name into a safe directory name.
func slugify(s string) string {
	s = strings.ToLower(strings.TrimSpace(s))
	s = nonAlnum.ReplaceAllString(s, "-")
	return strings.Trim(s, "-")
}

// WorkDir returns the actual directory the project lives in.
func (p *Payload) WorkDir() string {
	if p.ProjectName == "" {
		return p.DeployPath
	}
	slug := slugify(p.ProjectName)
	if slug == "" {
		return p.DeployPath
	}
	if strings.HasSuffix(strings.TrimRight(p.DeployPath, "/"), "/"+slug) {
		return p.DeployPath
	}
	return strings.TrimRight(p.DeployPath, "/") + "/" + slug
}

func (p *Payload) Validate(commandMaxLen int) error {
	if p.Host == "" || p.SSHUser == "" || p.SSHPrivateKey == "" {
		return fmt.Errorf("missing ssh fields")
	}
	if p.Port <= 0 || p.Port > 65535 {
		p.Port = 22
	}
	if err := validateDeployPath(p.DeployPath); err != nil {
		return err
	}
	if p.Type != "git" && p.Type != "upload" && p.Type != "docker" {
		return fmt.Errorf("invalid type")
	}
	if p.Type == "git" || p.Type == "docker" {
		if p.Repo == "" || p.Branch == "" {
			return fmt.Errorf("git/docker requires repo and branch")
		}
	}
	if p.Type == "upload" && p.FileURL == "" {
		return fmt.Errorf("upload requires file_url")
	}
	if p.NginxDomain != "" {
		if _, err := DomainNames(p.NginxDomain); err != nil {
			return err
		}
	}
	if p.SslEmail != "" && !emailRe.MatchString(p.SslEmail) {
		return fmt.Errorf("ssl_email is not a valid email address")
	}
	for i, c := range p.Commands {
		if strings.ContainsRune(c, '\x00') {
			return fmt.Errorf("command %d contains invalid character", i)
		}
		if len(c) > commandMaxLen {
			return fmt.Errorf("command %d exceeds max length", i)
		}
	}
	return nil
}

func validateDeployPath(p string) error {
	if !strings.HasPrefix(p, "/") {
		return fmt.Errorf("deploy_path must be absolute")
	}
	if strings.Contains(p, "..") {
		return fmt.Errorf("deploy_path must not contain ..")
	}
	return nil
}

func DecodeRequest(body []byte) (*Payload, error) {
	var p Payload
	if err := json.Unmarshal(body, &p); err != nil {
		return nil, err
	}
	return &p, nil
}

var (
	hostnameRe = regexp.MustCompile(`^(\*\.)?([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$`)
	emailRe    = regexp.MustCompile(`^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}$`)
)

// DomainNames splits nginx_domain ("example.com www.example.com") into validated hostnames.
// Domains are interpolated into nginx config and shell scripts, so anything that is not a plain
// hostname (shell metacharacters, quotes, newlines…) is rejected here as a second line of defence.
func DomainNames(s string) ([]string, error) {
	fields := strings.Fields(strings.ToLower(s))
	if len(fields) == 0 || len(fields) > 10 {
		return nil, fmt.Errorf("nginx_domain must contain 1-10 hostnames")
	}
	for _, f := range fields {
		if ip := net.ParseIP(f); ip != nil && ip.To4() != nil {
			continue // bare IPv4 is valid for nginx server_name (no certificate possible)
		}
		if len(f) > 253 || !hostnameRe.MatchString(f) {
			return nil, fmt.Errorf("nginx_domain contains an invalid hostname: %q", f)
		}
	}
	return fields, nil
}

// ShellQuote single-quotes s for bash.
func ShellQuote(s string) string {
	return "'" + strings.ReplaceAll(s, "'", `'"'"'`) + "'"
}
