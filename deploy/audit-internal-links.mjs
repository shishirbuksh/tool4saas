#!/usr/bin/env node
/**
 * Tool4SaaS — internal link crawler
 *
 * Seeds from `sitemap.xml` plus every internal link on the homepage, then
 * requests each unique URL and reports anything that is not a final HTTP 200.
 *
 * Exists because a sitemap can be perfect while the header, footer or a tool
 * page still links to a route that 404s. Run it before every deploy:
 *
 *   node deploy/audit-internal-links.mjs
 *   AUDIT_BASE=http://127.0.0.1:8000 node deploy/audit-internal-links.mjs
 *
 * Exit code 1 when any checked URL ends on a 4xx/5xx.
 */

const BASE = (process.env.AUDIT_BASE || 'https://tool4saas.com').replace(/\/+$/, '');
const CONCURRENCY = Number(process.env.AUDIT_CONCURRENCY || 8);
const TIMEOUT_MS = Number(process.env.AUDIT_TIMEOUT_MS || 20000);

/** Paths that must never 404 because they are common guesses / legacy hand-offs. */
const EXTRA_PATHS = ['/tools', '/tools/', '/index.php', '/json-formatter/'];

const seen = new Map(); // url -> { source }
const results = [];

function normalise(raw, base = BASE) {
  try {
    const url = new URL(raw, base);
    if (url.origin !== new URL(BASE).origin) return null;
    url.hash = '';
    return url.toString();
  } catch {
    return null;
  }
}

function add(raw, source) {
  const url = normalise(raw);
  if (!url) return null;
  if (!seen.has(url)) seen.set(url, source);
  return url;
}

async function fetchText(url) {
  const res = await fetch(url, {
    redirect: 'follow',
    headers: { 'User-Agent': 'Tool4SaaS-LinkAudit/1.0', 'Cache-Control': 'no-cache' },
    signal: AbortSignal.timeout(TIMEOUT_MS),
  });
  const body = await res.text();
  return { res, body };
}

function extractLinks(html, sourceUrl) {
  const urls = [];
  for (const m of html.matchAll(/<a\b[^>]*\bhref\s*=\s*["']([^"']+)["']/gi)) {
    const href = m[1].trim();
    if (!href || href.startsWith('#') || /^(mailto|tel|javascript|data):/i.test(href)) continue;
    const abs = add(href, sourceUrl);
    if (abs) urls.push(abs);
  }
  for (const m of html.matchAll(/<loc>([^<]+)<\/loc>/g)) {
    const abs = add(m[1].trim(), sourceUrl);
    if (abs) urls.push(abs);
  }
  return urls;
}

async function pool(items, worker) {
  let index = 0;
  const runners = Array.from({ length: Math.min(CONCURRENCY, items.length) }, async () => {
    while (index < items.length) {
      const current = items[index++];
      await worker(current);
    }
  });
  await Promise.all(runners);
}

async function main() {
  console.log(`\nInternal link audit — ${BASE}\n`);

  // 1. Seeds: sitemap + homepage + required extras.
  let sitemapCount = 0;
  try {
    const { body } = await fetchText(`${BASE}/sitemap.xml`);
    const locs = [...body.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1].trim());
    sitemapCount = locs.length;
    for (const loc of locs) add(loc, 'sitemap.xml');
  } catch (error) {
    console.error(`✖ Could not read sitemap.xml: ${error.message}`);
    process.exit(1);
  }

  let homepageLinks = 0;
  try {
    const { body } = await fetchText(`${BASE}/`);
    homepageLinks = extractLinks(body, '/').length;
  } catch (error) {
    console.error(`✖ Could not read homepage: ${error.message}`);
    process.exit(1);
  }

  for (const path of EXTRA_PATHS) add(`${BASE}${path}`, 'required-path');

  const queue = [...seen.keys()];
  console.log(`Sitemap URLs   : ${sitemapCount}`);
  console.log(`Homepage links : ${homepageLinks}`);
  console.log(`Checking       : ${queue.length} unique URLs\n`);

  // 2. Request everything.
  await pool(queue, async (url) => {
    const source = seen.get(url);
    try {
      const res = await fetch(url, {
        redirect: 'follow',
        headers: { 'User-Agent': 'Tool4SaaS-LinkAudit/1.0', 'Cache-Control': 'no-cache' },
        signal: AbortSignal.timeout(TIMEOUT_MS),
      });
      // Drain the body so sockets are released.
      await res.arrayBuffer();
      results.push({ url, status: res.status, finalUrl: res.url, source });
    } catch (error) {
      results.push({ url, status: 0, error: error.message, source });
    }
  });

  // 3. Report.
  const failures = results.filter((r) => r.status !== 200);
  const byStatus = {};
  for (const r of results) byStatus[r.status] = (byStatus[r.status] || 0) + 1;

  console.log('Status breakdown:');
  for (const [status, count] of Object.entries(byStatus).sort((a, b) => a[0] - b[0])) {
    console.log(`  ${status.padStart(3)} → ${count}`);
  }

  if (failures.length === 0) {
    console.log(`\n✅ All ${results.length} internal URLs return 200.\n`);
    return;
  }

  console.log(`\n✖ ${failures.length} URL(s) did not return 200:\n`);
  for (const f of failures.sort((a, b) => String(a.url).localeCompare(String(b.url)))) {
    const detail = f.status === 0 ? `ERR ${f.error}` : `${f.status} → ${f.finalUrl}`;
    console.log(`  ${f.url}\n      ${detail}\n      linked from: ${f.source}`);
  }
  console.log('');
  process.exit(1);
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
