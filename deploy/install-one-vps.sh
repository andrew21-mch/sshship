#!/usr/bin/env bash
set -euo pipefail

# Wrapper → real installer (two-directory layout).
#
# REPO_DIR = where you git pull (this checkout)
# APP_DIR  = live runtime dir (default /var/www/sshship)
#
# First install:
#   sudo bash deploy/install-one-vps.sh \
#     --domain sshship.cloud \
#     --db-password '...' \
#     --repo-dir "$PWD" \
#     --app-dir /var/www/sshship
#
# Full redeploy (same as before — no domain prompt if /etc/sshship/deploy.conf exists):
#   cd /path/to/git-checkout
#   git pull
#   sudo bash deploy/install-one-vps.sh --repo-dir "$PWD" --app-dir /var/www/sshship
#
# Routine updates (lighter, same two-dir rsync):
#   sudo bash deploy/update-production.sh --repo-dir "$PWD" --app-dir /var/www/sshship

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
exec bash "$ROOT/deploy/scripts/install-one-vps.sh" "$@"
