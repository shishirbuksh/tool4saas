#!/usr/bin/env node
/**
 * Tool4SaaS — SEO audit for every indexable URL in the sitemap.
 *
 * Checks the things Google actually uses to decide what a page is:
 *   - HTTP 200 (a sitemap entry that 404s or redirects is wasted crawl budget)
 *   - a self-referencing canonical
 *   - an indexable robots directive (a sitemap URL must never be noindex)
 *   - exactly one <h1>
 *   - a title and description in a length Google will not truncate
 *   - a parseable JSON-LD block
 *   - lang="en" and an absolute og:image that resolves
 *   - no two pages sharing a title or description
 *
 * Usage:
 *   node deploy/audit-seo.mjs                              # production
 *   BASE=http://127.0.0.1:8131 node deploy/audit-seo.mjs    # local
 *   BASE=... LIMIT=40 node deploy/audit-seo.mjs             # quick pass
 */

const BASE = (process.env.BASE || 'https://tool4saas.com').replace(/\/+$/, '');
const LIMIT = Number(process.env.LIMIT || 0);
const CONCURRENCY = Number(process.env.CONCURRENCY || 6);

const failures = [];
const warnings = [];

function fail(url, check, detail) {
  failures.push({ url, check, detail });
}

function warn(url, check, detail) {
  warnings.push({ url, check, detail });
}

const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", '#39': "'", nbsp: ' ' };

function decode(text) {
  return String(text).replace(/&(#x?[0-9a-f]+|[a-z]+);/gi, (match, code) => {
    const key = code.toLowerCase();
    if (key.startsWith('#x')) return String.fromCodePoint(parseInt(key.slice(2), 16));
    if (key.startsWith('#')) return String.fromCodePoint(parseInt(key.slice(1), 10));
    return ENTITIES[key] ?? match;
  });
}

function attr(tag, name) {
  const match = new RegExp(`${name}\\s*=\\s*"([^"]*)"`, 'i').exec(tag);
  return match ? decode(match[1]) : null;
}

async function fetchText(url, init) {
  const response = await fetch(url, { redirect: 'manual', ...init });
  const body = response.status >= 300 && response.status < 400 ? '' : await response.text();
  return { status: response.status, location: response.headers.get('location'), body };
}

async function sitemapUrls() {
  const { status, body } = await fetchText(`${BASE}/sitemap.xml`);
  if (status !== 200) throw new Error(`sitemap.xml returned ${status}`);

  const urls = [...body.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => decode(m[1]).trim());

  // Sitemap indexes point at child sitemaps.
  if (body.includes('<sitemapindex')) {
    const children = [...new Set(urls)];
    const nested = [];
    for (const child of children) {
      const page = await fetchText(child);
      nested.push(...[...page.body.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => decode(m[1]).trim()));
    }
    return [...new Set(nested)];
  }

  return [...new Set(urls)];
}

async function auditPage(url) {
  const { status, location, body } = await fetchText(url);

  if (status !== 200) {
    fail(url, 'status', `${status}${location ? ` -> ${location}` : ''}`);
    return null;
  }

  const head = body.slice(0, body.indexOf('</head>') + 7);

  const titleMatch = /<title[^>]*>([\s\S]*?)<\/title>/i.exec(head);
  const title = titleMatch ? decode(titleMatch[1]).trim() : '';

  const descTag = /<meta[^>]+name="description"[^>]*>/i.exec(head);
  const description = descTag ? (attr(descTag[0], 'content') ?? '').trim() : '';

  const canonicalTag = /<link[^>]+rel="canonical"[^>]*>/i.exec(head);
  const canonical = canonicalTag ? attr(canonicalTag[0], 'href') : null;

  const robotsTag = /<meta[^>]+name="robots"[^>]*>/i.exec(head);
  const robots = robotsTag ? (attr(robotsTag[0], 'content') ?? '') : '';

  const ogImageTag = /<meta[^>]+property="og:image"[^>]*>/i.exec(head);
  const ogImage = ogImageTag ? attr(ogImageTag[0], 'content') : null;

  const htmlTag = /<html[^>]*>/i.exec(body);
  const lang = htmlTag ? attr(htmlTag[0], 'lang') : null;

  const h1Count = (body.match(/<h1[\s>]/gi) || []).length;

  const jsonLdBlocks = [...body.matchAll(/<script[^>]+type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/gi)];

  // Title: Google renders about 600px, which is roughly 70 average characters.
  // Anything longer loses its tail; the brand suffix is the part to sacrifice.
  if (title.length < 20) fail(url, 'title', `too short (${title.length}): "${title}"`);
  else if (title.length > 70) warn(url, 'title', `${title.length} chars, will truncate: "${title}"`);

  // Description: Google shows roughly 155-160 characters.
  if (description.length < 70) fail(url, 'description', `too short (${description.length}): "${description}"`);
  else if (description.length > 165) warn(url, 'description', `${description.length} chars, will truncate`);

  if (canonical === null) {
    fail(url, 'canonical', 'missing');
  } else if (canonical.replace(/\/$/, '') !== url.replace(/\/$/, '')) {
    fail(url, 'canonical', `points at ${canonical}`);
  }

  if (/noindex/i.test(robots)) fail(url, 'robots', `sitemap URL is noindex (${robots})`);

  if (h1Count !== 1) fail(url, 'h1', `${h1Count} <h1> elements`);

  if ((lang ?? '').toLowerCase() !== 'en') fail(url, 'lang', `lang="${lang ?? ''}"`);

  if (ogImage === null) {
    fail(url, 'og:image', 'missing');
  } else if (!/^https?:\/\//i.test(ogImage)) {
    fail(url, 'og:image', `not absolute: ${ogImage}`);
  } else if (ogImage.startsWith(BASE)) {
    const head = await fetch(ogImage, { method: 'HEAD' });
    if (head.status !== 200) fail(url, 'og:image', `${head.status} ${ogImage}`);
  }

  if (jsonLdBlocks.length === 0) {
    fail(url, 'json-ld', 'no structured data');
  } else {
    const definedIds = new Map();
    const parsedBlocks = [];
    const walkNodes = (node, visitor) => {
      if (!node || typeof node !== 'object') return;
      if (Array.isArray(node)) { node.forEach((n) => walkNodes(n, visitor)); return; }
      if (node['@graph']) { node['@graph'].forEach((n) => walkNodes(n, visitor)); return; }
      if (node['@type']) visitor(node);
      for (const v of Object.values(node)) {
        if (v && typeof v === 'object') walkNodes(v, visitor);
      }
    };
    const isIdRef = (v) => v && typeof v === 'object' && !Array.isArray(v) && Object.keys(v).length <= 2 && typeof v['@id'] === 'string' && !v['@type'];

    for (const block of jsonLdBlocks) {
      try {
        const parsed = JSON.parse(block[1]);
        if (!parsed || typeof parsed !== 'object') throw new Error('not an object');
        if (parsed['@context'] !== 'https://schema.org') {
          fail(url, 'json-ld', `non-canonical @context: ${parsed['@context'] ?? 'missing'}`);
        }
        parsedBlocks.push(parsed);
        walkNodes(parsed, (n) => {
          if (n['@id']) definedIds.set(n['@id'], n);
        });
      } catch (error) {
        fail(url, 'json-ld', `invalid JSON: ${String(error.message).slice(0, 80)}`);
      }
    }

    for (const parsed of parsedBlocks) {
      walkNodes(parsed, (n) => {
        for (const [k, v] of Object.entries(n)) {
          const vals = Array.isArray(v) ? v : [v];
          for (const item of vals) {
            if (isIdRef(item) && !definedIds.has(item['@id'])) {
              fail(url, 'json-ld', `${n['@type']} "${k}" references undefined @id ${item['@id']}`);
            }
          }
        }
      });
    }
  }

  return { url, title, description };
}

async function pool(items, size, worker) {
  const results = [];
  let index = 0;

  const runners = Array.from({ length: Math.min(size, items.length) }, async () => {
    while (index < items.length) {
      const current = index++;
      results[current] = await worker(items[current], current);
    }
  });

  await Promise.all(runners);
  return results;
}

const urls = await sitemapUrls();
const targets = (LIMIT > 0 ? urls.slice(0, LIMIT) : urls)
  // The sitemap advertises absolute production URLs; when auditing a local
  // server the host has to be rewritten or every check silently hits live.
  .map((url) => url.replace(/^https?:\/\/[^/]+/i, BASE));

console.log(`\nSEO audit — ${BASE}`);
console.log(`Sitemap URLs: ${urls.length}${LIMIT > 0 ? ` (checking first ${targets.length})` : ''}\n`);

const pages = (await pool(targets, CONCURRENCY, async (url, i) => {
  try {
    const result = await auditPage(url);
    if ((i + 1) % 25 === 0) process.stdout.write(`  checked ${i + 1}/${targets.length}\n`);
    return result;
  } catch (error) {
    fail(url, 'fetch', String(error.message).slice(0, 120));
    return null;
  }
})).filter(Boolean);

// Duplicate titles/descriptions dilute the site's own relevance signals.
const seen = { title: new Map(), description: new Map() };
for (const page of pages) {
  for (const field of ['title', 'description']) {
    const value = page[field];
    if (!value) continue;
    const key = value.toLowerCase();
    if (!seen[field].has(key)) seen[field].set(key, []);
    seen[field].get(key).push(page.url);
  }
}
for (const field of ['title', 'description']) {
  for (const [value, list] of seen[field]) {
    if (list.length > 1) {
      fail(list[0], `duplicate ${field}`, `${list.length} pages share "${value.slice(0, 70)}" — e.g. ${list.slice(1, 3).join(', ')}`);
    }
  }
}

if (failures.length === 0 && warnings.length === 0) {
  console.log(`\n✅ ${pages.length} pages: canonical, robots, h1, title/description length, JSON-LD, lang, og:image all correct.\n`);
  process.exit(0);
}

if (failures.length > 0) {
  console.log(`\n✖ ${failures.length} blocking issue(s):\n`);
  for (const item of failures) {
    console.log(`  [${item.check}] ${item.url.replace(BASE, '') || '/'}`);
    console.log(`      ${item.detail}`);
  }
}

if (warnings.length > 0) {
  console.log(`\n! ${warnings.length} warning(s):\n`);
  for (const item of warnings.slice(0, 40)) {
    console.log(`  [${item.check}] ${item.url.replace(BASE, '') || '/'}`);
    console.log(`      ${item.detail}`);
  }
  if (warnings.length > 40) console.log(`  … and ${warnings.length - 40} more`);
}

console.log('');
process.exit(failures.length > 0 ? 1 : 0);
