#!/bin/sh
set -eu
cd "$(dirname "$0")"

url=$(SHIP_OS=Linux SHIP_ARCH=x86_64 SHIP_VERSION=0.1.0 SHIP_DRY_RUN=1 sh install.sh)
printf '%s\n' "$url" | grep -q 'https://github.com/andrew21-mch/sshship.dev/releases/download/ship-v0.1.0/ship_0.1.0_linux_amd64.tar.gz'

url=$(SHIP_OS=Darwin SHIP_ARCH=arm64 SHIP_VERSION=0.2.0 SHIP_DRY_RUN=1 sh install.sh)
printf '%s\n' "$url" | grep -q 'ship_0.2.0_darwin_arm64.tar.gz'

if SHIP_OS=windows SHIP_ARCH=amd64 SHIP_VERSION=0.1.0 SHIP_DRY_RUN=1 sh install.sh >/dev/null 2>&1; then
  echo "windows should be rejected by install.sh" >&2
  exit 1
fi

echo "install.sh ok"
