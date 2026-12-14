#!/usr/bin/env bash
# Run on VPS 1, using Docker's default iptables firewall backend. Do not run on the runner VM.
# Stop the production backend before initial setup/reapplying. Rules intentionally remain if WG stops.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Run as root.' >&2; exit 1; }
iptables -w -S DOCKER-USER >/dev/null || { echo 'Docker DOCKER-USER chain unavailable; abort.' >&2; exit 1; }
# Insert only rules that are not already present. Order matters: specific allows above drops.
ensure() { local chain="$1"; shift; iptables -w -C "$chain" "$@" 2>/dev/null || iptables -w -I "$chain" 1 "$@"; }
ensure INPUT -i ev-judge -j DROP
ensure INPUT -i wg-edu -j DROP
ensure INPUT -i wg-edu -s 10.77.0.2 -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT
ensure DOCKER-USER -i ev-judge -j DROP
ensure DOCKER-USER -i wg-edu -j DROP
ensure DOCKER-USER -i wg-edu -o ev-judge -s 10.77.0.2 -p tcp --sport 8081 -m conntrack --ctstate ESTABLISHED -j ACCEPT
ensure DOCKER-USER -i ev-judge -o wg-edu -d 10.77.0.2 -p tcp --dport 8081 -m conntrack --ctstate NEW,ESTABLISHED -j ACCEPT
# Keep IPv6 out of this link (network IPv6 is disabled as well).
if command -v ip6tables >/dev/null; then
  for iface in wg-edu ev-judge; do
    ip6tables -w -C INPUT -i "$iface" -j DROP 2>/dev/null || ip6tables -w -I INPUT 1 -i "$iface" -j DROP
    ip6tables -w -C FORWARD -i "$iface" -j DROP 2>/dev/null || ip6tables -w -I FORWARD 1 -i "$iface" -j DROP
  done
fi
iptables -w -S DOCKER-USER
