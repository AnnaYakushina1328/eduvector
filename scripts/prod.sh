#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ -f .env.production ]] || { echo 'Run scripts/init-production.sh first.' >&2; exit 1; }
files=(-f compose.production.yml)
if grep -qx 'PISTON_REMOTE_ENABLED=true' .env.production; then
  files+=(-f compose.production.runner.yml)
fi
exec docker compose --env-file .env.production -p eduvector-prod "${files[@]}" "$@"
