#!/usr/bin/env node
/**
 * Tool4SaaS — client-side audit (console, CSP, Alpine, assets, contact form)
 *
 * Loads the real pages in headless Chrome and fails on:
 *   - uncaught JavaScript exceptions (`pageerror`)
 *   - console errors / Content-Security-Policy violations from our own origin
 *   - same-origin requests that return 4xx/5xx (missing assets, 404 endpoints)
 *   - Alpine.js failing to initialise or an `[x-data]` block never booting
 *   - the contact form losing its CSRF token or the POST not reaching Laravel
 *
 * Usage:
 *   node deploy/audit-client.mjs                          # production
 *   AUDIT_BASE=http://127.0.0.1:8123 node deploy/audit-client.mjs
 *
 * Requires `playwright-core` and a locally installed Chrome/Edge. No browser
 * download: it uses the system browser via `channel`.
 */

import { launchBrowser } from './lib/browser.mjs';

const BASE = (process.env.AUDIT_BASE || 'https://tool4saas.com').replace(/\/+$/, '');
const ORIGIN = new URL(BASE).origin;

/** Tool pages that exercise the heaviest Alpine/CSP surface. */
const PAGES = [
  '/',
  '/json-formatter',
  '/emi-calculator',
  '/qr-code-generator',
  '/base64-tool',
  '/password-generator',
  '/image-compressor',
  '/word-counter',
  '/utm-builder',
  '/currency-converter',
  '/category/developer',
  '/blog',
  '/contact',
];

/** Optional text typed into the first visible input/textarea on each page. */
const SAMPLE_INPUT = {
  '/json-formatter': '{"hello":"world","count":2}',
  '/base64-tool': 'tool4saas audit',
  '/word-counter': 'The quick brown fox jumps over the lazy dog.',
  '/utm-builder': 'https://tool4saas.com/',
};

/** Calculators whose results must follow the currency picker. */
const CURRENCY_PAGES = [
  '/emi-calculator',
  '/mortgage-calculator',
  '/auto-loan-calculator',
  '/debt-payoff-calculator',
  '/retirement-calculator',
  '/home-affordability-calculator',
];

const failures = [];
const notes = [];

function fail(page, kind, message) {
  failures.push({ page, kind, message });
}

function looksLikeThirdParty(text) {
  return /googlesyndication|doubleclick|googletagmanager|google-analytics|cloudflareinsights|fonts\.googleapis|adsbygoogle/i.test(
    text,
  );
}

async function launch() {
  return launchBrowser();
}

async function auditPage(page, path) {
  const cspViolations = [];
  const consoleErrors = [];

  await page.addInitScript(() => {
    window.__cspViolations = [];
    document.addEventListener('securitypolicyviolation', (event) => {
      window.__cspViolations.push({
        directive: event.violatedDirective,
        blocked: event.blockedURI,
        sample: (event.sample || '').slice(0, 120),
      });
    });
  });

  page.on('pageerror', (error) => fail(path, 'pageerror', error.message));
  page.on('console', (message) => {
    const text = message.text();
    if (message.type() === 'error' && !looksLikeThirdParty(text)) {
      consoleErrors.push(text);
    }
  });
  page.on('response', (response) => {
    if (!response.url().startsWith(ORIGIN)) return;
    const status = response.status();
    if (status >= 400) {
      fail(path, 'http', `${status} ${response.url().replace(ORIGIN, '')}`);
    }
  });

  const response = await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle', timeout: 45000 });
  if (!response || response.status() !== 200) {
    fail(path, 'page', `document returned ${response ? response.status() : 'no response'}`);
    return;
  }

  // Alpine must be loaded and every [x-data] block must have initialised.
  const alpine = await page.evaluate(() => {
    const blocks = [...document.querySelectorAll('[x-data]')];
    return {
      loaded: typeof window.Alpine !== 'undefined',
      blocks: blocks.length,
      uninitialised: blocks.filter((block) => !block.__x && !block._x_dataStack).length,
    };
  });
  if (alpine.blocks > 0 && !alpine.loaded) {
    fail(path, 'alpine', `${alpine.blocks} [x-data] block(s) but window.Alpine is undefined`);
  }
  if (alpine.uninitialised > 0) {
    fail(path, 'alpine', `${alpine.uninitialised}/${alpine.blocks} [x-data] block(s) never initialised`);
  }

  // Type into the first usable control and confirm the page survives it.
  const sample = SAMPLE_INPUT[path];
  if (sample) {
    const input = page.locator('textarea:visible, input[type="text"]:visible, input[type="url"]:visible').first();
    if ((await input.count()) > 0) {
      await input.fill(sample);
      await page.waitForTimeout(400);
      const buttons = page.locator('button:visible');
      if ((await buttons.count()) > 0) {
        await buttons.first().click({ timeout: 5000 }).catch(() => {});
        await page.waitForTimeout(400);
      }
    }
  }

  cspViolations.push(...(await page.evaluate(() => window.__cspViolations || [])));
  for (const violation of cspViolations) {
    if (looksLikeThirdParty(violation.blocked)) continue;
    fail(path, 'csp', `${violation.directive} blocked ${violation.blocked || '(inline)'}`);
  }
  for (const error of consoleErrors) {
    fail(path, 'console', error.slice(0, 220));
  }

  notes.push(`${path.padEnd(24)} alpine=${alpine.loaded ? 'yes' : 'no'} blocks=${alpine.blocks} csp=${cspViolations.length}`);
}

async function auditContact(page) {
  await page.goto(`${BASE}/contact`, { waitUntil: 'networkidle', timeout: 45000 });

  // htmx is lazily imported only on pages with hx-* attributes.
  const htmx = await page.evaluate(() => typeof window.htmx !== 'undefined');
  if (!htmx) {
    fail('/contact', 'htmx', 'htmx did not load on a page that uses hx-post');
  }

  const token = await page.evaluate(() => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    const input = document.querySelector('input[name="_token"]');
    return meta?.content || input?.value || null;
  });
  if (!token) {
    fail('/contact', 'csrf', 'no CSRF token in meta tag or hidden input');
    return;
  }

  // Inline validation: a value the browser accepts but Laravel rejects must
  // swap errors into the form without a navigation, and must not drop what the
  // visitor already typed. A 120-character name trips the max:100 rule while
  // still passing native HTML validation, so htmx actually issues the request.
  // This only exercises the error branch, so nothing is written to the log.
  const longName = 'A'.repeat(120);
  await page.fill('#contact-name', longName);
  await page.fill('#contact-email', 'audit@example.com');
  await page.fill('#contact-message', 'Inline validation probe.');
  await page.click('#contact-form form button[type="submit"]');

  try {
    await page.waitForSelector('#contact-form .alert-error', { timeout: 10000 });
  } catch {
    fail('/contact', 'htmx', 'no inline validation error after an invalid htmx submit');
  }

  const nameAfter = await page.inputValue('#contact-name').catch(() => null);
  if (nameAfter !== longName) {
    fail('/contact', 'htmx', `typed value lost after inline validation (got ${JSON.stringify(nameAfter?.slice(0, 20))})`);
  }
  if (!page.url().endsWith('/contact')) {
    fail('/contact', 'htmx', `navigated away instead of swapping (${page.url()})`);
  }

  // Real POST with the real token but empty fields: must reach Laravel and come
  // back as a 422 validation response (proves CSRF + session + Varnish bypass).
  const result = await page.evaluate(async () => {
    const body = new URLSearchParams({ _token: document.querySelector('meta[name="csrf-token"]')?.content || '' });
    const response = await fetch('/contact', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'text/html' },
      body,
      redirect: 'manual',
    });
    return { status: response.status, location: response.headers.get('location'), type: response.type };
  });

  if (result.status !== 422 && result.status !== 302 && result.type !== 'opaqueredirect') {
    fail('/contact', 'post', `expected 422 (validation) or 302, got ${result.status} (${result.type})`);
  }
  notes.push(`/contact POST           status=${result.type === 'opaqueredirect' ? 302 : result.status} csrf=present htmx=${htmx ? 'yes' : 'no'}`);
}

async function auditCurrency(page, path) {
  // A shared link must preselect the currency, so ?currency= has to survive the
  // init() validation instead of silently falling back to the default.
  await page.goto(`${BASE}${path}?currency=${encodeURIComponent('₹')}`, { waitUntil: 'networkidle', timeout: 45000 });

  const preselected = await page.evaluate(() => {
    const select = document.querySelector('select[x-model="currencySymbol"]');
    return select ? select.value : null;
  });
  if (preselected === null) {
    fail(path, 'currency', 'currency select missing');
    return;
  }
  if (preselected !== '₹') {
    fail(path, 'currency', `?currency=₹ ignored (select shows ${JSON.stringify(preselected)})`);
  }

  // Switching the control must re-render every amount, not just the picker.
  await page.evaluate(() => {
    const select = document.querySelector('select[x-model="currencySymbol"]');
    select.value = '¥';
    select.dispatchEvent(new Event('change', { bubbles: true }));
  });

  const switched = await page
    .waitForFunction(
      () => [...document.querySelectorAll('[x-text="currencySymbol"]')].some((el) => el.textContent.trim() === '¥'),
      null,
      { timeout: 4000 },
    )
    .then(() => true)
    .catch(() => false);

  if (!switched) {
    fail(path, 'currency', 'selecting ¥ did not update the displayed amounts');
    return;
  }

  notes.push(`${path} currency ok (deep link + live switch)`);
}

async function main() {
  console.log(`\nClient-side audit — ${BASE}\n`);
  const browser = await launch();
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });

  try {
    for (const path of PAGES) {
      const page = await context.newPage();
      try {
        await auditPage(page, path);
      } catch (error) {
        fail(path, 'navigation', error.message);
      } finally {
        await page.close();
      }
    }

    const contactPage = await context.newPage();
    try {
      await auditContact(contactPage);
    } catch (error) {
      fail('/contact', 'post', error.message);
    } finally {
      await contactPage.close();
    }

    for (const path of CURRENCY_PAGES) {
      const page = await context.newPage();
      try {
        await auditCurrency(page, path);
      } catch (error) {
        fail(path, 'currency', error.message);
      } finally {
        await page.close();
      }
    }
  } finally {
    await browser.close();
  }

  console.log(notes.join('\n'));

  if (failures.length === 0) {
    console.log(`\n✅ ${PAGES.length} pages + ${CURRENCY_PAGES.length} currency pickers: no JS exceptions, CSP violations, 4xx assets or Alpine failures.\n`);
    return;
  }

  console.log(`\n✖ ${failures.length} issue(s):\n`);
  for (const failure of failures) {
    console.log(`  [${failure.kind}] ${failure.page}\n      ${failure.message}`);
  }
  console.log('');
  process.exit(1);
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
