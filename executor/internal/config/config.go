package config

import (
	"fmt"
	"net"
	"os"
	"strconv"
	"strings"
)

type Config struct {
	Addr            string
	SharedSecret    string
	MaxConcurrent   int
	SSHRetries      int
	CommandMaxLen   int
	DeployTimeoutS  int
	ControlPlaneURL string // for terminal credential lookup
	TLSCertFile     string // optional — server cert PEM
	TLSKeyFile      string // optional — server key PEM
	TLSClientCAFile string // optional — require mTLS from control plane
	// ExecEnabled controls POST /exec (arbitrary remote bash). Deploys always use POST /deploy.
	ExecEnabled bool
	// AllowedSourceNets, if non-empty, restricts which client IPs may call Bearer-authenticated
	// HTTP API routes (/deploy, /exec, /ssh-test, /status, /logs). Does not apply to GET /health
	// or GET /ws/terminal (browser connections). Use Laravel private IP or 127.0.0.1/32.
	AllowedSourceNets []*net.IPNet
}

func parseAllowedSourceCIDRS(raw string) ([]*net.IPNet, error) {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return nil, nil
	}
	var out []*net.IPNet
	for _, part := range strings.Split(raw, ",") {
		part = strings.TrimSpace(part)
		if part == "" {
			continue
		}
		var n *net.IPNet
		var err error
		if strings.Contains(part, "/") {
			_, n, err = net.ParseCIDR(part)
			if err != nil {
				return nil, fmt.Errorf("EXECUTOR_ALLOWED_SOURCE_CIDRS: parse %q: %w", part, err)
			}
		} else {
			ip := net.ParseIP(part)
			if ip == nil {
				return nil, fmt.Errorf("EXECUTOR_ALLOWED_SOURCE_CIDRS: invalid IP %q", part)
			}
			if ip4 := ip.To4(); ip4 != nil {
				n = &net.IPNet{IP: ip4, Mask: net.CIDRMask(32, 32)}
			} else {
				n = &net.IPNet{IP: ip, Mask: net.CIDRMask(128, 128)}
			}
		}
		out = append(out, n)
	}
	if len(out) == 0 {
		return nil, nil
	}
	return out, nil
}

func envBoolDefaultTrue(key string) bool {
	v := strings.TrimSpace(os.Getenv(key))
	if v == "" {
		return true
	}
	switch strings.ToLower(v) {
	case "0", "false", "no", "off", "n":
		return false
	default:
		return true
	}
}

func Load() (Config, error) {
	maxC := 4
	if v := os.Getenv("EXECUTOR_MAX_CONCURRENT"); v != "" {
		if n, err := strconv.Atoi(v); err == nil && n > 0 {
			maxC = n
		}
	}
	retries := 3
	if v := os.Getenv("EXECUTOR_SSH_RETRIES"); v != "" {
		if n, err := strconv.Atoi(v); err == nil && n > 0 {
			retries = n
		}
	}
	cmdMax := 8192
	if v := os.Getenv("EXECUTOR_COMMAND_MAX_LEN"); v != "" {
		if n, err := strconv.Atoi(v); err == nil && n > 0 {
			cmdMax = n
		}
	}
	timeout := 3600
	if v := os.Getenv("EXECUTOR_DEPLOY_TIMEOUT_SEC"); v != "" {
		if n, err := strconv.Atoi(v); err == nil && n > 0 {
			timeout = n
		}
	}
	addr := os.Getenv("EXECUTOR_ADDR")
	if addr == "" {
		addr = "127.0.0.1:9090" // bind loopback only; set EXECUTOR_ADDR=:9090 to expose on all interfaces
	}

	controlPlaneURL := os.Getenv("EXECUTOR_CONTROL_PLANE_URL")
	if controlPlaneURL == "" {
		controlPlaneURL = "http://127.0.0.1:8000"
	}

	allowedNets, err := parseAllowedSourceCIDRS(os.Getenv("EXECUTOR_ALLOWED_SOURCE_CIDRS"))
	if err != nil {
		return Config{}, err
	}

	return Config{
		Addr:              addr,
		SharedSecret:      os.Getenv("EXECUTOR_SHARED_SECRET"),
		MaxConcurrent:     maxC,
		SSHRetries:        retries,
		CommandMaxLen:     cmdMax,
		DeployTimeoutS:    timeout,
		ControlPlaneURL:   controlPlaneURL,
		TLSCertFile:       os.Getenv("EXECUTOR_TLS_CERT"),
		TLSKeyFile:        os.Getenv("EXECUTOR_TLS_KEY"),
		TLSClientCAFile:   os.Getenv("EXECUTOR_TLS_CLIENT_CA"),
		ExecEnabled:       envBoolDefaultTrue("EXECUTOR_EXEC_ENABLED"),
		AllowedSourceNets: allowedNets,
	}, nil
}
