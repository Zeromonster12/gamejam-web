#!/usr/bin/env bash
set -euo pipefail

SERVER="${DEPLOY_SERVER:-prometheus.ukf.sk}"
SSH_USER="${DEPLOY_USER:-}"
SITE_URL="${SITE_URL:-https://gamejam.sk}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
RELEASE="$(date +%Y%m%d-%H%M%S)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

cd "$ROOT"
[ -n "$SSH_USER" ] || read -rp "SSH používateľ na $SERVER: " SSH_USER
if [ -n "$(git status --porcelain -- apps deploy)" ]; then
  echo "V apps/ alebo deploy/ sú necommitnuté zmeny. Nasadzuje sa len commitnutý stav, najprv commitni." >&2
  exit 1
fi

echo "[1/4] Build webu ($SITE_URL)"
(
  cd apps/web
  [ -d node_modules ] || npm ci --no-audit --no-fund
  rm -rf out
  SITE_URL="$SITE_URL" NEXT_TELEMETRY_DISABLED=1 npm run build
)

echo "[2/4] Balík"
mkdir -p "$TMP/pkg/api" "$TMP/pkg/web"
git archive HEAD apps/api | tar -x -C "$TMP/pkg/api" --strip-components=2
git show HEAD:apps/web/src/lib/gamejam.json > "$TMP/pkg/api/gamejam.json"
git show HEAD:apps/web/src/lib/legal.json > "$TMP/pkg/api/legal.json"
cp -R apps/web/out/. "$TMP/pkg/web/"
git show HEAD:deploy/laravel.php > "$TMP/pkg/web/laravel.php"
tar --force-local -czf "$TMP/release.tar.gz" -C "$TMP/pkg" api web

echo "[3/4] Nahrávanie na $SERVER (zadaj heslo)"
scp -q "$TMP/release.tar.gz" "$SSH_USER@$SERVER:release-$RELEASE.tar.gz"

echo "[4/4] Inštalácia na serveri (zadaj heslo znova)"
ssh "$SSH_USER@$SERVER" "RELEASE='$RELEASE' bash -s" < deploy/remote.sh

echo "Hotovo: $SITE_URL (verzia $RELEASE, commit $(git rev-parse --short HEAD))"
