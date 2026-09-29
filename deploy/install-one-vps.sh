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
# Optional Observatory SPA (metrics UI):
#   ... --with-observatory
#
# Full redeploy (same as before — no domain prompt if /etc/sshship/deploy.conf exists):
#   cd /path/to/git-checkout
#   git pull   # installer does not pull; update checkout first
#   sudo bash deploy/install-one-vps.sh --repo-dir "$PWD" --app-dir /var/www/sshship
#
# Routine updates (lighter, same two-dir rsync — preferred day-to-day):
#   sudo bash deploy/update-production.sh --repo-dir "$PWD" --app-dir /var/www/sshship
#   # script pulls REPO_DIR once (use --no-pull if already pulled); APP_DIR via rsync only
#   sudo bash deploy/update-production.sh --with-observatory
#   # later updates keep Observatory if SSHSHIP_WITH_OBSERVATORY=true in deploy.conf
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
exec bash "$ROOT/deploy/scripts/install-one-vps.sh" "$@"
