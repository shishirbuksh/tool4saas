#!/usr/bin/env node
/**
 * Cloudflare HTML-cache audit for Tool4SaaS.
 *
 * The origin sends `Cache-Control: public, s-maxage=3600` plus a strong ETag.
 * Two Cloudflare behaviours can defeat that:
 *
 *   1. Any HTML-transforming feature (Email Address Obfuscation, Rocket
 *      Loader, HTML minification, Automatic HTTPS Rewrites) rewrites the
 *      response body, so Cloudflare drops ETag/Last-Modified. Conditional
 *      requests can then never return 304 at the edge.
 *   2. Without a Cache Rule for HTML, Cloudflare leaves pages `DYNAMIC` and
 *      every request pays the full origin latency.
 *
 * Audit (read-only):
 *   CF_API_TOKEN=... CF_ZONE_ID=... node deploy/cloudflare-cache.mjs
 *
 * Fix + purge:
 *   CF_API_TOKEN=... CF_ZONE_ID=... node deploy/cloudflare-cache.mjs --apply
 *
 * Purge only (used after a deploy):
 *   CF_API_TOKEN=... CF_ZONE_ID=... node deploy/cloudflare-cache.mjs --purge
 *
 * Token scopes: Zone Read, Zone Settings Edit, Cache Rules Edit, Cache Purge.
 * `--apply` also needs Transform Rules Edit if a response-header rule removes
 * the ETag. Create the token at:
 *   https://dash.cloudflare.com/profile/api-tokens
 */

import { readFileSync } from 'node:fs';

function envValue(key) {
  if (process.env[key]) {
    return process.env[key].trim();
  }
  try {
    const env = readFileSync(new URL('../.env', import.meta.url), 'utf8');
    const match = env.match(new RegExp(`^${key}\\s*=\\s*(.*)$`, 'm'));
    return match ? match[1].trim().replace(/^["']|["']$/g, '') : '';
  } catch {
    return '';
  }
}

const TOKEN = envValue('CF_API_TOKEN') || envValue('CLOUDFLARE_API_TOKEN');
const ZONE = envValue('CF_ZONE_ID') || envValue('CLOUDFLARE_ZONE_ID');
const API_BASE = envValue('CF_API_BASE') || 'https://api.cloudflare.com/client/v4';
const APPLY = process.argv.includes('--apply');
const PURGE = process.argv.includes('--purge');

const CACHE_RULE_DESCRIPTION = 'HTML edge cache (Tool4SaaS)';
const CACHE_RULE_EXPRESSION = [
  '(http.request.method eq "GET")',
  '(not starts_with(http.request.uri.path, "/contact"))',
  '(not starts_with(http.request.uri.path, "/api"))',
  '(not starts_with(http.request.uri.path, "/build/"))',
  '(not starts_with(http.request.uri.path, "/og/"))',
  '(not http.request.uri.path contains ".")',
  '(not http.request.uri.path contains "/cdn-cgi/")',
].join(' and ');

const color = (code) => (text) => (process.stdout.isTTY ? `\x1b[${code}m${text}\x1b[0m` : text);
const bold = color('1');
const green = color('32');
const red = color('31');
const yellow = color('33');
const dim = color('90');

function usage(message) {
  console.error(`${red('✖')} ${message}`);
  console.error('');
  console.error('Usage:');
  console.error('  CF_API_TOKEN=... CF_ZONE_ID=... node deploy/cloudflare-cache.mjs');
  console.error('  CF_API_TOKEN=... CF_ZONE_ID=... node deploy/cloudflare-cache.mjs --apply');
  console.error('  CF_API_TOKEN=... CF_ZONE_ID=... node deploy/cloudflare-cache.mjs --purge');
  process.exit(1);
}

if (!TOKEN) {
  usage('CF_API_TOKEN (or CLOUDFLARE_API_TOKEN) is not set.');
}
if (!ZONE) {
  usage('CF_ZONE_ID (or CLOUDFLARE_ZONE_ID) is not set.');
}

async function api(path, init = {}) {
  const res = await fetch(`${API_BASE}${path}`, {
    ...init,
    headers: {
      Authorization: `Bearer ${TOKEN}`,
      'Content-Type': 'application/json',
      ...(init.headers || {}),
    },
  });

  let payload = {};
  try {
    payload = await res.json();
  } catch {
    // Cloudflare occasionally returns an empty body on 204.
  }

  if (!res.ok || payload.success === false) {
    const detail = (payload.errors || [])
      .map((e) => `[${e.code}] ${e.message}`)
      .join('; ');
    const error = new Error(detail || `HTTP ${res.status}`);
    error.status = res.status;
    error.code = payload.errors?.[0]?.code;
    throw error;
  }

  return payload.result;
}

function explain(error) {
  if (error.code === 10000 || error.status === 403 || error.status === 401) {
    return `${error.message} — check that the API token has Zone Read + Zone Settings Edit + Cache Rules Edit + Cache Purge (and Transform Rules Edit for --apply).`;
  }
  return error.message;
}

async function purgeEverything() {
  await api(`/zones/${ZONE}/purge_cache`, {
    method: 'POST',
    body: JSON.stringify({ purge_everything: true }),
  });
  console.log(`${green('✔')} Cloudflare cache purged (purge_everything).`);
}

async function readSettings() {
  const settings = await api(`/zones/${ZONE}/settings`);
  return new Map(settings.map((setting) => [setting.id, setting.value]));
}

async function getEntrypoint(phase) {
  try {
    return await api(`/zones/${ZONE}/rulesets/phases/${phase}/entrypoint`);
  } catch (error) {
    if (error.status === 404 || error.code === 10010) {
      return null; // Phase has no ruleset yet.
    }
    throw error;
  }
}

async function putEntrypoint(phase, rules) {
  const body = JSON.stringify({ rules });
  try {
    return await api(`/zones/${ZONE}/rulesets/phases/${phase}/entrypoint`, {
      method: 'PUT',
      body,
    });
  } catch (error) {
    if (error.status !== 404 && error.status !== 405) {
      throw error;
    }
    // No entrypoint exists yet: create the phase ruleset explicitly.
    return await api(`/zones/${ZONE}/rulesets`, {
      method: 'POST',
      body: JSON.stringify({ name: 'default', kind: 'zone', phase, rules }),
    });
  }
}

/** Rules fetched from the API carry read-only fields; PUT rejects them. */
function cleanRule(rule) {
  const cleaned = {
    action: rule.action,
    expression: rule.expression,
    description: rule.description,
    enabled: rule.enabled !== false,
  };
  if (rule.action_parameters) {
    cleaned.action_parameters = rule.action_parameters;
  }
  if (rule.ref) {
    cleaned.ref = rule.ref;
  }
  return cleaned;
}

/** A response-header rule that deletes ETag breaks conditional requests. */
function stripsEtag(rule) {
  const headers = rule?.action_parameters?.headers || {};
  return Object.entries(headers).some(([name, spec]) => {
    const operation = String(spec?.operation || '').toLowerCase();
    return name.toLowerCase() === 'etag' && (operation === 'remove' || operation === 'set');
  });
}

function describeHeaders(rule) {
  const headers = rule?.action_parameters?.headers || {};
  return Object.entries(headers)
    .map(([name, spec]) => {
      const operation = spec?.operation || 'set';
      const value = spec?.value === undefined ? '' : `=${JSON.stringify(spec.value)}`;
      return `${operation} ${name}${value}`;
    })
    .join(', ');
}

function show(value) {
  if (typeof value === 'string') {
    return value;
  }
  return JSON.stringify(value);
}

const WATCHED_SETTINGS = [
  ['development_mode', 'Development Mode bypasses the edge cache entirely'],
  ['email_obfuscation', 'Email Address Obfuscation rewrites HTML and drops ETag'],
  ['rocket_loader', 'Rocket Loader rewrites HTML and drops ETag'],
  ['automatic_https_rewrites', 'Automatic HTTPS Rewrites rewrites HTML and drops ETag'],
  ['cache_level', 'Cache level must not be "off"'],
  ['browser_cache_ttl', 'Browser TTL used when no Cache Rule overrides it'],
];

const TRANSFORMING_SETTINGS = ['email_obfuscation', 'rocket_loader', 'automatic_https_rewrites'];

async function main() {
  console.log(bold(`\nCloudflare audit — zone ${ZONE}\n`));

  const settings = await readSettings();

  console.log(bold('Settings'));
  for (const [key, note] of WATCHED_SETTINGS) {
    const value = settings.get(key);
    console.log(`  ${key.padEnd(28)} ${show(value ?? '(unset)').padEnd(10)} ${dim(note)}`);
  }
  const minify = settings.get('minify');
  const minifyHtml = typeof minify === 'object' && minify !== null ? minify.html : minify;
  console.log(`  ${'minify.html'.padEnd(28)} ${show(minifyHtml ?? '(unset)').padEnd(10)} ${dim('HTML minification rewrites HTML and drops ETag')}`);

  const blockers = [];

  if (String(settings.get('development_mode') || 'off') === 'on') {
    blockers.push('Development Mode is on — the edge cache is disabled.');
  }
  for (const key of TRANSFORMING_SETTINGS) {
    if (String(settings.get(key) || 'off') === 'on') {
      blockers.push(`${key} is on — it rewrites HTML and Cloudflare then removes ETag.`);
    }
  }
  if (String(minifyHtml || 'off') === 'on') {
    blockers.push('HTML minification is on — it rewrites HTML and Cloudflare then removes ETag.');
  }

  console.log(bold('\nResponse-header transform rules'));
  let headerRules = [];
  try {
    const entrypoint = await getEntrypoint('http_response_headers_transform');
    headerRules = entrypoint?.rules || [];
  } catch (error) {
    console.log(`  ${yellow('!')} Could not read: ${explain(error)}`);
  }

  if (headerRules.length === 0) {
    console.log(`  ${dim('(none)')}`);
  } else {
    for (const rule of headerRules) {
      const flag = stripsEtag(rule) ? red('  ← removes ETag') : '';
      console.log(`  - ${rule.description || rule.id || '(unnamed)'} → ${rule.action} ${dim(describeHeaders(rule))}${flag}`);
      console.log(`    ${dim(rule.expression || '')}`);
    }
    if (headerRules.some(stripsEtag)) {
      blockers.push('A response-header rule removes ETag — conditional requests cannot return 304.');
    }
  }

  console.log(bold('\nCache rules (http_request_cache_settings)'));
  let cacheEntrypoint = null;
  try {
    cacheEntrypoint = await getEntrypoint('http_request_cache_settings');
  } catch (error) {
    console.log(`  ${yellow('!')} Could not read: ${explain(error)}`);
  }

  const cacheRules = cacheEntrypoint?.rules || [];
  if (cacheRules.length === 0) {
    console.log(`  ${dim('(none)')}`);
  } else {
    for (const rule of cacheRules) {
      const params = rule.action_parameters || {};
      const edge = params.edge_ttl?.mode || 'n/a';
      const browser = params.browser_ttl?.mode || 'n/a';
      console.log(`  - ${rule.description || rule.id || '(unnamed)'} → cache=${params.cache ?? 'n/a'}, edge_ttl=${edge}, browser_ttl=${browser}`);
      console.log(`    ${dim(rule.expression || '')}`);
    }
  }

  const hasHtmlCacheRule = cacheRules.some((rule) => {
    if (rule.action_parameters?.cache !== true) {
      return false;
    }
    const expression = String(rule.expression || '');
    return (
      rule.description === CACHE_RULE_DESCRIPTION ||
      /contains\s+["']\.["']/.test(expression)
    );
  });
  if (!hasHtmlCacheRule) {
    blockers.push('No Cache Rule caches HTML — pages stay DYNAMIC and pay full origin latency.');
  }

  if (blockers.length > 0) {
    console.log(bold('\nBlockers'));
    for (const blocker of blockers) {
      console.log(`  ${red('✖')} ${blocker}`);
    }
  } else {
    console.log(`\n${green('✔')} No blockers detected.`);
  }

  if (PURGE && !APPLY) {
    await purgeEverything();
    return;
  }

  if (!APPLY) {
    if (blockers.length === 0) {
      console.log(bold('\nNothing to fix'));
      console.log('  Verify the edge from here:');
      console.log("  curl -sI https://tool4saas.com/mortgage-calculator | grep -iE 'etag|cf-cache-status|age|cache-control'");
      return;
    }
    console.log(bold('\nNext step'));
    console.log('  Re-run with --apply to turn off the HTML transforms and create the Cache Rule:');
    console.log(dim('    CF_API_TOKEN=... CF_ZONE_ID=... node deploy/cloudflare-cache.mjs --apply'));
    return;
  }

  console.log(bold('\nApplying fixes'));
  const failures = [];
  const attempt = async (label, task) => {
    try {
      await task();
    } catch (error) {
      failures.push(`${label}: ${explain(error)}`);
      console.log(`${yellow('!')} ${label} failed: ${explain(error)}`);
    }
  };

  for (const key of TRANSFORMING_SETTINGS) {
    if (String(settings.get(key) || 'off') !== 'on') {
      continue;
    }
    await attempt(`${key} → off`, async () => {
      await api(`/zones/${ZONE}/settings/${key}`, {
        method: 'PATCH',
        body: JSON.stringify({ value: 'off' }),
      });
      console.log(`${green('✔')} ${key} → off`);
    });
  }

  if (String(minifyHtml || 'off') === 'on') {
    const current = typeof minify === 'object' && minify !== null ? minify : {};
    await attempt('minify.html → off', async () => {
      await api(`/zones/${ZONE}/settings/minify`, {
        method: 'PATCH',
        body: JSON.stringify({ value: { css: current.css || 'off', html: 'off', js: current.js || 'off' } }),
      });
      console.log(`${green('✔')} minify.html → off (css/js unchanged)`);
    });
  }

  if (String(settings.get('development_mode') || 'off') === 'on') {
    await attempt('development_mode → off', async () => {
      await api(`/zones/${ZONE}/settings/development_mode`, {
        method: 'PATCH',
        body: JSON.stringify({ value: 'off' }),
      });
      console.log(`${green('✔')} development_mode → off`);
    });
  }

  const etagKillers = headerRules.filter(stripsEtag);
  if (etagKillers.length > 0) {
    await attempt('remove ETag-stripping response headers', async () => {
      const kept = headerRules.filter((rule) => !stripsEtag(rule)).map(cleanRule);
      await putEntrypoint('http_response_headers_transform', kept);
      console.log(`${green('✔')} Removed ${etagKillers.length} response-header rule(s) that stripped ETag`);
    });
  }

  if (!hasHtmlCacheRule) {
    await attempt('add HTML cache rule', async () => {
      const rule = {
        action: 'set_cache_settings',
        description: CACHE_RULE_DESCRIPTION,
        enabled: true,
        expression: CACHE_RULE_EXPRESSION,
        action_parameters: {
          cache: true,
          edge_ttl: { mode: 'respect_origin' },
          browser_ttl: { mode: 'override_origin', default: 300 },
        },
      };
      await putEntrypoint('http_request_cache_settings', [...cacheRules.map(cleanRule), rule]);
      console.log(`${green('✔')} Added cache rule "${CACHE_RULE_DESCRIPTION}"`);
    });
  }

  await attempt('purge cache', purgeEverything);

  console.log(bold('\nVerify'));
  console.log('  curl -sI https://tool4saas.com/mortgage-calculator | grep -iE \'etag|cf-cache-status|age|cache-control\'');
  console.log('  node deploy/verify-production-deployment.mjs');

  if (failures.length > 0) {
    console.error(`\n${red('✖')} ${failures.length} step(s) need manual attention:`);
    for (const failure of failures) {
      console.error(`  - ${failure}`);
    }
    process.exitCode = 1;
  }
}

main().catch((error) => {
  console.error(`\n${red('✖')} ${explain(error)}`);
  process.exit(1);
});
