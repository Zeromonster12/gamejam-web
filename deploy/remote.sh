set -euo pipefail
: "${RELEASE:?}"

PRIVATE="$(cd "$HOME/private" && pwd -P)"
WEB="$(cd "$HOME/web" && pwd -P)"
BASE="$PRIVATE/gamejam"
DIR="$BASE/releases/$RELEASE"
PKG="$HOME/release-$RELEASE.tar.gz"

if [ ! -f "$BASE/.env" ]; then
  rm -f "$PKG"
  echo "Chýba $BASE/.env – vytvor ho podľa deploy/api.env.example (README)." >&2
  exit 1
fi

mkdir -p "$BASE/releases" \
  "$BASE/storage/app" "$BASE/storage/logs" \
  "$BASE/storage/framework/cache" "$BASE/storage/framework/sessions" "$BASE/storage/framework/views"

mkdir -p "$DIR"
tar -xzf "$PKG" -C "$DIR"
rm -f "$PKG"

cd "$DIR/api"
rm -rf storage
ln -s "$BASE/storage" storage
ln -s "$BASE/.env" .env

composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --classmap-authoritative
php artisan migrate --force --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache

ln -sfn "$DIR/api" "$BASE/current.new"
mv -Tf "$BASE/current.new" "$BASE/current"

rm -rf "$WEB/_next"
cp -R "$DIR/web/." "$WEB/"

CRON="*/10 * * * * cd $BASE/current && php artisan gamejam:housekeeping >/dev/null 2>&1"
( crontab -l 2>/dev/null | grep -v 'gamejam:housekeeping' || true; echo "$CRON" ) | crontab -

ls -1dt "$BASE"/releases/* | tail -n +4 | xargs -r rm -rf

php artisan about --only=environment 2>/dev/null | sed -n '1,12p' || true
echo "Nasadená verzia $RELEASE"
