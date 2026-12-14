#!/bin/sh
set -eu
umask 077
case "${1:-}" in /tmp/eduvector-*.sql) ;; *) exit 2 ;; esac
export MYSQL_PWD="$MYSQL_PASSWORD"
mysqldump --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF -u "$MYSQL_USER" "$MYSQL_DATABASE" > "$1"
test -s "$1"
