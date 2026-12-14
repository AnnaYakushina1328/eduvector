#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
exec docker compose -p eduvector-runner -f compose.runner.yml "$@"
