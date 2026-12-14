#!/usr/bin/env bash
# Run on VPS 2, using Docker's default iptables backend, before starting gateway.
# Retain a separate provider firewall; these rules cannot constrain a compromised host root.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo 'Run as root.' >&2; exit 1; }
iptables -w -S DOCKER-USER >/dev/null || { echo 'Docker DOCKER-USER chain unavailable; abort.' >&2; exit 1; }
ensure() { local chain="$1"; shift; iptables -w -C "$chain" "$@" 2>/dev/null || iptables -w -I "$chain" 1 "$@"; }
for iface in wg-edu ev-run-gw ev-run-private; do ensure INPUT -i "$iface" -j DROP; done
ensure DOCKER-USER -i ev-run-private '!' -o ev-run-private -j DROP
ensure DOCKER-USER -i ev-run-gw -j DROP
ensure DOCKER-USER -o ev-run-gw -j DROP
ensure DOCKER-USER -i ev-run-gw -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT
ensure DOCKER-USER -o ev-run-gw -m conntrack --ctstate ESTABLISHED,RELATED -j ACCEPT
ensure DOCKER-USER -i wg-edu -o ev-run-gw -s 10.77.0.1 -p tcp --dport 8081 -m conntrack --ctstate NEW -j ACCEPT
if command -v ip6tables >/dev/null; then
  for iface in wg-edu ev-run-gw ev-run-private; do
    ip6tables -w -C INPUT -i "$iface" -j DROP 2>/dev/null || ip6tables -w -I INPUT 1 -i "$iface" -j DROP
    ip6tables -w -C FORWARD -i "$iface" -j DROP 2>/dev/null || ip6tables -w -I FORWARD 1 -i "$iface" -j DROP
  done
fi
iptables -w -S DOCKER-USER
