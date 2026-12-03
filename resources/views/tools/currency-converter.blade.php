@php
    $fx = app(\App\Services\ExchangeRateService::class)->payload();
    $fxRates = json_encode($fx['rates'], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    $fxUpdated = \Illuminate\Support\Carbon::parse($fx['updated'])->utc()->format('M j, Y');
    $fxPrimary = \App\Services\ExchangeRateService::PRIMARY_CURRENCIES;
@endphp

<x-tool-paper x-data="{
    amount: 1000,
    from: 'USD',
    to: 'EUR',
    rates: {{ $fxRates }},
    fxUpdated: '{{ $fxUpdated }}',
    fxLive: {{ $fx['live'] ? 'true' : 'false' }},
    primary: {{ json_encode($fxPrimary, JSON_THROW_ON_ERROR) }},
    currencies: [],
    init() {
        // Names and symbols come from the browser instead of a hand-maintained
        // table, so all 160+ currencies the feed returns get correct labels.
        const names = typeof Intl.DisplayNames === 'function' ? new Intl.DisplayNames(['en'], { type: 'currency' }) : null;
        const codes = Object.keys(this.rates);
        const major = this.primary.filter((code) => codes.includes(code));
        const rest = codes.filter((code) => !major.includes(code));

        this.currencies = [...major, ...rest].map((code) => ({
            code: code,
            name: this.nameOf(names, code),
            symbol: this.symbolOf(code)
        }));

        if (!codes.includes(this.to)) this.to = codes[0] || 'USD';

        const params = new URLSearchParams(window.location.search);
        if (params.has('amount')) {
            const parsed = parseFloat(params.get('amount'));
            if (isFinite(parsed) && parsed >= 0) this.amount = parsed;
        }
        if (params.has('from') && codes.includes(params.get('from'))) this.from = params.get('from');
        if (params.has('to') && codes.includes(params.get('to'))) this.to = params.get('to');
    },
    nameOf(names, code) {
        if (!names) return code;
        try {
            return names.of(code) || code;
        } catch (e) {
            return code;
        }
    },
    symbolOf(code) {
        try {
            const part = new Intl.NumberFormat('en', { style: 'currency', currency: code })
                .formatToParts(0)
                .find((piece) => piece.type === 'currency');
            return part ? part.value : code;
        } catch (e) {
            return code;
        }
    },
    get converted() {
        const amt = parseFloat(this.amount) || 0;
        const fromRate = this.rates[this.from] || 1;
        const toRate = this.rates[this.to] || 1;
        const value = (amt / fromRate) * toRate;
        try {
            // Let the browser apply the currency's own decimal convention and
            // digit grouping: 1000 USD -> $1,000.00, 1000 JPY -> ¥160,360.
            return new Intl.NumberFormat('en', {
                style: 'currency',
                currency: this.to,
                currencyDisplay: 'narrowSymbol'
            }).format(value);
        } catch (e) {
            return value.toFixed(2);
        }
    },
    get unitRate() {
        const fromRate = this.rates[this.from] || 1;
        const toRate = this.rates[this.to] || 1;
        return (toRate / fromRate).toFixed(4);
    },
    swap() {
        const tmp = this.from;
        this.from = this.to;
        this.to = tmp;
    }
}">
    <div class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-7 gap-4 items-center">
            {{-- From Input --}}
            <div class="md:col-span-3 space-y-2">
                <label class="block text-xs font-bold uppercase tracking-wider text-base-content/60 font-mono">You Send</label>
                <input aria-label="You Send"
                    type="number"
                    step="any"
                    x-model.number="amount"
                    class="input input-bordered rounded-2xl w-full text-2xl font-black p-4 tabular-nums"
                />
                <select aria-label="From" x-model="from" class="select select-bordered rounded-xl w-full text-xs font-bold">
                    <template x-for="c in currencies" :key="c.code">
                        <option :value="c.code" x-text="`${c.code} – ${c.name}`" :selected="from === c.code"></option>
                    </template>
                </select>
            </div>

            {{-- Swap Button --}}
            <div class="md:col-span-1 flex justify-center py-2 md:py-0">
                <button
                    type="button"
                    @click="swap()"
                    class="w-12 h-12 rounded-full bg-base-200 hover:bg-primary hover:text-primary-content border border-base-300 flex items-center justify-center transition-all shadow-xs"
                    aria-label="Swap currencies"
                >
                    ⇄
                </button>
            </div>

            {{-- To Output --}}
            <div class="md:col-span-3 space-y-2">
                <label class="block text-xs font-bold uppercase tracking-wider text-base-content/60 font-mono">Recipient Gets</label>
                <div class="p-4 rounded-2xl bg-base-200/70 border border-base-300 min-h-[52px] flex items-center font-display text-2xl font-black text-base-content tabular-nums">
                    <span x-text="converted"></span>
                </div>
                <select aria-label="Recipient Gets" x-model="to" class="select select-bordered rounded-xl w-full text-xs font-bold">
                    <template x-for="c in currencies" :key="c.code">
                        <option :value="c.code" x-text="`${c.code} – ${c.name}`" :selected="to === c.code"></option>
                    </template>
                </select>
            </div>
        </div>

        {{-- Wise Mid-Market Exchange Rate Banner (Polarity-Flipped Dark Hero Card) --}}
        <div class="p-6 sm:p-9 rounded-3xl bg-[#0e0f0c] text-white border border-[#242a20] shadow-sm text-center">
            <span class="text-xs font-bold uppercase tracking-wider text-[#868685] font-mono">Mid-Market Exchange Rate</span>
            <div class="text-3xl sm:text-5xl font-black text-primary my-2 font-display tabular-nums">
                1 <span x-text="from"></span> = <span x-text="unitRate"></span> <span x-text="to"></span>
            </div>
            <p class="text-xs text-[#868685] font-mono mt-1">
                Indicative mid-market rate, updated <span x-text="fxUpdated"></span>.
                Banks, cards and brokers add their own spread.
            </p>
            <p class="text-[10px] text-[#6d6f68] font-mono mt-2">
                <span x-show="!fxLive" class="text-[#f0b46b]">Live feed unavailable — showing the last known reference rate. </span>
                Source: <a href="https://www.exchangerate-api.com" target="_blank" rel="noopener noreferrer" class="underline hover:text-white">exchangerate-api.com</a>
            </p>
        </div>

        {{-- Technical Comparison: Global Reserve Currencies Matrix --}}
        <div class="mt-8 pt-6 border-t border-base-300">
            <h3 class="font-bold text-base sm:text-lg text-base-content font-display mb-4">
                Major Global Reserve Currencies &amp; ISO 4217 Currency Codes Matrix
            </h3>
            <div class="overflow-x-auto rounded-3xl border border-base-300">
                <table class="table table-zebra w-full text-xs sm:text-sm">
                    <thead class="bg-base-200 text-base-content/70 uppercase text-[11px] font-mono">
                        <tr>
                            <th>ISO Code</th>
                            <th>Currency Name</th>
                            <th>Central Bank Issuer</th>
                            <th>Global FX Share (BIS)</th>
                            <th>Reserve Currency Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">USD ($)</td>
                            <td>United States Dollar</td>
                            <td>Federal Reserve (Fed)</td>
                            <td class="font-mono text-[#2ead4b] font-bold">~88.5%</td>
                            <td>Dominant global reserve; world commodity settlement</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">EUR (€)</td>
                            <td>European Euro</td>
                            <td>European Central Bank (ECB)</td>
                            <td class="font-mono text-[#2ead4b]">~30.5%</td>
                            <td>Second largest global reserve; 20 Eurozone nations</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">JPY (¥)</td>
                            <td>Japanese Yen</td>
                            <td>Bank of Japan (BOJ)</td>
                            <td class="font-mono">~16.8%</td>
                            <td>Premier Asian safe-haven; global carry trade standard</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">GBP (£)</td>
                            <td>British Pound Sterling</td>
                            <td>Bank of England (BOE)</td>
                            <td class="font-mono">~12.9%</td>
                            <td>Oldest active currency; London financial market hub</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">INR (₹)</td>
                            <td>Indian Rupee</td>
                            <td>Reserve Bank of India (RBI)</td>
                            <td class="font-mono">Expanding</td>
                            <td>Fastest growing major Asian currency; UPI global trade</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-tool-paper>
