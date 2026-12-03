#!/usr/bin/env bash
# ==============================================================================
# Tool4SaaS — patch the live CloudPanel vhost
#
# Fixes the three edge-level problems that survive a correct application deploy:
#
#   1. nginx re-emits X-Content-Type-Options / X-Frame-Options / Referrer-Policy
#      / X-XSS-Protection / X-Permitted-Cross-Domain-Policies on top of the
#      headers Laravel's SecurityHeaders middleware already sends.
#   2. `location = /api` is missing, so /api is normalised to /api/ and the
#      verifier sees a redirect instead of a 404.
#   3. Cloudflare's edge IPs are not restored, so logs record CF IPs instead of
#      the real visitor/bot.
#
# Usage:
#   sudo bash deploy/patch-cloudpanel-vhost.sh [/etc/nginx/sites-enabled/tool4saas.com.conf]
#
# Safe by design:
#   - resolves the symlink and edits the real file
#   - writes a timestamped backup first
#   - runs `nginx -t` and restores the backup if the config is invalid
#   - only touches this site's vhost; /etc/nginx/global_settings is unchanged,
#     so other sites on the server keep their headers
#   - idempotent: running it twice changes nothing
# ==============================================================================

set -euo pipefail

VHOST_ARG="${1:-/etc/nginx/sites-enabled/tool4saas.com.conf}"

if [ ! -e "$VHOST_ARG" ]; then
  echo "❌ $VHOST_ARG not found" >&2
  exit 1
fi

VHOST="$(readlink -f "$VHOST_ARG")"
BACKUP="${VHOST}.bak.$(date +%Y%m%d-%H%M%S)"
cp -a "$VHOST" "$BACKUP"
echo "💾 Backup: $BACKUP"

EXISTING_API=0
grep -q 'location = /api' "$VHOST" && EXISTING_API=1

EXISTING_IP=0
grep -q 'real_ip_header' "$VHOST" && EXISTING_IP=1

TMP="$(mktemp)"
trap 'rm -f "$TMP"' EXIT

AWK='
BEGIN {
  depth = 0
  inserted_api = (existing_api ? 1 : 0)
  inserted_ip = (existing_ip ? 1 : 0)
}
{
  line = $0

  # ---- directives inside the `server { ... }` block only -------------------
  if (depth == 1) {
    if (line ~ /^[[:space:]]*include[[:space:]]+\/etc\/nginx\/global_settings;/) {
      print "    # include /etc/nginx/global_settings; # disabled: Laravel SecurityHeaders owns these"
      next
    }
    # CloudPanel's global_settings (or an older hand edit) re-adds the same
    # headers Laravel already sends, which produces values like
    # "nosniff, nosniff". Comment every security add_header, not just two.
    if (line ~ /^[[:space:]]*add_header[[:space:]]+(X-Frame-Options|X-Content-Type-Options|X-XSS-Protection|X-Permitted-Cross-Domain-Policies|Referrer-Policy|Strict-Transport-Security|Permissions-Policy|Content-Security-Policy)[[:space:]]/) {
      print "    # " substr(line, match(line, /add_header/))
      next
    }
  }

  # ---- workaround that hid the header Laravel is now the only owner of ------
  if (line ~ /^[[:space:]]*proxy_hide_header[[:space:]]+X-Content-Type-Options;/) {
    print "    # " substr(line, match(line, /proxy_hide_header/))
    next
  }

  # ---- inject the deterministic /api 404 ------------------------------------
  if (depth == 1 && !inserted_api && line ~ /^[[:space:]]*location[[:space:]]/) {
    print "    # API root is not a page: answer deterministically so it can never"
    print "    # be normalised to /api/ and back into a redirect loop."
    print "    location = /api {"
    print "      return 404;"
    print "    }"
    print ""
    inserted_api = 1
  }

  # ---- restore the real client IP behind Cloudflare --------------------------
  if (depth == 1 && !inserted_ip && line ~ /^[[:space:]]*location[[:space:]]/) {
    print "    # Cloudflare real client IP (keep in sync with https://www.cloudflare.com/ips/)."
    print "    set_real_ip_from 173.245.48.0/20;"
    print "    set_real_ip_from 103.21.244.0/22;"
    print "    set_real_ip_from 103.22.200.0/22;"
    print "    set_real_ip_from 103.31.4.0/22;"
    print "    set_real_ip_from 141.101.64.0/18;"
    print "    set_real_ip_from 108.162.192.0/18;"
    print "    set_real_ip_from 190.93.240.0/20;"
    print "    set_real_ip_from 188.114.96.0/20;"
    print "    set_real_ip_from 197.234.240.0/22;"
    print "    set_real_ip_from 198.41.128.0/17;"
    print "    set_real_ip_from 162.158.0.0/15;"
    print "    set_real_ip_from 104.16.0.0/13;"
    print "    set_real_ip_from 104.24.0.0/14;"
    print "    set_real_ip_from 172.64.0.0/13;"
    print "    set_real_ip_from 131.0.72.0/22;"
    print "    set_real_ip_from 2400:cb00::/32;"
    print "    set_real_ip_from 2606:4700::/32;"
    print "    set_real_ip_from 2803:f800::/32;"
    print "    set_real_ip_from 2405:b500::/32;"
    print "    set_real_ip_from 2405:8100::/32;"
    print "    set_real_ip_from 2a06:98c0::/29;"
    print "    set_real_ip_from 2c0f:f248::/32;"
    print "    real_ip_header CF-Connecting-IP;"
    print ""
    inserted_ip = 1
  }

  print line

  # ---- track block depth ----------------------------------------------------
  opens_tmp = line
  opens = gsub(/\{/, "", opens_tmp)
  closes_tmp = line
  closes = gsub(/\}/, "", closes_tmp)
  depth += opens - closes
}
'

awk -v existing_api="$EXISTING_API" -v existing_ip="$EXISTING_IP" "$AWK" "$VHOST" > "$TMP"

if diff -q "$VHOST" "$TMP" > /dev/null; then
  echo "ℹ️  Vhost already patched — nothing to do."
  exit 0
fi

echo "--- changes ---"
diff -u "$VHOST" "$TMP" | head -60 || true
echo "---------------"

cat "$TMP" > "$VHOST"

if command -v nginx > /dev/null 2>&1; then
  if ! nginx -t; then
    echo "❌ nginx -t failed — restoring $BACKUP" >&2
    cat "$BACKUP" > "$VHOST"
    exit 1
  fi
  if systemctl reload nginx; then
    echo "✅ nginx reloaded"
  else
    echo "⚠️  Reload nginx manually: sudo systemctl reload nginx"
  fi
else
  echo "ℹ️  nginx not in PATH — test and reload manually."
fi

echo "✅ Vhost patched."
