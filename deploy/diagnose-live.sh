#!/usr/bin/env bash
# ==============================================================================
# Tool4SaaS — read-only production diagnostic
#
# Answers one question: "why is the live site still serving the old release?"
# It changes nothing. Run it on the VPS from the application root:
#
#   bash deploy/diagnose-live.sh [/home/tool4saas/htdocs/tool4saas.com]
#
# Output is safe to paste: secrets are never printed (only "set"/"empty").
# ==============================================================================

set -uo pipefail

APP_DIR="${1:-$(pwd)}"
cd "$APP_DIR" 2>/dev/null || { echo "Cannot cd to $APP_DIR"; exit 1; }

php_bin() {
  for candidate in "${PHP_BIN:-}" php /usr/bin/php8.5 /usr/bin/php8.4 /usr/bin/php8.3; do
    [ -n "$candidate" ] || continue
    command -v "$candidate" >/dev/null 2>&1 && { echo "$candidate"; return 0; }
  done
  return 1
}
PHP="$(php_bin || echo php)"

section() { printf '\n\033[1m=== %s ===\033[0m\n' "$1"; }

section "identity"
date -u '+%Y-%m-%dT%H:%M:%SZ'
echo "host     : $(hostname)"
echo "user     : $(id -un) (uid $(id -u))"
echo "app dir  : $APP_DIR"
echo "realpath : $(readlink -f "$APP_DIR")"
echo "php      : $PHP — $("$PHP" -r 'echo PHP_VERSION;' 2>/dev/null || echo unreadable)"

section "git state"
if git rev-parse --git-dir >/dev/null 2>&1; then
  git config --global --add safe.directory "$APP_DIR" 2>/dev/null || true
  echo "remote   : $(git remote get-url origin 2>/dev/null || echo none)"
  echo "branch   : $(git rev-parse --abbrev-ref HEAD 2>/dev/null)"
  echo "HEAD     : $(git rev-parse HEAD 2>/dev/null)"
  echo "HEAD msg : $(git log -1 --format='%ci %s' 2>/dev/null)"
  echo "origin/* : $(git rev-parse origin/main 2>/dev/null || echo 'origin/main missing')"
  echo "dirty    : $(git status --porcelain 2>/dev/null | wc -l) changed files"
  echo "commits  : $(git rev-list --all --count 2>/dev/null)"
  echo "--- last 3 commits ---"
  git log --oneline -3 2>/dev/null
else
  echo "NOT a git checkout — this directory is not the deployed repository."
fi

section "frontend build on disk"
if [ -f public/build/manifest.json ]; then
  echo "manifest : $(ls -l --time-style=long-iso public/build/manifest.json | awk '{print $6, $7, $8}')"
  MAIN_JS="$("$PHP" -r '$m=json_decode(file_get_contents("public/build/manifest.json"),true); echo $m["resources/js/app.js"]["file"] ?? "";' 2>/dev/null)"
  MAIN_CSS="$("$PHP" -r '$m=json_decode(file_get_contents("public/build/manifest.json"),true); echo $m["resources/css/app.css"]["file"] ?? "";' 2>/dev/null)"
  echo "entry js : ${MAIN_JS:-unknown}"
  echo "entry css: ${MAIN_CSS:-unknown}"
  [ -n "${MAIN_JS:-}" ] && { [ -f "public/build/$MAIN_JS" ] && echo "disk js  : present" || echo "disk js  : MISSING"; }
  [ -n "${MAIN_CSS:-}" ] && { [ -f "public/build/$MAIN_CSS" ] && echo "disk css : present" || echo "disk css : MISSING"; }

  echo "--- referenced assets missing from disk ---"
  MISSING_OUT="$("$PHP" -r '
    $m = json_decode(file_get_contents("public/build/manifest.json"), true) ?: [];
    $files = [];
    array_walk_recursive($m, function ($v, $k) use (&$files) { if ($k === "file") { $files[(string) $v] = true; } });
    $missing = 0;
    foreach (array_keys($files) as $f) {
        if (!is_file("public/build/" . $f)) { echo "  MISSING " . $f . "\n"; $missing++; }
    }
    if ($missing === 0) { echo "  (none)\n"; }
  ' 2>/dev/null)"
  echo "${MISSING_OUT:-  (could not parse manifest)}"
else
  echo "public/build/manifest.json is missing — no Vite build on disk."
fi

section "origin responses (bypasses Cloudflare)"
probe() {
  local label="$1" port="$2" path="$3"
  local out
  out="$(curl -s -o /dev/null -w '%{http_code} %{content_type} loc=%{redirect_url}' --max-time 8 \
    -H 'Host: tool4saas.com' "http://127.0.0.1:${port}${path}" 2>/dev/null || echo '000 -')"
  printf '  %-24s :%-5s %-28s %s\n' "$label" "$port" "$path" "$out"
}
probe "backend" 8080 "/"
probe "backend" 8080 "/robots.txt"
probe "backend" 8080 "/api"
probe "backend" 8080 "/api/"
[ -n "${MAIN_JS:-}" ] && probe "backend" 8080 "/build/$MAIN_JS"
echo "--- through Varnish (port 6081, what nginx proxies to) ---"
probe "varnish" 6081 "/"
probe "varnish" 6081 "/api"
echo "--- served HTML title at origin ---"
curl -s --max-time 8 -H 'Host: tool4saas.com' http://127.0.0.1:8080/ 2>/dev/null \
  | grep -o '<title>[^<]*' | head -1 | sed 's/^/  backend: /'
curl -s --max-time 8 -H 'Host: tool4saas.com' http://127.0.0.1:6081/ 2>/dev/null \
  | grep -o '<title>[^<]*' | head -1 | sed 's/^/  varnish: /'

section "nginx effective config"
if command -v nginx >/dev/null 2>&1; then
  nginx -t 2>&1 | sed 's/^/  /'
  echo "--- site root / php socket / proxy ---"
  nginx -T 2>/dev/null | grep -nE 'server_name tool4saas|^\s*root |fastcgi_pass|proxy_pass|listen ' | sed 's/^/  /' | head -60
else
  echo "nginx binary not in PATH"
fi

section "php-fpm pools"
if command -v systemctl >/dev/null 2>&1; then
  systemctl list-units --type=service --state=running --no-legend 'php*-fpm.service' 2>/dev/null | sed 's/^/  /'
  echo "--- sockets ---"
  ls -l /run/php/ 2>/dev/null | sed 's/^/  /'
fi

section "opcache (the stale-code suspect)"
for ini in /etc/php/*/fpm/conf.d/*opcache*.ini /etc/php/*/fpm/php.ini; do
  [ -f "$ini" ] || continue
  values="$(grep -E '^\s*opcache\.(enable|validate_timestamps|revalidate_freq)\s*=' "$ini" 2>/dev/null | tr '\n' ' ')"
  [ -n "$values" ] && echo "  $ini: $values"
done
echo "  (validate_timestamps=0 means new files are NOT picked up until FPM reloads)"

section "varnish"
if command -v varnishadm >/dev/null 2>&1; then
  (sudo -n varnishadm 'status' 2>/dev/null || varnishadm 'status' 2>/dev/null) | head -5 | sed 's/^/  /'
  echo "  ban count: $( (sudo -n varnishadm 'ban.list' 2>/dev/null || varnishadm 'ban.list' 2>/dev/null) | wc -l )"
else
  echo "  varnishadm not available"
fi

section "env markers"
if [ -f .env ]; then
  for key in APP_ENV APP_DEBUG APP_URL CACHE_STORE SESSION_SECURE_COOKIE GA_ID FUNDING_CHOICES_ID; do
    value="$(grep -E "^${key}=" .env | head -1 | cut -d= -f2- | tr -d '\r')"
    case "$key" in
      GA_ID|FUNDING_CHOICES_ID) [ -n "$value" ] && value="set" || value="empty" ;;
    esac
    printf '  %-24s %s\n' "$key" "$value"
  done
  grep -q '^ADSENSE_CLIENT=..*' .env && echo "  ADSENSE_CLIENT           set" || echo "  ADSENSE_CLIENT           empty"
else
  echo "  .env missing"
fi

section "other checkouts on this server"
find /home -maxdepth 5 -type f -name artisan -not -path '*/vendor/*' 2>/dev/null | sed 's/^/  /' | head -20

echo
echo "Done. Nothing was modified."
