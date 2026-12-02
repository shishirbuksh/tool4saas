#!/usr/bin/env bash
# ==============================================================================
# Tool4SaaS — Production preflight checks
# Fails fast when the server is not safe to serve production traffic.
# Usage: bash deploy/preflight.sh
# ==============================================================================

set -u

cd "$(dirname "$0")/.." || exit 1

# Honour the caller's interpreter (deploy scripts export PHP_BIN) so preflight
# validates the exact PHP build the site runs on, not whatever is first in PATH.
PHP_BIN="${PHP_BIN:-php}"

PASS=0
WARN=0
FAIL=0

pass() { printf '  \033[32m[PASS]\033[0m %s\n' "$1"; PASS=$((PASS + 1)); }
warn() { printf '  \033[33m[WARN]\033[0m %s\n' "$1"; WARN=$((WARN + 1)); }
fail() { printf '  \033[31m[FAIL]\033[0m %s\n' "$1"; FAIL=$((FAIL + 1)); }

read_env() {
  [ -f .env ] || return 0
  awk -F= -v key="$1" '$1 == key { sub(/^[^=]*=/, ""); gsub(/\r/, ""); gsub(/^"|"$/, ""); print; exit }' .env
}

echo "=============================================================="
echo " Tool4SaaS production preflight — $(pwd)"
echo "=============================================================="

# --- PHP runtime -------------------------------------------------------------
PHP_VERSION="$("$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null || echo "0")"
if "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' 2>/dev/null; then
  pass "PHP >= 8.3 (found ${PHP_VERSION} via ${PHP_BIN})"
else
  fail "PHP 8.3+ required (found ${PHP_VERSION} via ${PHP_BIN})"
fi

for ext in mbstring openssl curl xml gd intl zip fileinfo json tokenizer ctype; do
  if [ "$("$PHP_BIN" -r "echo extension_loaded('${ext}') ? '1' : '0';" 2>/dev/null)" = "1" ]; then
    pass "PHP extension: ${ext}"
  else
    fail "Missing PHP extension: ${ext}"
  fi
done

# --- Environment -------------------------------------------------------------
if [ -f .env ]; then
  pass ".env exists"
else
  fail ".env is missing (copy .env.example and run php artisan key:generate)"
fi

APP_ENV="$(read_env APP_ENV)"
APP_DEBUG="$(read_env APP_DEBUG)"
APP_KEY="$(read_env APP_KEY)"
APP_URL="$(read_env APP_URL)"
SECURE_COOKIE="$(read_env SESSION_SECURE_COOKIE)"

[ "$APP_ENV" = "production" ] && pass "APP_ENV=production" || fail "APP_ENV must be 'production' (found '${APP_ENV:-unset}')"

if [ "$APP_DEBUG" = "false" ] || [ "$APP_DEBUG" = "0" ]; then
  pass "APP_DEBUG is disabled"
else
  fail "APP_DEBUG must be false (found '${APP_DEBUG:-unset}')"
fi

if [ -n "$APP_KEY" ] && [ "${#APP_KEY}" -ge 32 ]; then
  pass "APP_KEY is set"
else
  fail "APP_KEY is empty (run: php artisan key:generate --force)"
fi

case "$APP_URL" in
  https://*) pass "APP_URL uses HTTPS (${APP_URL})" ;;
  *) fail "APP_URL must use HTTPS (found '${APP_URL:-unset}')" ;;
esac

if [ "$SECURE_COOKIE" = "true" ] || [ "$SECURE_COOKIE" = "1" ]; then
  pass "SESSION_SECURE_COOKIE is enabled"
else
  warn "SESSION_SECURE_COOKIE is not true — session cookies could be sent over HTTP"
fi

# --- Analytics / monetization ------------------------------------------------
ADSENSE_CLIENT="$(read_env ADSENSE_CLIENT)"
GA_ID="$(read_env GA_ID)"

# A placeholder is worse than an empty value: it overrides the safe defaults in
# config/site.php and ships a broken ads.txt plus a GA tag that never loads.
is_placeholder() {
  case "$1" in
    *XXXX* | *xxxx* | *your[-_]* | *changeme* | *placeholder*) return 0 ;;
    *) return 1 ;;
  esac
}

case "$ADSENSE_CLIENT" in
  "") warn "ADSENSE_CLIENT is empty — ads.txt falls back to the config default" ;;
  ca-pub-[0-9][0-9][0-9]*) pass "ADSENSE_CLIENT configured" ;;
  *)
    if is_placeholder "$ADSENSE_CLIENT"; then
      fail "ADSENSE_CLIENT is a placeholder ('${ADSENSE_CLIENT}') — set the real ca-pub-… ID or leave it empty"
    else
      warn "ADSENSE_CLIENT does not look like a real publisher ID ('${ADSENSE_CLIENT}')"
    fi
    ;;
esac

if [ -z "$GA_ID" ]; then
  warn "GA_ID is empty — analytics is disabled"
elif is_placeholder "$GA_ID"; then
  fail "GA_ID is a placeholder ('${GA_ID}') — set the real G-… measurement ID or leave it empty"
else
  case "$GA_ID" in
    G-[A-Z0-9]*) pass "GA_ID configured (${GA_ID})" ;;
    *) warn "GA_ID does not look like a GA4 measurement ID ('${GA_ID}')" ;;
  esac
fi

if [ -n "$(read_env FUNDING_CHOICES_ID)" ]; then
  pass "FUNDING_CHOICES_ID configured (EEA/UK ad consent)"
else
  warn "FUNDING_CHOICES_ID is empty — EEA/UK AdSense consent needs Google Funding Choices"
fi

# --- Application dependencies & assets ---------------------------------------
if [ -f vendor/autoload.php ]; then
  pass "Composer dependencies installed"
else
  fail "vendor/autoload.php missing (run: composer install --no-dev --optimize-autoloader)"
fi

if [ -f public/build/manifest.json ]; then
  pass "Vite build manifest present"
  if [ -d public/build/assets ] && [ -n "$(find public/build/assets -maxdepth 1 -type f -name 'app-*' -print -quit 2>/dev/null)" ]; then
    pass "Vite hashed assets present"
  else
    fail "public/build/assets is empty — run: npm ci && npm run build"
  fi

  # Catch the "git reset did not actually update public/build" failure mode:
  # if the manifest references files that are not on disk, the server will
  # serve an old bundle or 404 on every page.
  MISSING_ASSETS=0
  while IFS= read -r asset; do
    [ -z "$asset" ] && continue
    if [ ! -f "public/build/${asset}" ]; then
      fail "Build manifest references missing asset: ${asset}"
      MISSING_ASSETS=$((MISSING_ASSETS + 1))
    fi
  done < <(grep -o '"file"[[:space:]]*:[[:space:]]*"[^"]*"' public/build/manifest.json \
    | sed -E 's/.*"([^"]*)"$/\1/' | sort -u)
  [ "$MISSING_ASSETS" -eq 0 ] && pass "Every manifest asset exists on disk"
else
  fail "public/build/manifest.json missing — run: npm ci && npm run build"
fi

# The checked-out tree must match the commit the deploy intended to ship.
if command -v git >/dev/null 2>&1 && git rev-parse --git-dir >/dev/null 2>&1; then
  HEAD_SHA="$(git rev-parse HEAD 2>/dev/null || echo unknown)"
  if [ "$HEAD_SHA" = "unknown" ]; then
    warn "Could not read git HEAD"
  else
    pass "Checked-out commit: ${HEAD_SHA}"
  fi
fi

# --- Writable runtime directories -------------------------------------------
for dir in storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
  if [ -d "$dir" ] && [ -w "$dir" ]; then
    pass "Writable: ${dir}"
  else
    fail "Not writable: ${dir}"
  fi
done

# --- Webroot hygiene ---------------------------------------------------------
if [ -f public/.env ]; then
  fail "public/.env exists — environment secrets are web-accessible"
else
  pass "No .env inside public/"
fi

if [ -d public/_astro ] || [ -d dist ] || [ -d src/pages ]; then
  fail "Astro artifacts detected (public/_astro, dist/ or src/pages/) — remove the old stack"
else
  pass "No Astro artifacts present"
fi

if find . -maxdepth 2 -name '*.astro' -not -path './vendor/*' -not -path './node_modules/*' -print -quit 2>/dev/null | grep -q .; then
  fail ".astro files present — the repository is not the Laravel app"
else
  pass "No .astro files present"
fi

echo "--------------------------------------------------------------"
printf ' Preflight: %d passed, %d warnings, %d failed\n' "$PASS" "$WARN" "$FAIL"
echo "--------------------------------------------------------------"

[ "$FAIL" -eq 0 ]
