#!/usr/bin/env bash
# Goes back to the version before the running one, or to the folder name given as the first argument.
# The database is not changed: migrations only add things, so the older version keeps working.
set -Eeuo pipefail

BASE="${TRACKFLOW_BASE:-/var/www/trackflow}"
RELOAD="${TRACKFLOW_RELOAD_PHP:-sudo -n systemctl reload php8.4-fpm}"
RUNNING="$(basename "$(readlink -f "$BASE/current")")"
TARGET="${1:-$(find "$BASE/releases" -mindepth 1 -maxdepth 1 -type d -name '20*' -printf '%f\n' | sort | awk -v now="$RUNNING" '$0 < now' | tail -n 1)}"

[ -n "$TARGET" ] && [ -f "$BASE/releases/$TARGET/artisan" ] || { echo 'There is no older version to go back to.' >&2; exit 1; }
ln -s "$BASE/releases/$TARGET" "$BASE/current.new"
mv -T "$BASE/current.new" "$BASE/current"
cd "$BASE/current"
php artisan optimize
$RELOAD
php artisan queue:restart
echo "Version $TARGET is live again (was $RUNNING)."
