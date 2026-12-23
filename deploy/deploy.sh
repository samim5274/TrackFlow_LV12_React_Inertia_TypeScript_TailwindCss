#!/usr/bin/env bash
# Installs one version of TrackFlow next to the running one and switches to it at the end.
#
#   TRACKFLOW_REPO=git@example.com:you/trackflow.git ./deploy.sh v1.2.0
#
# Run as the user "trackflow", which owns /var/www/trackflow. It may need this sudo rule to reload PHP:
#   trackflow ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.4-fpm
#   releases/<time>/   one folder per version        shared/.env, shared/storage/   kept between versions
#   current            link to the running version
# Any error stops the script before the switch, so the running version keeps working.
set -Eeuo pipefail

BASE="${TRACKFLOW_BASE:-/var/www/trackflow}"
REPO="${TRACKFLOW_REPO:?Set TRACKFLOW_REPO to the git address}"
REF="${1:?Usage: deploy.sh <tag, branch or commit>}"
KEEP="${TRACKFLOW_KEEP:-5}"
RELOAD="${TRACKFLOW_RELOAD_PHP:-sudo -n systemctl reload php8.4-fpm}"
NEW="$BASE/releases/$(date -u +%Y%m%d%H%M%S)"
SWITCHED=no

say() { printf '\n==> %s\n' "$*"; }
failed() {
    printf '\nFAILED at line %s.\n' "$1" >&2
    if [ "$SWITCHED" = yes ]; then
        printf 'The new version is live. To go back: %s/current/deploy/rollback.sh\n' "$BASE" >&2
    else
        printf 'The running version was not changed. %s can be deleted.\n' "$NEW" >&2
    fi
}
trap 'failed $LINENO' ERR

[ "$(id -u)" -ne 0 ] || { echo 'Do not run this as root.' >&2; exit 1; }
[ -f "$BASE/shared/.env" ] || { echo "Create $BASE/shared/.env first: see deploy/.env.production.example" >&2; exit 1; }
exec 9>"$BASE/shared/deploy.lock"
flock -n 9 || { echo 'Another deployment is running.' >&2; exit 1; }

say "Fetching $REF"
mkdir -p "$BASE/releases" "$BASE"/shared/storage/{app/private,logs,framework/{cache/data,sessions,views}}
git clone --quiet "$REPO" "$NEW"
git -C "$NEW" checkout --quiet --detach "$REF"
rm -rf "$NEW/storage"
ln -s "$BASE/shared/storage" "$NEW/storage"
ln -s "$BASE/shared/.env" "$NEW/.env"
cd "$NEW"

say 'Installing and building'
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress
npm ci --no-audit --no-fund
npm run build
rm -rf node_modules public/hot

if [ -L "$BASE/current" ]; then
    say 'Backing up the database'
    # Fails, and stops the deployment, when TRACKFLOW_BACKUP_KEY is not set.
    php artisan config:clear --quiet
    php artisan trackflow:backup
fi

say 'Updating the database'
# Migrations only add things, so the running version keeps working meanwhile.
php artisan migrate --force
php artisan optimize

say 'Switching'
PREVIOUS="$(readlink -f "$BASE/current" 2>/dev/null || true)"
ln -s "$NEW" "$BASE/current.new"
mv -T "$BASE/current.new" "$BASE/current"
SWITCHED=yes
$RELOAD
php artisan queue:restart

say 'Checking'
# Workers and the scheduler report within a minute.
sleep "${TRACKFLOW_SETTLE:-65}"
php artisan trackflow:doctor

say "Removing old versions, keeping $KEEP"
find "$BASE/releases" -mindepth 1 -maxdepth 1 -type d -name '20*' | sort -r | tail -n "+$((KEEP + 1))" | while read -r old; do
    [ "$old" = "$NEW" ] || [ "$old" = "$PREVIOUS" ] || rm -rf -- "$old"
done
say "Done: $REF is live."
