import { writeFileSync } from 'node:fs';

const response = await fetch('https://open.er-api.com/v6/latest/USD');
const data = await response.json();

const rates = {};
for (const [code, value] of Object.entries(data.rates ?? {})) {
  if (!/^[A-Z]{3}$/.test(code)) continue;
  const number = Number(value);
  if (!Number.isFinite(number) || number <= 0) continue;
  rates[code] = number;
}

const sorted = Object.fromEntries(Object.entries(rates).sort(([a], [b]) => a.localeCompare(b)));
writeFileSync('resources/data/fx-fallback.json', JSON.stringify({ updated: data.time_last_update_utc, rates: sorted }, null, 0) + '\n');

console.log('codes:', Object.keys(sorted).length);
console.log('updated:', data.time_last_update_utc);
console.log('sample:', ['USD', 'EUR', 'INR', 'BRL', 'KRW', 'ZAR', 'NGN'].map((c) => `${c}=${sorted[c]}`).join(' '));
