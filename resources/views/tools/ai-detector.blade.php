<x-card class="p-6 md:p-8" x-data="{
    text: '',
    loadSample(kind) {
        if (kind === 'human') {
            this.text = 'Yesterday our deploy broke right after lunch. Why? Turns out Nginx was serving .mjs workers as raw binary bytes, so browsers refused to load PDF.js. Took ten minutes of curl debugging, one config tweak, and a fast reload—back up before coffee cooled.';
        } else {
            this.text = 'In conclusion, modern browser utilities represent a crucial testament to client-side innovation. Furthermore, these multifaceted workflows seamlessly leverage WebAssembly architectures across the digital landscape. Additionally, organizations can underscore privacy while maintaining optimal operational efficiency.';
        }
    },
    get metrics() {
        const trimmed = this.text.trim();
        if (!trimmed) return null;
        const words = trimmed.split(/\s+/).filter(Boolean);
        const sentences = trimmed.split(/[.!?]+/).map(s => s.trim()).filter(Boolean);
        const wordCount = words.length;
        const sentCount = Math.max(1, sentences.length);
        const uniqueWords = new Set(words.map(w => w.toLowerCase().replace(/[^a-z0-9]/g, '')).filter(Boolean));
        const ttr = wordCount > 0 ? Math.round((uniqueWords.size / wordCount) * 100) : 0;

        if (wordCount < 15) {
            return {
                score: 15,
                humanScore: 85,
                words: wordCount,
                sentences: sentCount,
                burstiness: '0.0',
                ttr: ttr,
                connectors: 0,
                shortNotice: 'Enter at least 15 words (50+ recommended) for reliable statistical burstiness analysis.'
            };
        }

        const lengths = sentences.map(s => s.split(/\s+/).filter(Boolean).length);
        const avg = lengths.reduce((a, b) => a + b, 0) / lengths.length;
        const variance = lengths.map(l => Math.pow(l - avg, 2)).reduce((a, b) => a + b, 0) / lengths.length;
        const stdDev = Math.sqrt(variance);

        let aiScore = 45;
        if (stdDev < 3.5) aiScore += 28;
        else if (stdDev < 5.5) aiScore += 12;
        else if (stdDev > 8.5) aiScore -= 25;

        if (ttr < 52 && wordCount > 40) aiScore += 12;
        else if (ttr > 72) aiScore -= 10;

        const connectorMatches = trimmed.match(/\b(delve|furthermore|moreover|in conclusion|testament|crucial|seamlessly|tapestry|leverage|underscore|pivotal|multifaceted|landscape|additionally)\b/gi) || [];
        aiScore += Math.min(30, connectorMatches.length * 7);

        aiScore = Math.max(5, Math.min(95, Math.round(aiScore)));
        return {
            score: aiScore,
            humanScore: 100 - aiScore,
            words: wordCount,
            sentences: sentCount,
            burstiness: stdDev.toFixed(1),
            ttr: ttr,
            connectors: connectorMatches.length,
            shortNotice: null
        };
    }
}">
    <div class="space-y-6">
        <div>
            <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                <label for="ai-detector-input" class="text-xs font-bold uppercase tracking-wider text-base-content/70">Analyze Text for AI Patterns</label>
                <div class="flex gap-2">
                    <button type="button" @click="loadSample('human')" class="btn btn-xs btn-outline rounded-lg">Sample Human</button>
                    <button type="button" @click="loadSample('ai')" class="btn btn-xs btn-outline rounded-lg">Sample AI</button>
                    <button type="button" @click="text = ''" class="btn btn-xs btn-ghost rounded-lg">Clear</button>
                </div>
            </div>
            <textarea id="ai-detector-input" aria-label="Analyze Text for AI Patterns"
                x-model="text"
                rows="8"
                placeholder="Paste articles, essays, or paragraphs (50+ words recommended) to evaluate sentence burstiness, vocabulary diversity, and stereotyped discourse markers..."
                class="textarea textarea-bordered w-full rounded-[16px] text-base leading-relaxed bg-base-100 dark:bg-base-200 border-[#242a20]/20 focus:border-primary"
            ></textarea>
        </div>

        <template x-if="metrics">
            <div class="space-y-4">
                <template x-if="metrics.shortNotice">
                    <div class="alert alert-info text-xs rounded-2xl py-2.5 px-4">
                        <span x-text="metrics.shortNotice"></span>
                    </div>
                </template>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="p-6 rounded-[20px] bg-[#163300] text-white">
                        <span class="text-xs uppercase tracking-widest text-[#9fe870] font-bold font-mono">AI Pattern Likelihood</span>
                        <p class="font-mono text-4xl font-extrabold mt-2 text-[#9fe870]" x-text="metrics.score + '%'"></p>
                        <p class="text-xs text-white/70 mt-2">Statistical burstiness &amp; phrasing indicator</p>
                    </div>

                    <div class="p-6 rounded-[20px] bg-base-200/50 border border-base-300">
                        <span class="text-xs uppercase tracking-widest text-base-content/60 font-bold font-mono">Human Variance Score</span>
                        <p class="font-mono text-4xl font-extrabold mt-2 text-[#163300] dark:text-[#9fe870]" x-text="metrics.humanScore + '%'"></p>
                        <p class="text-xs text-base-content/60 mt-2" x-text="'Sentence burstiness: ' + metrics.burstiness + ' · Vocabulary diversity: ' + metrics.ttr + '%'"></p>
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                    <div class="p-3 rounded-2xl bg-base-200/50 border border-base-300">
                        <span class="block text-[11px] uppercase font-mono text-base-content/60">Words</span>
                        <span class="font-mono font-bold text-lg text-base-content" x-text="metrics.words"></span>
                    </div>
                    <div class="p-3 rounded-2xl bg-base-200/50 border border-base-300">
                        <span class="block text-[11px] uppercase font-mono text-base-content/60">Sentences</span>
                        <span class="font-mono font-bold text-lg text-base-content" x-text="metrics.sentences"></span>
                    </div>
                    <div class="p-3 rounded-2xl bg-base-200/50 border border-base-300">
                        <span class="block text-[11px] uppercase font-mono text-base-content/60">Burstiness (SD)</span>
                        <span class="font-mono font-bold text-lg text-base-content" x-text="metrics.burstiness"></span>
                    </div>
                    <div class="p-3 rounded-2xl bg-base-200/50 border border-base-300">
                        <span class="block text-[11px] uppercase font-mono text-base-content/60">AI Phrases</span>
                        <span class="font-mono font-bold text-lg text-base-content" x-text="metrics.connectors"></span>
                    </div>
                </div>
            </div>
        </template>

        {{-- Technical Comparison: AI vs. Human Text Signatures Matrix --}}
        <div class="mt-8 pt-6 border-t border-base-300">
            <h3 class="font-bold text-base sm:text-lg text-base-content font-display mb-4">
                AI vs. Human Writing Signatures, Perplexity &amp; Burstiness Diagnostic Matrix
            </h3>
            <div class="overflow-x-auto rounded-3xl border border-base-300">
                <table class="table table-zebra w-full text-xs sm:text-sm">
                    <thead class="bg-base-200 text-base-content/70 uppercase text-[11px] font-mono">
                        <tr>
                            <th>Stylistic Marker</th>
                            <th>AI Model Generated (GPT-4 / Claude)</th>
                            <th>Human Author Composition</th>
                            <th>Statistical Diagnostic Method</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">Sentence Length Variance (Burstiness)</td>
                            <td class="font-mono">Uniform (std dev &lt; 4.0 words)</td>
                            <td class="font-mono font-bold text-success">High variance (mix of 3 to 35+ words)</td>
                            <td>Calculates standard deviation across sentence tokens</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">Vocabulary Perplexity</td>
                            <td class="font-mono">Low (Picks highest probability tokens)</td>
                            <td class="font-mono font-bold text-success">High (Uses idiosyncratic idioms &amp; slang)</td>
                            <td>Evaluates cross-entropy loss against n-gram models</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Transitional Connectors</td>
                            <td class="font-mono text-warning">Heavy (&ldquo;Moreover&rdquo;, &ldquo;Delve&rdquo;, &ldquo;In summary&rdquo;)</td>
                            <td class="font-mono">Varied, organic contextual pivots</td>
                            <td>Frequency count of stereotyped discourse markers</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Paragraph Rhythm &amp; Cadence</td>
                            <td class="font-mono">Balanced 3–4 sentence blocks</td>
                            <td class="font-mono">Erratic (one-line zingers, asymmetric blocks)</td>
                            <td>Paragraph token distribution histogram</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Emotional Nuance &amp; Vulnerability</td>
                            <td class="font-mono">Neutral, cautious, balanced viewpoint</td>
                            <td class="font-mono font-bold">Strong personal stance, humor, typos</td>
                            <td>Sentiment polarization &amp; tonal subjectivity index</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-card>
