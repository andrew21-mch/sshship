package migrate

import (
	"encoding/json"
	"errors"
	"fmt"
)

type SSHParams struct {
	Host          string `json:"host"`
	Port          int    `json:"port"`
	SSHUser       string `json:"ssh_user"`
	SSHPrivateKey string `json:"ssh_private_key"`
	SSHKnownHosts string `json:"ssh_known_hosts"`
}

type DBParams struct {
	Engine   string `json:"engine"` // postgres|mysql|mongo
	Name     string `json:"name"`
	Host     string `json:"host"`
	Port     int    `json:"port"`
	User     string `json:"user"`
	Pass     string `json:"pass"`
	MongoURI string `json:"mongo_uri"`
}

type Request struct {
	MigrationID string     `json:"migration_id"`
	Source      SSHParams  `json:"source"`
	Target      SSHParams  `json:"target"`
	FilesPaths  []string   `json:"files_paths"`
	DB          *DBParams  `json:"db"`
}

func DecodeRequest(body []byte) (*Request, error) {
	var r Request
	if err := json.Unmarshal(body, &r); err != nil {
		return nil, err
	}
	return &r, nil
}

func (r *Request) Validate() error {
	if r.MigrationID == "" {
		return errors.New("missing migration_id")
	}
	if r.Source.Host == "" || r.Source.SSHUser == "" || r.Source.SSHPrivateKey == "" {
		return errors.New("missing source ssh fields")
	}
	if r.Target.Host == "" || r.Target.SSHUser == "" || r.Target.SSHPrivateKey == "" {
		return errors.New("missing target ssh fields")
	}
	if r.Source.Port <= 0 {
		r.Source.Port = 22
	}
	if r.Target.Port <= 0 {
		r.Target.Port = 22
	}

	if r.DB != nil {
		switch r.DB.Engine {
		case "postgres", "mysql":
			if r.DB.Name == "" || r.DB.Host == "" || r.DB.User == "" {
				return fmt.Errorf("db %s requires name, host, user", r.DB.Engine)
			}
			if r.DB.Port <= 0 {
				if r.DB.Engine == "postgres" {
					r.DB.Port = 5432
				} else {
					r.DB.Port = 3306
				}
			}
		case "mongo":
			if r.DB.MongoURI == "" {
				return errors.New("mongo requires mongo_uri")
			}
		default:
			return fmt.Errorf("unsupported db engine: %s", r.DB.Engine)
		}
	}

	return nil
}

