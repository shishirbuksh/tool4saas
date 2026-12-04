import { readFileSync } from 'node:fs';

const TARGET_DOMAIN = (process.env.TARGET_DOMAIN || 'https://tool4saas.com').replace(/\/+$/, '');
const EXPECTED_TOOL_COUNT = process.env.EXPECTED_TOOL_COUNT || '137';
// Ask intermediaries to revalidate. Cloudflare may still serve a cached copy,
// which is exactly what the build-consistency checks below are meant to catch.
const NO_CACHE = { 'Cache-Control': 'no-cache', 'Pragma': 'no-cache' };

function envValue(key) {
  try {
    const env = readFileSync(new URL('../.env', import.meta.url), 'utf8');
    const match = env.match(new RegExp(`^${key}\\s*=\\s*(.*)$`, 'm'));
    return match ? match[1].trim().replace(/^["']|["']$/g, '') : '';
  } catch {
    return '';
  }
}

function expectedBuildAssets() {
  try {
    const manifest = JSON.parse(readFileSync(new URL('../public/build/manifest.json', import.meta.url), 'utf8'));
    return ['resources/js/app.js', 'resources/css/app.css']
      .map((key) => manifest[key]?.file)
      .filter(Boolean);
  } catch {
    return [];
  }
}

console.log('====================================================================');
console.log(' Tool4SaaS Production Post-Deployment Verification Suite');
console.log(` Target Domain: ${TARGET_DOMAIN}`);
console.log('====================================================================\n');

const testResults = [];

function record(name, pass, evidence) {
  testResults.push({ name, status: pass ? 'PASS' : 'FAIL', evidence });
  const badge = pass ? '\x1b[32m[PASS]\x1b[0m' : '\x1b[31m[FAIL]\x1b[0m';
  console.log(`${badge} ${name}: ${evidence}`);
}

const referencedAssets = (html) => [
  ...new Set([...html.matchAll(/\/build\/(assets\/[A-Za-z0-9_.-]+\.(?:js|css|mjs))/g)].map((m) => m[1])),
];

async function run() {
  // 1. Homepage HTTP 200, canonical & SEO verification
  const requiredAssets = expectedBuildAssets();
  let homepageHtml = '';
  let servedByCloudflare = false;

  try {
    const res = await fetch(`${TARGET_DOMAIN}/`, { redirect: 'manual', headers: NO_CACHE });
    const text = await res.text();
    homepageHtml = text;
    servedByCloudflare = Boolean(res.headers.get('cf-ray'));
    const is200 = res.status === 200;
    const hasCanonical = text.includes('rel="canonical"') && text.includes(`href="${TARGET_DOMAIN}/"`);
    const hasHero = text.includes('Tool4SaaS') && text.includes('<h1');
    record('Homepage HTTP 200 & Canonical', is200 && hasCanonical && hasHero, `Status: ${res.status}, Canonical: ${hasCanonical}`);

    // The HTML must reference the exact bundle that is in public/build on this
    // server. A mismatch means the deploy did not land (or a cache is serving
    // the previous release).
    if (requiredAssets.length > 0) {
      const live = referencedAssets(text);
      const missing = requiredAssets.filter((asset) => !live.includes(asset));
      record(
        'Homepage references the deployed Vite build',
        missing.length === 0,
        missing.length
          ? `STALE BUILD — expected ${missing.join(', ')}, HTML has ${live.join(', ') || 'no build refs'}`
          : requiredAssets.join(', ')
      );
    }

    const title = (text.match(/<title>([^<]*)<\/title>/) || [])[1] || '';
    record(
      'Homepage title matches the tool count',
      title.includes(`${EXPECTED_TOOL_COUNT} Free`),
      `Title: "${title}" (expected "${EXPECTED_TOOL_COUNT} Free")`
    );

    record(
      'Consent banner is present',
      text.includes('consentBanner'),
      text.includes('consentBanner') ? 'consentBanner component rendered' : 'consent banner missing — old build'
    );

    const gaId = envValue('GA_ID');
    if (gaId) {
      record(
        'GA4 with Consent Mode is present',
        text.includes('googletagmanager.com/gtag/js') && text.includes(gaId),
        `GA_ID ${gaId}: gtag=${text.includes('googletagmanager.com/gtag/js')}`
      );
    }

    const adsense = envValue('ADSENSE_CLIENT');
    if (adsense) {
      record(
        'AdSense loader is present',
        text.includes('pagead2.googlesyndication.com/pagead/js/adsbygoogle.js') && text.includes(adsense),
        `ADSENSE_CLIENT ${adsense}`
      );
    }
  } catch (e) {
    record('Homepage HTTP 200 & Canonical', false, e.message);
  }

  // 1b. Every asset referenced by the homepage must exist on origin. A 404 here
  // is the clearest proof that the served HTML and public/build disagree.
  if (homepageHtml) {
    for (const asset of referencedAssets(homepageHtml)) {
      try {
        const r = await fetch(`${TARGET_DOMAIN}/build/${asset}`, { method: 'HEAD', headers: NO_CACHE });
        record(`Asset ${asset}`, r.status === 200, `Status: ${r.status}`);
      } catch (e) {
        record(`Asset ${asset}`, false, e.message);
      }
    }
  }

  // 2. Robots.txt, Sitemap.xml, ads.txt verification
  try {
    const [robotsRes, sitemapRes, adsRes] = await Promise.all([
      fetch(`${TARGET_DOMAIN}/robots.txt`, { headers: NO_CACHE }),
      fetch(`${TARGET_DOMAIN}/sitemap.xml`, { headers: NO_CACHE }),
      fetch(`${TARGET_DOMAIN}/ads.txt`, { headers: NO_CACHE }),
    ]);
    const [robotsTxt, sitemapXml, adsTxt] = await Promise.all([
      robotsRes.text(),
      sitemapRes.text(),
      adsRes.text(),
    ]);
    const robotsOk =
      robotsRes.status === 200 &&
      robotsTxt.includes(`Sitemap: ${TARGET_DOMAIN}/sitemap.xml`) &&
      robotsTxt.includes('Disallow: /api\n') &&
      robotsTxt.includes('Disallow: /up') &&
      !robotsTxt.includes('Disallow: /api/');
    const sitemapOk =
      sitemapRes.status === 200 && sitemapXml.includes('<urlset') && sitemapXml.includes(`<loc>${TARGET_DOMAIN}/</loc>`);
    const publisher = envValue('ADSENSE_CLIENT') || 'ca-pub-6310719489589992';
    const adsOk = adsRes.status === 200 && adsTxt.includes(publisher.replace('ca-', ''));
    record(
      'Feeds (robots.txt, sitemap.xml, ads.txt)',
      robotsOk && sitemapOk && adsOk,
      `robots=${robotsRes.status} (api-rule=${robotsTxt.includes('Disallow: /api\n')}, up-rule=${robotsTxt.includes('Disallow: /up')}, old-rule=${robotsTxt.includes('Disallow: /api/')}, cf=${robotsRes.headers.get('cf-cache-status') || 'n/a'}, age=${robotsRes.headers.get('age') || '0'}), sitemap=${sitemapRes.status}, ads=${adsRes.status}`
    );
  } catch (e) {
    record('Feeds Verification', false, e.message);
  }

  // 3. Security Headers Verification
  try {
    const res = await fetch(`${TARGET_DOMAIN}/`, { method: 'HEAD', headers: NO_CACHE });
    const h = res.headers;
    const ctOptions = (h.get('x-content-type-options') || '').toLowerCase();
    const frameOptions = (h.get('x-frame-options') || '').toLowerCase();
    const csp = h.get('content-security-policy') || '';
    const permPolicy = h.get('permissions-policy') || '';
    const hsts = h.get('strict-transport-security') || '';
    const referrer = h.get('referrer-policy') || '';

    record('X-Content-Type-Options', ctOptions.includes('nosniff'), `Actual: "${ctOptions}"`);
    record('X-Frame-Options', frameOptions.includes('sameorigin'), `Actual: "${frameOptions}"`);
    record('Permissions-Policy', permPolicy.includes('microphone=(self)'), `Actual: "${permPolicy}"`);
    record('Content-Security-Policy', csp.length > 0, `CSP Length: ${csp.length} bytes`);

    // Edge + origin must agree on a single value per header. Node joins
    // duplicate headers with ", " which makes duplication easy to detect.
    const duplicated = [
      ['x-content-type-options', ctOptions],
      ['strict-transport-security', hsts.toLowerCase()],
      ['referrer-policy', referrer.toLowerCase()],
      ['x-frame-options', frameOptions.toLowerCase()],
    ].filter(([, value]) => value.includes(','));
    record(
      'No duplicate security headers',
      duplicated.length === 0,
      duplicated.length ? `Duplicated: ${duplicated.map(([name]) => name).join(', ')}` : 'All security headers emitted once'
    );
  } catch (e) {
    record('Security Headers Verification', false, e.message);
  }

  // 4. Legacy Redirects & Preset Query Preservation (Single-Hop 301 / 200)
  const redirects = [
    { path: '/json-tree-viewer', expected: '/json-formatter', status: 301 },
    { path: '/loan-calculator', expected: '/emi-calculator', status: 301 },
    { path: '/image-converter', expected: '/image-format-converter', status: 301 },
    { path: '/es/invoice-generator', expected: '/invoice-generator', status: 301 },
    { path: '/fr/qr-code-generator', expected: '/qr-code-generator', status: 301 },
    { path: '/pdf-split', expected: '/pdf-merge', status: 301 },
    { path: '/utm-builder?source=newsletter&campaign=launch', expected: null, status: 200 },
    { path: '/base64-tool?urlSafe=1&nopadding=1', expected: null, status: 200 },
  ];

  for (const r of redirects) {
    try {
      const res = await fetch(`${TARGET_DOMAIN}${r.path}`, { redirect: 'manual', headers: NO_CACHE });
      const loc = res.headers.get('location') || '';
      const pass = res.status === r.status && (r.expected === null || loc.endsWith(r.expected));
      record(`${r.status} Check ${r.path}`, pass, `Status: ${res.status}${loc ? `, Location: "${loc}"` : ''}`);
    } catch (e) {
      record(`${r.status} Check ${r.path}`, false, e.message);
    }
  }

  // 5. API must never enter a redirect loop (/api <-> /api/)
  for (const apiPath of ['/api', '/api/']) {
    try {
      const res = await fetch(`${TARGET_DOMAIN}${apiPath}`, { redirect: 'manual', headers: NO_CACHE });
      const loc = res.headers.get('location') || '';
      record(
        `API ${apiPath} is not a redirect loop`,
        res.status === 404 && loc === '',
        `Status: ${res.status}${loc ? `, Location: "${loc}"` : ''}`
      );
    } catch (e) {
      record(`API ${apiPath} is not a redirect loop`, false, e.message);
    }
  }

  // 6. Varnish Bypass Verification (/contact + /api/ssl-check)
  try {
    const contactRes = await fetch(`${TARGET_DOMAIN}/contact`, { redirect: 'manual', headers: NO_CACHE });
    const contactOk = contactRes.status === 200 && (contactRes.headers.get('cache-control') || '').includes('no-store');
    record('/contact Varnish Bypass (no-store)', contactOk, `Status: ${contactRes.status}, Cache-Control: "${contactRes.headers.get('cache-control')}"`);
  } catch (e) {
    record('/contact Varnish Bypass', false, e.message);
  }

  // 7. Cache validators. Cloudflare removes ETag/Last-Modified when it
  // re-compresses a response at the edge, so probe the identity
  // representation: a missing ETag there means the origin (or an HTML
  // transform) rewrote the page. Edge caching is checked separately below.
  try {
    const pageRes = await fetch(`${TARGET_DOMAIN}/mortgage-calculator`, {
      redirect: 'manual',
      headers: { ...NO_CACHE, 'Accept-Encoding': 'identity' },
    });
    const body = await pageRes.text();
    const etag = pageRes.headers.get('etag') || '';
    const cfCache = pageRes.headers.get('cf-cache-status') || 'n/a';
    const obfuscated = (body.match(/data-cfemail/g) || []).length;
    const reason = etag
      ? ''
      : `, cf=${cfCache}${obfuscated ? `, Cloudflare rewrote ${obfuscated} email addresses` : ''}`;
    record(
      'HTML carries an ETag',
      pageRes.status === 200 && etag.length > 0,
      `Status: ${pageRes.status}, ETag: ${etag || 'missing'}${reason}`
    );
  } catch (e) {
    record('HTML carries an ETag', false, e.message);
  }

  // 8. The edge cache is only observable when the domain is proxied by
  // Cloudflare. Use a bare path: HandleLegacyRedirects 301s unknown query
  // parameters, and a redirect legitimately reports cf-cache-status: BYPASS.
  if (servedByCloudflare) {
    try {
      const probe = `${TARGET_DOMAIN}/age-calculator`;
      const first = await fetch(probe, { redirect: 'manual' });
      await first.text();
      const second = await fetch(probe, { redirect: 'manual' });
      await second.text();
      const cfCache = second.headers.get('cf-cache-status') || 'n/a';
      const age = Number(second.headers.get('age') || 0);
      const cached = second.status === 200 && (cfCache === 'HIT' || age > 0);
      record(
        'HTML is cached at the edge',
        cached,
        `Status: ${second.status}, cf-cache-status: ${cfCache}, Age: ${age}${cached ? '' : ' — add the Cache Rule (node deploy/cloudflare-cache.mjs --apply)'}`
      );
    } catch (e) {
      record('HTML is cached at the edge', false, e.message);
    }
  }

  const total = testResults.length;
  const passed = testResults.filter((r) => r.status === 'PASS').length;
  console.log('\n====================================================================');
  console.log(` Post-Deployment Verification Summary: ${passed}/${total} Passed`);
  console.log('====================================================================');
  if (passed < total) {
    process.exitCode = 1;
  }
}

run();
