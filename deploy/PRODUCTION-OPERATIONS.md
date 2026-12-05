# Tool4SaaS — Production Operations Runbook

Everything below is intended to be copy-pasteable on the Hostinger / CloudPanel VPS.
`APP_DIR` is the site root reported by CloudPanel (usually
`/home/tool4saas/htdocs/tool4saas.com`).

---

## 1. What is actually running

```bash
sudo systemctl status nginx --no-pager
ps -eo pid,user,etime,cmd --sort=-etime | grep -Ei 'nginx|php-fpm|varnish|node|artisan' | grep -v grep
sudo ss -tlnp | grep -E ':(80|443|6081|8080|9000)\b'
sudo nginx -t
```

## 2. Which code / commit is live

```bash
cd "$APP_DIR"
git rev-parse HEAD
git log -1 --format='%h %ci %s'
git status --short
git remote -v

# Asset fingerprint served vs built
curl -s https://tool4saas.com/ | grep -oE '/build/assets/[A-Za-z0-9_.-]+\.(js|css)'
ls -lt public/build/assets | head
```

Compare `git rev-parse HEAD` with the commit you expect. A mismatch (or dirty
`git status`) means the VPS is running the wrong code.

`public/build` is **generated, not committed**. `npm run build` creates it, and
the deploy does that automatically. A fresh clone has no bundle until it runs,
and `git reset --hard` can no longer leave a `manifest.json` pointing at asset
files the previous build deleted (that state made `@vite` throw, so every Blade
page returned 500).

## 3. Detect stale / orphan files

```bash
# Newest and oldest files served by nginx
find public -type f -printf '%TY-%Tm-%Td %10s %p\n' | sort | head -20

# Anything not modified in 60+ days
find public -type f -mtime +60 -printf '%TY-%Tm-%Td %p\n' | head -50

# Leftovers from previous stacks
ls -la "$APP_DIR" | grep -E '\.next|^out$|^dist$|^build$|\.astro'

# Rebuild in staging and diff the webroot
cp -a "$APP_DIR" /tmp/app-audit
cd /tmp/app-audit && git fetch --all && git reset --hard origin/main
composer install --no-dev --optimize-autoloader && npm ci && npm run build
diff -rq "$APP_DIR/public/build" /tmp/app-audit/public/build | head -50
```

## 4. Deploy

The safe path is `deploy/deploy-from-git.sh`: it fetches, proves HEAD matches
the remote, runs preflight, deploys, purges Varnish and then runs the live
verifier. A failed fetch aborts instead of silently leaving the old release up.

```bash
cd "$APP_DIR"

# Run as the site user. PHP_BIN must be the interpreter the FPM pool runs
# (check section 1); the script uses `sudo -n` only for reload/purge.
PHP_BIN=/usr/bin/php8.5 bash deploy/deploy-from-git.sh "$APP_DIR"
```

Manual equivalent, if you need each step separately:

```bash
cd "$APP_DIR"
git fetch --prune origin main
git reset --hard origin/main
git rev-parse HEAD          # must equal: git rev-parse origin/main

PHP_BIN=/usr/bin/php8.5 bash deploy/preflight.sh
PHP_BIN=/usr/bin/php8.5 bash deploy/cloudpanel-deploy.sh "$APP_DIR"

sudo varnishadm 'ban req.url ~ ^/'
sudo nginx -t && sudo systemctl reload nginx
node deploy/verify-production-deployment.mjs

# Whole-site link crawl: sitemap + every internal link on the homepage.
node deploy/audit-internal-links.mjs

# Headless-Chrome audit: JS exceptions, CSP violations, Alpine boot, 4xx assets.
# Needs Chrome/Edge on the machine running it; uses playwright-core (dev dep).
node deploy/audit-client.mjs

# Global audience audit: renders date/time tools under Tokyo, New York and
# Berlin browser timezones and fails on any off-by-one calendar day.
node deploy/audit-global.mjs

# SEO audit: crawls every sitemap URL and fails on a broken canonical, a
# noindex sitemap entry, a missing/duplicate <h1>, an out-of-range title or
# description, invalid JSON-LD, a non-English lang or a dead og:image.
node deploy/audit-seo.mjs
```

The browser audits need Chrome or Chromium on the machine that runs them. They are
client-side probes, so running them from a normal desktop against the live domain
is the simplest option. To run them on a headless server instead, install
Chromium once:

```bash
sudo npx playwright-core install chromium
sudo npx playwright-core install-deps chromium          # apt packages, once
CHROME_PATH=/usr/bin/chromium node deploy/audit-client.mjs
```

The verification script exits non-zero on any failure, so it is safe to gate a
deployment on it. It now fails when the served HTML references a different
Vite bundle than `public/build/manifest.json`, when the title still shows an
old tool count, when GA4/consent is missing, when `robots.txt` still has
`Disallow: /api/`, or when a referenced asset 404s. `cloudpanel-deploy.sh`
runs `preflight.sh` itself and reloads every running `php*-fpm` service (so a
stale OPcache cannot keep serving the previous release).

### 4.1 "I deployed but the site still shows the old version"

Run the read-only diagnostic. It bypasses Cloudflare, prints the backend
(port 8080) and Varnish (6081) responses, the effective nginx root, running
FPM pools, OPcache timestamps, the build on disk and every other checkout:

```bash
cd "$APP_DIR"
bash deploy/diagnose-live.sh "$APP_DIR"
```

Read it top-down:

| Symptom in the output | Cause | Fix |
| --- | --- | --- |
| Backend title = old, `HEAD` ≠ `origin/main` | The checkout never moved | `git fetch --prune && git reset --hard origin/main` |
| Backend title = old, `public/build` entry missing on disk | Build not deployed | `npm ci && npm run build` |
| Backend title = new, Varnish title = old | Varnish cache | `sudo varnishadm 'ban req.url ~ ^/'` |
| Backend + Varnish new, public old | Cloudflare edge cache | Cloudflare → Caching → Purge Everything |
| Backend title = new, assets 404 | nginx root ≠ checkout path | compare `nginx -T` `root` with `readlink -f "$APP_DIR/public"` |
| `/api` still 301s at 8080 | Old PHP code or stale OPcache | verify HEAD, then `sudo systemctl reload php*-fpm` |

Three caches sit in front of PHP: **OPcache** (cleared by an FPM reload),
**Varnish** (cleared by the ban above) and **Cloudflare** (cleared in the
dashboard). A deploy can land perfectly and still look stale until all three
are cleared.

### 4.2 Cloudflare edge cache and the ETag

The origin sends `Cache-Control: public, max-age=300, s-maxage=3600` plus a
strong `ETag` on every safe 200 HTML response. Two Cloudflare behaviours can
defeat that, and neither is visible in the page source:

| Symptom | Cause | Fix |
| --- | --- | --- |
| `ETag` and `Last-Modified` missing on HTML, present on CSS/JS | Cloudflare rewrote the HTML body (Email Obfuscation, Rocket Loader, HTML minification, Automatic HTTPS Rewrites) | turn those features off |
| `cf-cache-status: DYNAMIC` on HTML | no Cache Rule matches HTML | create the rule below |
| `cf-cache-status: BYPASS` on HTML | a rule/preference explicitly bypasses caching | inspect the rule order |

Anything that rewrites the body makes Cloudflare drop the validators, because
the bytes on the wire no longer match the origin entity. `data-cfemail` in the
HTML is the tell-tale for Email Address Obfuscation. Cloudflare also drops
`ETag` when it re-compresses a response at the edge, so the verifier probes the
identity representation (`Accept-Encoding: identity`); this does not affect edge
caching, which is verified separately.

Audit the zone (read-only), then fix and purge in one step. The script reads
`CLOUDFLARE_API_TOKEN` / `CLOUDFLARE_ZONE_ID` from `.env`, so no exports are
needed:

```bash
cd "$APP_DIR"
node deploy/cloudflare-cache.mjs          # read-only audit
node deploy/cloudflare-cache.mjs --apply  # turn off transforms, add the rule, purge
node deploy/cloudflare-cache.mjs --purge  # purge only (used after a deploy)
```

Token scopes: **Zone Read**, **Zone Settings Edit**, **Cache Rules Edit**,
**Cache Purge** (add **Transform Rules Edit** for `--apply`).

`--apply` turns off the HTML transforms, removes any response-header rule that
deletes `ETag`, adds the `HTML edge cache (Tool4SaaS)` Cache Rule, and purges
the zone. The rule is:

- **Expression:** `GET` and not `/contact`, `/api`, `/build/`, `/og/`, `/cdn-cgi/`, and no `.` in the path
- **Cache eligibility:** eligible (`cache: true`)
- **Edge TTL:** respect origin (`s-maxage=3600`)
- **Browser TTL:** override origin, 300 s

Equivalent dashboard steps: **Caching → Cache Rules → Create rule** with the
same expression, **Speed → Optimization** (Rocket Loader, HTML minification
off), **Security → Settings** (Email Address Obfuscation off) and **SSL/TLS →
Edge Certificates** (Automatic HTTPS Rewrites off). Then **Caching → Purge
Everything**.

Verification (the second request must be a HIT with `Age > 0`):

```bash
curl -sI https://tool4saas.com/mortgage-calculator | grep -iE 'etag|cf-cache-status|age|cache-control'
```

`deploy/verify-production-deployment.mjs` checks both the ETag and the edge
cache, and names Cloudflare rewriting when the ETag is missing.

Store `CLOUDFLARE_API_TOKEN` and `CLOUDFLARE_ZONE_ID` in `.env` so every deploy
purges the edge automatically.

## 5. Required nginx state (CloudPanel)

Apply the per-site patch (backs up the vhost, tests the config, rolls back on
failure, and leaves `/etc/nginx/global_settings` alone for the other sites).
`deploy-from-git.sh` runs it automatically on every deploy; run it by hand
after editing nginx or on a fresh server:

> **Important:** running `deploy/cloudpanel-deploy.sh` directly does **not**
> patch the vhost. Changing anything on CloudPanel's **Varnish Cache** page
> regenerates the vhost and silently restores `include /etc/nginx/global_settings`
> plus the trailing-slash `/api` redirect. After any CloudPanel UI change,
> deploy with `deploy/deploy-from-git.sh` or re-run the patch below, then purge
> Varnish and Cloudflare before verifying.

```bash
cd "$APP_DIR"
sudo bash deploy/patch-cloudpanel-vhost.sh
sudo nginx -t && sudo systemctl reload nginx
```

It does four things to `/etc/nginx/sites-enabled/tool4saas.com.conf`:

- comments out `include /etc/nginx/global_settings;` (that file adds
  `X-Frame-Options`, `X-Content-Type-Options`, `X-XSS-Protection`,
  `X-Permitted-Cross-Domain-Policies` and `Referrer-Policy: same-origin`, which
  duplicate and contradict what Laravel sends)
- comments out any server-level `add_header` for the security headers above
  (Laravel emits all of them)
- adds `location = /api { return 404; }` so `/api` can never be normalised to
  `/api/` and back
- adds Cloudflare `set_real_ip_from` ranges + `real_ip_header CF-Connecting-IP`

Static-asset locations keep their own `add_header`s (they cancel inheritance
and need the transport headers because nginx serves those files without PHP).

- `deploy/cloudpanel-vhost.conf` must remain the reference for the active vhost
  (`/etc/nginx/sites-enabled/tool4saas.com.conf`).

- Cloudflare → Rules → Transform Rules: make sure no rule appends
  `X-Frame-Options`, `Referrer-Policy`, `X-Content-Type-Options` or
  `Strict-Transport-Security`. If the verifier still reports duplicates after
  the origin patch, a Transform Rule is the remaining source.

## 6. Which pages Google and other bots crawl

Real visitor IPs only appear once `real_ip` is configured (section 5).

```bash
LOG=/var/log/nginx/access.log

# Hits per bot
grep -aioE 'googlebot|googlebot-image|mediapartners-google|bingbot|gptbot|oai-searchbot|perplexitybot|claudebot|ccbot|applebot|yandexbot' "$LOG" \
  | sort | uniq -c | sort -rn

# What Googlebot requested
grep -ai 'googlebot' "$LOG" | awk '{print $7}' | sort | uniq -c | sort -rn | head -50

# Status codes Googlebot received (404/5xx are the ones to fix)
grep -ai 'googlebot' "$LOG" | awk '{print $9}' | sort | uniq -c | sort -rn

# Googlebot hits per day
grep -ai 'googlebot' "$LOG" | awk '{print $4}' | cut -d: -f1 | sort | uniq -c

# URLs returning 404 to any crawler
grep -aiE 'bot|crawler|spider' "$LOG" | awk '$9==404 {print $7}' | sort | uniq -c | sort -rn | head

# Live tail
sudo tail -f "$LOG" | grep -aiE 'googlebot|bingbot|perplexitybot|gptbot'
```

Cross-check without logs:

- **Search Console** → Settings → Crawl stats; URL Inspection → Test live URL.
- **Bing Webmaster Tools** → Crawl information.
- **Cloudflare** → Analytics → Bots (or Logpush to R2).

Confirm bots receive the same HTML as users (no cloaking):

```bash
curl -s -A 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' \
  https://tool4saas.com/json-formatter | sha256sum
curl -s https://tool4saas.com/json-formatter | sha256sum
```

## 7. Post-deploy smoke checks

```bash
for u in / /robots.txt /sitemap.xml /ads.txt /llms.txt /json-formatter /api /api/ /pdf-split /nope-404; do
  printf '%-18s ' "$u"
  curl -s -o /dev/null -w '%{http_code} %{time_total}s %{size_download}B\n' "https://tool4saas.com$u"
done

# Headers: each security header must appear exactly once
curl -sI https://tool4saas.com/ | grep -iE 'content-security|referrer-policy|x-content-type|strict-transport|x-frame|permissions-policy'
```

Expected: `/api` and `/api/` → `404` (no `Location`), `/pdf-split` → `301`
`/pdf-merge`, sitemap URLs all `200`.
