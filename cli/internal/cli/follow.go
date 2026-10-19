package cli

import (
	"context"
	"errors"
	"fmt"
	"io"
	"strings"
	"time"

	"github.com/stackpilot/ship/internal/api"
)

var errDeployFailed = errors.New("deployment failed")

func follow(ctx context.Context, client *api.Client, projectID, deploymentID int, stdout io.Writer) error {
	printed := 0
	for {
		if err := ctx.Err(); err != nil {
			return err
		}
		deployment, err := client.Deployment(ctx, projectID, deploymentID)
		if err != nil {
			if ctx.Err() != nil {
				return ctx.Err()
			}
			return err
		}
		if len(deployment.Log) < printed {
			printed = 0
		}
		if len(deployment.Log) > printed {
			if _, err := io.WriteString(stdout, deployment.Log[printed:]); err != nil {
				return err
			}
			printed = len(deployment.Log)
		}
		switch deployment.Status {
		case "success":
			finishLogLine(stdout, deployment.Log)
			return nil
		case "failed":
			finishLogLine(stdout, deployment.Log)
			msg := strings.TrimSpace(deployment.ErrorMessage)
			if msg != "" && !strings.Contains(deployment.Log, msg) {
				return fmt.Errorf("%w: %s", errDeployFailed, msg)
			}
			return errDeployFailed
		}
		timer := time.NewTimer(PollInterval)
		select {
		case <-ctx.Done():
			timer.Stop()
			return ctx.Err()
		case <-timer.C:
		}
	}
}

func finishLogLine(stdout io.Writer, log string) {
	if log != "" && !strings.HasSuffix(log, "\n") {
		_, _ = io.WriteString(stdout, "\n")
	}
}

func writeLog(stdout io.Writer, log string) {
	if log == "" {
		return
	}
	_, _ = io.WriteString(stdout, log)
	if !strings.HasSuffix(log, "\n") {
		_, _ = io.WriteString(stdout, "\n")
	}
}
