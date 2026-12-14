#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
grep -qx 'PISTON_REMOTE_ENABLED=true' .env.production || { echo 'Remote mode is disabled; not starting remote production stack.' >&2; exit 1; }
# Only invoked after WireGuard and the host firewall have been applied.
bash scripts/prod.sh up -d backend
bash scripts/prod.sh up -d --force-recreate web
