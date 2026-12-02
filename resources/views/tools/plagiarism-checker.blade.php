<x-card class="p-6 md:p-8" x-data="{
    originalText: '',
    suspectText: '',
    loadSample() {
        this.originalText = 'Client-side browser tools execute calculations directly on your own computer using WebAssembly and modern JavaScript engines, preventing sensitive financial inputs from reaching external servers.';
        this.suspectText = 'Browser-based tools run math calculations directly on your own computer without sending sensitive financial inputs to external servers or storing logs.';
    },
    tokenize(str) {
        return str.toLowerCase().replace(/[^a-z0-9\s]/g, ' ').trim().split(/\s+/).filter(Boolean);
    },
    shingles(words, n) {
        const set = new Set();
        for (let i = 0; i <= words.length - n; i++) {
            set.add(words.slice(i, i + n).join(' '));
        }
        return set;
    },
    get similarity() {
        if (!this.originalText.trim() || !this.suspectText.trim()) return null;
        const wordsA = this.tokenize(this.originalText);
        const wordsB = this.tokenize(this.suspectText);
        if (!wordsA.length || !wordsB.length) return null;

        const setA = new Set(wordsA);
        const setB = new Set(wordsB);
        let vocabMatches = 0;
        setB.forEach(w => { if (setA.has(w)) vocabMatches++; });
        const vocabPct = Math.round((vocabMatches / Math.max(1, setB.size)) * 100);

        const gramsA = this.shingles(wordsA, 3);
        const gramsB = this.shingles(wordsB, 3);
        const matchedPhrases = [];
        gramsB.forEach(g => { if (gramsA.has(g)) matchedPhrases.push(g); });

        const phrasePct = gramsB.size > 0
            ? Math.round((matchedPhrases.length / gramsB.size) * 100)
            : vocabPct;

        return {
            phrasePercentage: phrasePct,
            vocabPercentage: vocabPct,
            matchingPhrases: matchedPhrases.slice(0, 10),
            phraseCount: matchedPhrases.length,
            totalGramsB: gramsB.size,
            matchingWords: vocabMatches,
            totalWordsB: wordsB.length
        };
    }
}">
    <div class="space-y-6">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <span class="text-xs font-bold uppercase tracking-wider text-base-content/60 font-mono">100% Local 3-Gram &amp; Vocabulary Similarity</span>
            <div class="flex gap-2">
                <button type="button" @click="loadSample()" class="btn btn-xs btn-outline rounded-lg">Load Sample</button>
                <button type="button" @click="originalText = ''; suspectText = ''" class="btn btn-xs btn-ghost rounded-lg">Clear Both</button>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="plag-original" class="block text-xs font-bold uppercase tracking-wider mb-2 text-base-content/70">Original Source Text</label>
                <textarea id="plag-original" aria-label="Original Source Text" x-model="originalText" rows="7" placeholder="Paste source reference text..." class="textarea textarea-bordered w-full rounded-[16px] text-sm"></textarea>
            </div>
            <div>
                <label for="plag-suspect" class="block text-xs font-bold uppercase tracking-wider mb-2 text-base-content/70">Comparison / Draft Text</label>
                <textarea id="plag-suspect" aria-label="Comparison / Draft Text" x-model="suspectText" rows="7" placeholder="Paste draft text to compare for matching phrases and vocabulary overlap..." class="textarea textarea-bordered w-full rounded-[16px] text-sm"></textarea>
            </div>
        </div>

        <template x-if="similarity">
            <div class="space-y-4">
                <div class="p-6 rounded-[20px] bg-[#163300] text-white flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <span class="text-xs uppercase tracking-widest text-[#9fe870] font-bold font-mono">3-Gram Phrase Overlap</span>
                        <p class="font-mono text-4xl font-extrabold mt-1 text-[#9fe870]" x-text="similarity.phrasePercentage + '%'"></p>
                        <p class="text-xs text-white/75 mt-1" x-text="similarity.phraseCount + ' matching 3-word phrases · ' + similarity.vocabPercentage + '% vocabulary overlap'"></p>
                    </div>
                    <div class="badge badge-lg font-bold" :class="similarity.phrasePercentage >= 35 ? 'badge-error' : (similarity.phrasePercentage >= 15 ? 'badge-warning' : 'badge-primary')" x-text="similarity.phrasePercentage >= 35 ? 'High Phrase Match' : (similarity.phrasePercentage >= 15 ? 'Moderate Overlap' : 'Low Overlap')"></div>
                </div>

                <template x-if="similarity.matchingPhrases.length > 0">
                    <div class="p-4 rounded-2xl bg-base-200/60 border border-base-300">
                        <span class="block text-xs font-bold uppercase tracking-wider text-base-content/60 mb-2 font-mono">Top Matching 3-Word Shingles</span>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="(phrase, idx) in similarity.matchingPhrases" :key="idx">
                                <span class="px-2.5 py-1 rounded-lg bg-warning/20 border border-warning/30 text-xs font-mono text-base-content" x-text="'&ldquo;' + phrase + '&rdquo;'"></span>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </template>

        {{-- Technical Comparison: Plagiarism Typologies & Detection Matrix --}}
        <div class="mt-8 pt-6 border-t border-base-300">
            <h3 class="font-bold text-base sm:text-lg text-base-content font-display mb-4">
                Academic &amp; Editorial Plagiarism Typologies, Signatures &amp; Severity Matrix
            </h3>
            <div class="overflow-x-auto rounded-3xl border border-base-300">
                <table class="table table-zebra w-full text-xs sm:text-sm">
                    <thead class="bg-base-200 text-base-content/70 uppercase text-[11px] font-mono">
                        <tr>
                            <th>Plagiarism Classification</th>
                            <th>Text Manipulation Method</th>
                            <th>Detection Algorithmic Signature</th>
                            <th>Academic &amp; Legal Severity</th>
                            <th>Remediation Protocol</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold font-mono text-error">Direct / Verbatim Plagiarism</td>
                            <td>Exact word-for-word copy without quotes or attribution</td>
                            <td class="font-bold text-error font-mono">100% exact n-gram string match</td>
                            <td class="font-bold text-error">Severe (Failing grade, expulsion, DMCA takedown)</td>
                            <td>Enclose in quotation marks and provide explicit formal citation</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-warning">Mosaic / Patchwriting</td>
                            <td>Interweaving phrases from multiple sources with minor synonym swaps</td>
                            <td class="font-mono">High Jaccard similarity &amp; shared sentence cadence</td>
                            <td class="text-error font-semibold">High (Academic dishonesty violation)</td>
                            <td>Synthesize ideas entirely in your own voice; cite all underlying claims</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Paraphrasing without Citation</td>
                            <td>Rewriting source concepts using new vocabulary without attribution</td>
                            <td class="font-mono">Semantic cosine vector similarity</td>
                            <td class="text-warning font-semibold">Moderate (Misattribution)</td>
                            <td>Credit original researcher / author for foundational insights</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Self-Plagiarism (Duplicate Publication)</td>
                            <td>Reusing previously submitted coursework or published papers without permission</td>
                            <td class="font-mono">Repository cross-database match (Turnitin)</td>
                            <td class="text-warning font-semibold">Moderate to High (Copyright transfer breach)</td>
                            <td>Obtain instructor/publisher permission; cite previous publication</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-card>
