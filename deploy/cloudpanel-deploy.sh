#!/usr/bin/env bash
# ==============================================================================
# Tool4SaaS — CloudPanel Production Deployment Script
# Target: Hostinger VPS / CloudPanel (Debian/Ubuntu)
# ==============================================================================

set -e

echo "🚀 [1/8] Starting Tool4SaaS Production Deployment..."

# Determine deployment directory
TARGET_DIR="${1:-$(pwd)}"
cd "$TARGET_DIR"

if [ ! -f "artisan" ]; then
    echo "❌ Error: artisan not found in $TARGET_DIR. Please run this script from the project root."
    exit 1
fi

# Allow the caller to pin the interpreter (e.g. PHP_BIN=/usr/bin/php8.5).
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
export PHP_BIN

echo "📁 Working directory: $TARGET_DIR"
echo "🐘 PHP binary: $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null || echo 'not runnable'))"

# 1. Environment check
echo "⚙️  [2/7] Verifying environment configuration..."
if [ ! -f ".env" ]; then
    echo "⚠️  .env not found. Copying from .env.example..."
    cp .env.example .env
fi

# Ensure APP_ENV=production and APP_DEBUG=false
sed -i 's/^APP_ENV=.*/APP_ENV=production/' .env
sed -i 's/^APP_DEBUG=.*/APP_DEBUG=false/' .env

# Ensure CACHE_STORE=file (Tool4SaaS uses file cache with zero database dependency)
if ! grep -q "CACHE_STORE=" .env; then
    echo "CACHE_STORE=file" >> .env
fi

# 2. Composer dependencies (MUST run before any artisan commands)
echo "📦 [3/8] Installing Composer production dependencies..."
if command -v "$COMPOSER_BIN" &> /dev/null; then
    COMPOSER_ALLOW_SUPERUSER=1 "$PHP_BIN" "$(command -v "$COMPOSER_BIN")" install --no-dev --optimize-autoloader --no-interaction
else
    echo "❌ Composer not found in PATH."
    exit 1
fi

# Generate APP_KEY if empty
if grep -q "APP_KEY=$" .env || grep -q "APP_KEY=\"\"" .env; then
    echo "🔑 Generating APP_KEY..."
    "$PHP_BIN" artisan key:generate --force
fi

# 3. Frontend assets (Vite) — always rebuild so `public/build` matches the code
echo "🏗️  [4/8] Building production frontend assets..."
if command -v npm &> /dev/null; then
    if [ -f "package-lock.json" ]; then
        npm ci --no-audit --no-fund
    else
        npm install --no-audit --no-fund
    fi
    npm run build
else
    echo "⚠️  npm not found — public/build is not committed, so the preflight gate will abort."
fi

# 4. Permissions check
echo "🔒 [5/8] Setting directory permissions for storage and cache..."
mkdir -p storage/framework/{cache,sessions,views,testing} storage/logs bootstrap/cache
chmod -R 775 storage bootstrap/cache

# If run under root, detect site owner and chown if possible
if [ "$(id -u)" -eq 0 ]; then
    SITE_USER=$(stat -c '%U' "$TARGET_DIR" 2>/dev/null || echo "")
    if [ -n "$SITE_USER" ] && [ "$SITE_USER" != "root" ]; then
        echo "👤 Setting ownership to $SITE_USER..."
        chown -R "$SITE_USER":"$SITE_USER" "$TARGET_DIR"
    fi
fi

# 4.5. Production preflight — refuse to continue on an unsafe configuration
echo "🧪 [5.5/8] Running production preflight checks..."
bash deploy/preflight.sh

# 4.6. Re-apply the per-site nginx patch. CloudPanel regenerates the vhost when
# its Varnish/Cache UI is saved, which restores `include /etc/nginx/global_settings`
# (duplicate security headers) and drops `location = /api` (so /api 301s to
# /api/). The patch is idempotent, backs up the vhost and rolls back on a failed
# `nginx -t`. Only meaningful when the pipeline runs as root.
if [ "$(id -u)" -eq 0 ] && [ -f deploy/patch-cloudpanel-vhost.sh ]; then
    echo "🩹 [5.6/8] Verifying the nginx vhost patch..."
    VHOST="$(grep -lsE 'server_name[[:space:]]+.*tool4saas\.com' /etc/nginx/sites-enabled/* 2>/dev/null | head -1 || true)"
    [ -n "$VHOST" ] || VHOST=/etc/nginx/sites-enabled/tool4saas.com.conf
    if [ -e "$VHOST" ]; then
        bash deploy/patch-cloudpanel-vhost.sh "$VHOST" || echo "⚠️  Vhost patch failed — run: sudo bash deploy/patch-cloudpanel-vhost.sh"
    else
        echo "ℹ️  No tool4saas vhost found under /etc/nginx/sites-enabled — skipping patch."
    fi
fi

# 5. Laravel Production Optimization Caches
echo "⚡ [6/8] Warming production caches (config, routes, views)..."

# Compile the blog JSON into PHP arrays first: every tool/category page reads
# the cross-link index, and requiring an OPcache-cached array avoids decoding
# the 2.4 MB posts.json on each request.
"$PHP_BIN" artisan blog:compile || echo "⚠️  blog:compile skipped (blog will fall back to JSON)."

"$PHP_BIN" artisan config:clear
"$PHP_BIN" artisan route:clear
"$PHP_BIN" artisan view:clear

"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache

# 5.5. Ensure static Open Graph PNGs are up to date
if [ ! -f "public/og/home.png" ]; then
    echo "🖼️  Generating missing static Open Graph images..."
    "$PHP_BIN" artisan og:generate --force || true
fi

# 6. Purge Varnish cache (if active) so updated pages & assets serve immediately
if command -v varnishadm &> /dev/null; then
    varnishadm "ban req.url ~ ^/" 2>/dev/null && echo "🧹 Varnish cache purged." || true
fi

# 6.5 Purge the Cloudflare edge when API credentials are configured. HTML is
# cached at the edge (Cache Rule), so a deploy that only bans Varnish would
# keep serving yesterday's pages until the Edge TTL expired.
CF_TOKEN="${CLOUDFLARE_API_TOKEN:-}"
CF_ZONE="${CLOUDFLARE_ZONE_ID:-}"
if [ -z "$CF_TOKEN" ] && [ -f .env ]; then
    CF_TOKEN="$(grep -E '^CLOUDFLARE_API_TOKEN=' .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//')"
fi
if [ -z "$CF_ZONE" ] && [ -f .env ]; then
    CF_ZONE="$(grep -E '^CLOUDFLARE_ZONE_ID=' .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//')"
fi
if [ -n "$CF_TOKEN" ] && [ -n "$CF_ZONE" ]; then
    if curl -fsS -X POST "https://api.cloudflare.com/client/v4/zones/${CF_ZONE}/purge_cache" \
        -H "Authorization: Bearer ${CF_TOKEN}" \
        -H "Content-Type: application/json" \
        --data '{"purge_everything":true}' >/dev/null 2>&1; then
        echo "🧹 Cloudflare edge cache purged."
    else
        echo "⚠️  Cloudflare purge failed (check CLOUDFLARE_API_TOKEN / CLOUDFLARE_ZONE_ID)."
    fi
else
    echo "ℹ️  Cloudflare purge skipped (CLOUDFLARE_API_TOKEN / CLOUDFLARE_ZONE_ID not set)."
fi

# 7. IndexNow Instant Search Engine Notification
echo "📡 [7/8] Submitting indexable sitemap URLs to IndexNow..."
"$PHP_BIN" artisan seo:indexnow || echo "⚠️  IndexNow ping skipped (non-critical network timeout)."

# 8. Reload PHP-FPM
# Reload every active PHP-FPM pool: the site may be served by a different
# version than the one we ran artisan with, and a stale OPcache would keep
# serving the previous release while the files on disk are already new.
echo "🔄 [8/8] Reloading PHP-FPM service(s)..."
if command -v systemctl &> /dev/null; then
    RELOADED=0
    for svc in $(systemctl list-units --type=service --state=running --no-legend 'php*-fpm.service' 2>/dev/null | awk '{print $1}'); do
        if sudo -n systemctl reload "$svc" 2>/dev/null || systemctl reload "$svc" 2>/dev/null; then
            echo "✅ Reloaded $svc"
            RELOADED=$((RELOADED + 1))
        else
            echo "⚠️  Could not reload $svc (needs sudo) — run: sudo systemctl reload $svc"
        fi
    done
    if [ "$RELOADED" -eq 0 ]; then
        echo "ℹ️  No PHP-FPM service was reloaded. Reload it manually to clear OPcache."
    fi
fi

echo "🎉 Deployment successfully completed! Tool4SaaS is live and optimized."
