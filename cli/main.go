package main

import (
	"os"

	"github.com/sshship/ship/internal/cli"
)

func main() {
	os.Exit(cli.Run(os.Args[1:]))
}
