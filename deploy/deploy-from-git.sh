#!/usr/bin/env bash
# ==============================================================================
# Tool4SaaS — safe git-to-production deploy
#
# Pulls the exact commit that is on the remote, proves it landed, then runs the
# normal deployment pipeline. Use this instead of a hand-typed
# `git fetch ... && git reset ...` chain so a failed fetch can never leave the
# old build serving traffic while the command still "succeeds".
#
# Usage:
#   bash deploy/deploy-from-git.sh [/path/to/app]
#
# Env:
#   DEPLOY_BRANCH   branch to deploy (default: main)
#   DEPLOY_REMOTE   git remote (default: origin)
#   PHP_BIN         php binary (default: php, e.g. /usr/bin/php8.5)
#   RUN_VERIFY=0    skip the live verification script (default: run)
# ==============================================================================

set -euo pipefail

TARGET_DIR="${1:-$(pwd)}"
BRANCH="${DEPLOY_BRANCH:-main}"
REMOTE="${DEPLOY_REMOTE:-origin}"
PHP_BIN="${PHP_BIN:-php}"
export PHP_BIN

cd "$TARGET_DIR"

# Where the previous Vite build is parked across a checkout (see below).
BUILD_SNAPSHOT="${TMPDIR:-/tmp}/t4s-last-build"

if [ ! -f artisan ]; then
  echo "❌ artisan not found in $TARGET_DIR — run this from the application root." >&2
  exit 1
fi

if ! git rev-parse --git-dir >/dev/null 2>&1; then
  echo "❌ $TARGET_DIR is not a git checkout." >&2
  exit 1
fi

# Root running a repo owned by the site user hits "dubious ownership".
git config --global --get-all safe.directory 2>/dev/null | grep -Fxq "$TARGET_DIR" \
  || git config --global --add safe.directory "$TARGET_DIR" 2>/dev/null || true

echo "🔄 Fetching ${REMOTE}/${BRANCH}..."
git fetch --prune "$REMOTE" "$BRANCH"

REMOTE_SHA="$(git rev-parse "${REMOTE}/${BRANCH}")"
LOCAL_SHA="$(git rev-parse HEAD 2>/dev/null || echo none)"

echo "   local  HEAD  : ${LOCAL_SHA}"
echo "   remote ${BRANCH}: ${REMOTE_SHA}"

if [ "$LOCAL_SHA" != "$REMOTE_SHA" ]; then
  echo "📥 Resetting working tree to ${REMOTE_SHA}..."
  # `git reset --hard` deletes files the target commit does not track, and
  # public/build is now generated rather than committed. Keep the running
  # bundle on disk so @vite cannot throw between the reset and the rebuild.
  if [ -f public/build/manifest.json ]; then
    rm -rf "$BUILD_SNAPSHOT"
    mkdir -p "$BUILD_SNAPSHOT"
    cp -a public/build/. "$BUILD_SNAPSHOT/" 2>/dev/null || true
  fi
  git reset --hard "$REMOTE_SHA"
fi

# Hard guard: never continue if the tree still is not the remote commit.
HEAD_SHA="$(git rev-parse HEAD)"
if [ "$HEAD_SHA" != "$REMOTE_SHA" ]; then
  echo "❌ Checkout mismatch: HEAD=${HEAD_SHA}, remote=${REMOTE_SHA}" >&2
  exit 1
fi
echo "✅ Checked out ${HEAD_SHA}"

# A checkout that stops tracking public/build removes it. Put the parked build
# back so the site keeps rendering until the fresh one lands.
if [ ! -f public/build/manifest.json ] && [ -f "$BUILD_SNAPSHOT/manifest.json" ]; then
  echo "♻️  Restoring the previous build while the new one compiles..."
  mkdir -p public/build
  cp -a "$BUILD_SNAPSHOT/." public/build/ 2>/dev/null || true
fi

# bash keeps reading the inode it opened at start-up. `git reset --hard` swaps
# the file, so a deploy that changes this script would keep executing the old
# body for the rest of the run. Re-exec once so the checked-out version runs.
if [ "${T4S_DEPLOY_REEXEC:-0}" != "1" ]; then
  export T4S_DEPLOY_REEXEC=1
  exec bash "$0" "$@"
fi

# Vite output is gitignored, so a fresh checkout has no public/build at all.
# Build it before the preflight gate, which fails on a missing manifest, and
# repair a manifest whose referenced assets were deleted by an older build
# (`@vite` throws on those, turning every Blade page into a 500).
NEEDS_BUILD=0
if [ ! -f public/build/manifest.json ]; then
  NEEDS_BUILD=1
elif command -v node >/dev/null 2>&1; then
  node -e '
const fs = require("fs"), path = require("path");
const manifest = JSON.parse(fs.readFileSync("public/build/manifest.json", "utf8"));
const missing = [];
const walk = (node) => {
  if (Array.isArray(node)) return node.forEach(walk);
  if (node && typeof node === "object") {
    if (typeof node.file === "string" && !fs.existsSync(path.join("public/build", node.file))) missing.push(node.file);
    Object.values(node).forEach(walk);
  }
};
walk(manifest);
if (missing.length) { console.error("missing: " + missing.slice(0, 5).join(", ")); process.exit(1); }
' || NEEDS_BUILD=1
fi
if [ "$NEEDS_BUILD" = "1" ]; then
  echo "🏗️  Vite build missing or out of date — rebuilding assets..."
  if [ ! -f node_modules/.bin/vite ]; then
    if [ -f package-lock.json ]; then
      npm ci --no-audit --no-fund
    else
      npm install --no-audit --no-fund
    fi
  fi
  npm run build
fi
rm -rf "$BUILD_SNAPSHOT"

# Preflight also verifies that every asset in public/build/manifest.json exists,
# which catches stale build directories on the server.
echo "🧪 Running preflight..."
bash deploy/preflight.sh

echo "🚀 Running deployment pipeline..."
PHP_BIN="$PHP_BIN" bash deploy/cloudpanel-deploy.sh "$TARGET_DIR"

# The vhost routes most traffic through Varnish; a full ban is the only way to
# guarantee the new HTML is served immediately.
if command -v varnishadm >/dev/null 2>&1; then
  if sudo -n varnishadm "ban req.url ~ ^/" >/dev/null 2>&1 || varnishadm "ban req.url ~ ^/" >/dev/null 2>&1; then
    echo "🧹 Varnish cache purged (all URL bans)."
  else
    echo "⚠️  Could not purge Varnish — run: sudo varnishadm 'ban req.url ~ ^/'"
  fi
fi

echo "🧹 Patching the edge vhost (single security headers, deterministic /api 404)..."
if [ -f deploy/patch-cloudpanel-vhost.sh ]; then
  # Idempotent: backs up the vhost and restores it if `nginx -t` fails. Without
  # this, CloudPanel's global_settings re-adds the headers Laravel already
  # sends, so every response carries "nosniff, nosniff", and /api 301s to /api/.
  # `grep -r` skips symlinked files inside sites-enabled, and CloudPanel links
  # every vhost there, so expand the glob and let grep follow each path.
  VHOST="$(grep -lsE 'server_name[[:space:]]+.*tool4saas\.com' /etc/nginx/sites-enabled/* 2>/dev/null | head -1 || true)"
  [ -n "$VHOST" ] || VHOST=/etc/nginx/sites-enabled/tool4saas.com.conf
  if [ -e "$VHOST" ]; then
    bash deploy/patch-cloudpanel-vhost.sh "$VHOST" || echo "⚠️  vhost patch failed — run: sudo bash deploy/patch-cloudpanel-vhost.sh"
  else
    echo "ℹ️  No tool4saas vhost found under /etc/nginx/sites-enabled — skipping patch."
  fi
fi

echo "🧹 Verifying nginx configuration and reloading..."
if command -v nginx >/dev/null 2>&1; then
  nginx -t && systemctl reload nginx || true
fi

# Origin-level smoke test that bypasses Cloudflare entirely.
echo "🔎 Origin check (bypassing Cloudflare/Varnish)..."
ORIGIN_API="$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: tool4saas.com' --max-time 10 http://127.0.0.1:8080/api 2>/dev/null || echo 000)"
if [ "$ORIGIN_API" = "404" ]; then
  echo "✅ Origin /api returns 404 (new middleware is running)."
else
  echo "❌ Origin /api returned ${ORIGIN_API}, expected 404 — PHP is still running the old release."
  echo "   Check: nginx root vs. checkout path, and reload the PHP-FPM pool that nginx uses."
fi

if [ "${RUN_VERIFY:-1}" != "0" ] && command -v node >/dev/null 2>&1; then
  echo "🔎 Running live verification..."
  node deploy/verify-production-deployment.mjs || true
  echo "   If the checks failed only on cached HTML, run:"
  echo "   sudo varnishadm 'ban req.url ~ ^/' && (Cloudflare: Purge Everything)"
else
  echo "ℹ️  Live verification skipped (RUN_VERIFY=0 or node not installed)."
  echo "   Run it manually: node deploy/verify-production-deployment.mjs"
fi

echo "🎉 Deployed commit ${HEAD_SHA}"
