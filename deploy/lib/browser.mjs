/**
 * Browser resolution shared by the headless audits.
 *
 * The audits were written on Windows and only knew `channel: 'chrome'` plus two
 * hardcoded `C:/...` paths, so `node deploy/audit-global.mjs` died on the Linux
 * VPS with "executable doesn't exist at C:/Program Files (x86)/.../msedge.exe".
 * A verification suite that cannot run where the site is hosted is worthless, so
 * resolve the browser once, here, and fail with instructions instead of a stack
 * trace.
 */

import { existsSync } from 'node:fs';
import { chromium } from 'playwright-core';

const LINUX_PATHS = [
  '/usr/bin/google-chrome-stable',
  '/usr/bin/google-chrome',
  '/usr/bin/chromium',
  '/usr/bin/chromium-browser',
  '/snap/bin/chromium',
  '/usr/lib/chromium/chromium',
];

const MAC_PATHS = [
  '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
  '/Applications/Chromium.app/Contents/MacOS/Chromium',
  '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge',
];

const WINDOWS_PATHS = [
  'C:/Program Files/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
];

export const INSTALL_HINT = [
  'No Chrome/Chromium found, so the browser audit cannot run.',
  '',
  'The audits are client-side probes: it is usually simplest to run them from a',
  'normal desktop against the live domain. To run them on this server instead,',
  'install Chromium once:',
  '',
  '  sudo npx playwright-core install chromium',
  '  sudo npx playwright-core install-deps chromium   # apt packages, once',
  '',
  'or point at a browser that is already installed:',
  '',
  '  CHROME_PATH=/usr/bin/chromium node deploy/audit-client.mjs',
].join('\n');

/** Absolute path of a downloaded Playwright browser, if one exists. */
function bundledChromium() {
  try {
    const path = chromium.executablePath();
    return path && existsSync(path) ? path : null;
  } catch {
    return null;
  }
}

/** @returns {Promise<import('playwright-core').Browser>} */
export async function launchBrowser() {
  const explicit = process.env.CHROME_PATH || process.env.PUPPETEER_EXECUTABLE_PATH;
  const candidates = [];

  if (explicit) candidates.push({ executablePath: explicit });

  const bundled = bundledChromium();
  if (bundled) candidates.push({ executablePath: bundled });

  for (const path of [...LINUX_PATHS, ...MAC_PATHS, ...WINDOWS_PATHS]) {
    if (existsSync(path)) candidates.push({ executablePath: path });
  }

  // Last resort: let Playwright find a registered Chrome/Edge channel.
  candidates.push({ channel: 'chrome' }, { channel: 'msedge' });

  const errors = [];
  for (const options of candidates) {
    try {
      return await chromium.launch({ headless: true, args: ['--no-sandbox', '--disable-dev-shm-usage'], ...options });
    } catch (error) {
      errors.push(String(error.message || error).split('\n')[0]);
    }
  }

  throw new Error(`${INSTALL_HINT}\n\nTried ${candidates.length} location(s):\n  ${errors.join('\n  ')}`);
}
