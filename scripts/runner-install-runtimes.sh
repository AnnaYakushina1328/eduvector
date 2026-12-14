#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
base=(docker compose -p eduvector-runner -f compose.runner.yml)
maintenance=("${base[@]}" -f compose.runner.install.yml)
# No client requests while outbound access is enabled. Never publish port 2000.
"${base[@]}" stop gateway
trap '"${maintenance[@]}" stop piston >/dev/null 2>&1 || true' EXIT
"${maintenance[@]}" up -d --no-deps --force-recreate piston
"${maintenance[@]}" exec -T piston node - < docker/runner/install-runtimes.cjs
"${maintenance[@]}" stop piston
"${base[@]}" up -d --no-deps --force-recreate piston
trap - EXIT
echo 'Runtimes installed; piston recreated on its internal network. Gateway is still stopped.'
echo 'Close temporary outbound firewall rules, then start gateway and run smoke tests.'
