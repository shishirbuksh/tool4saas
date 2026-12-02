#!/usr/bin/env node
/**
 * Tool4SaaS — global date/timezone correctness probe.
 *
 * The audience is worldwide, but several tools build their defaults from
 * `new Date().toISOString()` (UTC) and parse `type="date"` values with
 * `new Date('YYYY-MM-DD')` (also UTC). Both are off by one calendar day for
 * every user west of UTC, and "today" is wrong for a few hours a day east of
 * UTC. This probe renders the real pages under different browser timezones and
 * asserts the values a user in that zone should see.
 *
 * Usage:
 *   node deploy/audit-global.mjs
 *   BASE=http://127.0.0.1:8123 node deploy/audit-global.mjs
 */

import { chromium } from 'playwright-core';

const BASE = (process.env.BASE || 'https://tool4saas.com').replace(/\/+$/, '');

const failures = [];
const notes = [];

const D = (y, m, d) => `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;

/** expected date strings, computed by hand so they cannot drift with the runner */
const DAY_MS = 86400000;
const addDays = (iso, days) => new Date(Date.parse(iso + 'T00:00:00Z') + days * DAY_MS).toISOString().slice(0, 10);

async function launch() {
  const attempts = [
    { channel: 'chrome' },
    { channel: 'msedge' },
    { executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' },
    { executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' },
  ];
  let last;
  for (const options of attempts) {
    try {
      return await chromium.launch({ headless: true, args: ['--no-sandbox'], ...options });
    } catch (error) {
      last = error;
    }
  }
  throw last;
}

function check(zone, tool, label, actual, expected) {
  const ok = String(actual).includes(expected);
  if (!ok) failures.push({ zone, tool, label, actual: String(actual).slice(0, 160), expected });
  notes.push(`${ok ? 'PASS' : 'FAIL'}  ${zone.padEnd(20)} ${tool.padEnd(22)} ${label.padEnd(18)} ${String(actual).slice(0, 70)}`);
}

async function alpineData(page, marker) {
  return page.evaluate((needle) => {
    const el = [...document.querySelectorAll('[x-data]')].find((node) => (node.getAttribute('x-data') || '').includes(needle));
    if (!el) return null;
    return window.Alpine.$data(el);
  }, marker);
}

async function run(zone, fixedIso, scenarios) {
  const context = await browser.newContext({ timezoneId: zone, locale: 'en-US', viewport: { width: 1280, height: 900 } });
  const page = await context.newPage();

  if (fixedIso) await page.clock.setFixedTime(new Date(fixedIso));

  for (const scenario of scenarios) {
    await page.goto(`${BASE}${scenario.path}`, { waitUntil: 'domcontentloaded', timeout: 45000 });

    const data = await alpineData(page, scenario.marker);
    if (!data) {
      failures.push({ zone, tool: scenario.tool, label: 'component', actual: 'not found', expected: scenario.marker });
      continue;
    }

    const actual = await page.evaluate(({ marker, expression }) => {
      const el = [...document.querySelectorAll('[x-data]')].find((node) => (node.getAttribute('x-data') || '').includes(marker));
      const data = window.Alpine.$data(el);
      // eslint-disable-next-line no-new-func
      return new Function('d', `with (d) { return (${expression}); }`)(data);
    }, { marker: scenario.marker, expression: scenario.expression });

    check(zone, scenario.tool, scenario.label, actual, scenario.expected);
  }

  await context.close();
}

const browser = await launch();

try {
  // 1. "today" defaults: 22:00 UTC is already tomorrow in Tokyo/Sydney.
  await run('Asia/Tokyo', '2026-12-02T22:00:00Z', [
    { path: '/date-calculator', marker: 'startDate', tool: 'date-calculator', label: 'today default', expression: 'startDate', expected: '2026-12-03' },
    { path: '/invoice-generator', marker: 'invoiceDate', tool: 'invoice-generator', label: 'today default', expression: 'invoiceDate', expected: '2026-12-03' },
  ]);

  // 2. "today" defaults: 04:00 UTC is still yesterday in New York.
  await run('America/New_York', '2026-12-02T04:00:00Z', [
    { path: '/document-generator', marker: 'date', tool: 'document-generator', label: 'today default', expression: 'date', expected: '2026-12-01' },
    { path: '/age-calculator', marker: 'targetDate', tool: 'age-calculator', label: 'today default', expression: 'targetDate', expected: '2026-12-01' },
  ]);

  // 3. Date-only inputs must not shift by a day west of UTC.
  await run('America/New_York', null, [
    {
      path: '/date-calculator',
      marker: 'startDate',
      tool: 'date-calculator',
      label: 'start+d30',
      expected: 'January 1, 2027',
      expression: '(function(){ const d = Alpine.$data([...document.querySelectorAll("[x-data]")].find(n => (n.getAttribute("x-data")||"").includes("startDate"))); d.startDate = "2026-12-02"; d.shiftDays = 30; d.shiftOp = "add"; d.mode = "shift"; return d.shiftedDateString; })()',
    },
    {
      path: '/period-calculator',
      marker: 'lastDate',
      tool: 'period-calculator',
      label: 'next period',
      expected: 'Dec 30, 2026',
      expression: '(function(){ const d = Alpine.$data([...document.querySelectorAll("[x-data]")].find(n => (n.getAttribute("x-data")||"").includes("lastDate"))); d.lastDate = "2026-12-02"; d.cycleDays = 28; return d.nextPeriod; })()',
    },
    {
      path: '/pregnancy-calculator',
      marker: 'lmp',
      tool: 'pregnancy-calculator',
      label: 'due date',
      expected: 'September 8, 2027',
      expression: '(function(){ const d = Alpine.$data([...document.querySelectorAll("[x-data]")].find(n => (n.getAttribute("x-data")||"").includes("lmp"))); d.lmp = "2026-12-02"; return d.dueDate; })()',
    },
  ]);

  // 4. Timezone converter must honour the "Source Timezone" dropdown.
  await run('Europe/Berlin', null, [
    {
      path: '/timezone-converter',
      marker: 'fromTz',
      tool: 'timezone-converter',
      label: 'IST 10:00→London',
      expected: '04:30',
      expression: '(function(){ const d = Alpine.$data([...document.querySelectorAll("[x-data]")].find(n => (n.getAttribute("x-data")||"").includes("fromTz"))); d.dt = "2026-12-02T10:00"; d.fromTz = "Asia/Kolkata"; d.toTz = "Europe/London"; return d.formatCityTime("Europe/London"); })()',
    },
  ]);

  // 5. Day counts must survive a daylight-saving change (US spring forward is
  //    2026-03-08). 2026-02-15 -> 2026-03-20 is exactly 33 calendar days.
  await run('America/New_York', '2026-03-20T16:00:00Z', [
    {
      path: '/pregnancy-calculator',
      marker: 'lmp',
      tool: 'pregnancy-calculator',
      label: 'DST weeks',
      expected: '4w 5d',
      expression: '(function(){ const d = Alpine.$data([...document.querySelectorAll("[x-data]")].find(n => (n.getAttribute("x-data")||"").includes("lmp"))); d.lmp = "2026-02-15"; return d.weeksPregnant; })()',
    },
    {
      path: '/age-calculator',
      marker: 'targetDate',
      tool: 'age-calculator',
      label: 'DST total days',
      expected: '33',
      expression: '(function(){ const d = Alpine.$data([...document.querySelectorAll("[x-data]")].find(n => (n.getAttribute("x-data")||"").includes("targetDate"))); d.birthDate = "2026-02-15"; d.targetDate = "2026-03-20"; d.calculate(); return d.totalDays; })()',
    },
  ]);
} finally {
  await browser.close();
}

console.log('\nGlobal date/time audit — ' + BASE + '\n');
for (const note of notes) console.log('  ' + note);

if (failures.length === 0) {
  console.log('\n✅ All global date/timezone scenarios correct.\n');
  process.exit(0);
}

console.log(`\n✖ ${failures.length} scenario(s) wrong:\n`);
for (const failure of failures) {
  console.log(`  [${failure.zone}] ${failure.tool} — ${failure.label}`);
  console.log(`      got      : ${failure.actual}`);
  console.log(`      expected : ${failure.expected}`);
}
console.log('');
process.exit(1);
