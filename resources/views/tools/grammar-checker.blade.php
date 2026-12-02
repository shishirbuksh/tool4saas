<x-card class="p-6 md:p-8">
    <div class="space-y-6" x-data="{
        text: '',
        copied: false,
        typos: {
            teh: 'the', recieve: 'receive', seperate: 'separate', definately: 'definitely',
            occured: 'occurred', untill: 'until', accomodate: 'accommodate', acheive: 'achieve',
            beleive: 'believe', calender: 'calendar', commited: 'committed', enviroment: 'environment',
            existance: 'existence', goverment: 'government', grammer: 'grammar', independant: 'independent',
            knowlege: 'knowledge', maintainance: 'maintenance', neccessary: 'necessary', occassion: 'occasion',
            perserverance: 'perseverance', priviledge: 'privilege', publically: 'publicly', recomend: 'recommend',
            refered: 'referred', relevent: 'relevant', rythm: 'rhythm', succesful: 'successful',
            tommorow: 'tomorrow', truely: 'truly', wierd: 'weird', wich: 'which',
            thier: 'their', alot: 'a lot', begining: 'beginning', embarass: 'embarrass',
            foriegn: 'foreign', hiegth: 'height', judgement: 'judgment', millenium: 'millennium'
        },
        loadSample() {
            this.text = 'i went to teh store recieve my order ,and it occured to me that seperate bags  bags were neccessary. it was definately weird!';
        },
        get issues() {
            if (!this.text.trim()) return [];
            const list = [];
            const ds = this.text.match(/ {2,}/g);
            if (ds) list.push({ type: 'Spacing', fixable: true, message: 'Found ' + ds.length + ' instance(s) of extra spaces.' });
            const spBefore = this.text.match(/\s+([,.;!?])/g);
            if (spBefore) list.push({ type: 'Punctuation', fixable: true, message: 'Found ' + spBefore.length + ' space(s) before punctuation.' });
            const spAfter = this.text.match(/([,;:])([A-Za-z])/g);
            if (spAfter) list.push({ type: 'Punctuation', fixable: true, message: 'Missing space after punctuation in ' + spAfter.length + ' place(s).' });
            const rw = this.text.match(/\b([A-Za-z]+)\s+\1\b/gi);
            if (rw) list.push({ type: 'Repeated Words', fixable: true, message: 'Duplicate word(s): ' + [...new Set(rw)].join(', ') });
            const lowerI = this.text.match(/(?:^|\s)i(?=\s|$|['’])/g);
            if (lowerI) list.push({ type: 'Capitalization', fixable: true, message: 'Lowercase standalone pronoun \"i\" found ' + lowerI.length + ' time(s).' });
            const mc = this.text.match(/(?:^|[.!?]\s+)[a-z]/g);
            if (mc) list.push({ type: 'Capitalization', fixable: true, message: 'Sentence starting with a lowercase letter (' + mc.length + ' instance(s)).' });
            for (const [bad, good] of Object.entries(this.typos)) {
                const re = new RegExp('\\b' + bad + '\\b', 'i');
                if (re.test(this.text)) {
                    list.push({ type: 'Spelling', fixable: true, message: 'Common misspelling: \"' + bad + '\" should be \"' + good + '\".' });
                }
            }
            const passive = this.text.match(/\b(is|are|was|were|been|being)\s+[a-z]+ed\b/gi);
            if (passive) list.push({ type: 'Style', fixable: false, message: 'Possible passive voice (' + passive.slice(0, 3).join(', ') + ') — consider active phrasing.' });
            const filler = this.text.match(/\b(in order to|due to the fact that|at this point in time)\b/gi);
            if (filler) list.push({ type: 'Clarity', fixable: false, message: 'Wordy phrase detected (' + [...new Set(filler)].join(', ') + ') — can often be tightened.' });
            return list;
        },
        get fixableCount() {
            return this.issues.filter(i => i.fixable).length;
        },
        fixAll() {
            let t = this.text;
            t = t.replace(/\s+([,.;!?])/g, '$1');
            t = t.replace(/([,;:])([A-Za-z])/g, '$1 $2');
            t = t.replace(/ {2,}/g, ' ');
            t = t.replace(/\b([A-Za-z]+)\s+\1\b/gi, '$1');
            t = t.replace(/(^|\s)i(?=\s|$|['’])/g, '$1I');
            t = t.replace(/(^|[.!?]\s+)([a-z])/g, (m, prefix, c) => prefix + c.toUpperCase());
            for (const [bad, good] of Object.entries(this.typos)) {
                t = t.replace(new RegExp('\\b' + bad + '\\b', 'gi'), good);
            }
            this.text = t;
        },
        copyResult() {
            if (!this.text) return;
            window.copyTextSafe(this.text, () => {
                this.copied = true;
                setTimeout(() => this.copied = false, 2000);
            });
        }
    }">
        <div>
            <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                <label for="grammar-canvas" class="text-sm font-bold uppercase tracking-wider text-[#163300] dark:text-[#9fe870]">
                    Text Proofreading Canvas
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="loadSample()" class="btn btn-xs btn-outline rounded-[8px]">Sample</button>
                    <button type="button" @click="fixAll()" :disabled="!fixableCount" class="btn btn-xs btn-primary rounded-[8px]">
                        Auto-Fix Issues
                    </button>
                    <button type="button" @click="copyResult()" :disabled="!text" class="btn btn-xs btn-outline rounded-[8px]" x-text="copied ? 'Copied!' : 'Copy Text'"></button>
                    <button type="button" @click="text = ''" class="btn btn-xs btn-ghost rounded-[8px]">Clear</button>
                </div>
            </div>
            <textarea id="grammar-canvas" aria-label="Text to check for grammar and style"
                x-model="text"
                rows="8"
                placeholder="Type or paste essays, emails, or articles to audit for spacing, punctuation, capitalization, duplicate words, passive voice, and 40+ common misspellings..."
                class="textarea textarea-bordered w-full rounded-[16px] text-base leading-relaxed bg-base-100 dark:bg-base-200 border-[#242a20]/20 focus:border-primary"
            ></textarea>
        </div>

        <template x-if="text.trim() && issues.length === 0">
            <div class="alert alert-success rounded-[16px]">
                <span class="font-bold">✓ Clean text! No spacing, spelling, punctuation, or capitalization issues found.</span>
            </div>
        </template>

        <template x-if="issues.length > 0">
            <div class="space-y-3">
                <h4 class="font-bold text-xs uppercase tracking-wider text-error" x-text="'Detected Issues &amp; Suggestions (' + issues.length + ')'"></h4>
                <div class="space-y-2">
                    <template x-for="(iss, i) in issues" :key="i">
                        <div class="p-3 rounded-[12px] border flex items-center justify-between text-sm" :class="iss.fixable ? 'bg-error/10 border-error/20' : 'bg-warning/10 border-warning/25'">
                            <div>
                                <span class="badge badge-sm font-bold uppercase mr-2" :class="iss.fixable ? 'badge-error' : 'badge-warning'" x-text="iss.type"></span>
                                <span x-text="iss.message"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        {{-- Technical Comparison: Common English Grammatical Errors Matrix --}}
        <div class="mt-8 pt-6 border-t border-base-300">
            <h3 class="font-bold text-base sm:text-lg text-base-content font-display mb-4">
                Common English Grammar &amp; Syntax Errors Classification Matrix
            </h3>
            <div class="overflow-x-auto rounded-3xl border border-base-300">
                <table class="table table-zebra w-full text-xs sm:text-sm">
                    <thead class="bg-base-200 text-base-content/70 uppercase text-[11px] font-mono">
                        <tr>
                            <th>Grammar Error Category</th>
                            <th>Incorrect Example</th>
                            <th>Corrected Formulation</th>
                            <th>Governing Syntactic Rule</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">Subject-Verb Agreement</td>
                            <td class="font-mono text-error">The list of items are long.</td>
                            <td class="font-mono text-success font-semibold">The list of items is long.</td>
                            <td>Verb must agree with singular head noun &ldquo;list&rdquo;, not prepositional object</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono text-[#163300] dark:text-[#9fe870]">Comma Splice</td>
                            <td class="font-mono text-error">It rained, we stayed inside.</td>
                            <td class="font-mono text-success font-semibold">It rained; we stayed inside.</td>
                            <td>Independent clauses cannot be joined by a comma alone without a coordinating conjunction</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Dangling Modifier</td>
                            <td class="font-mono text-error">Walking home, the rain started.</td>
                            <td class="font-mono text-success font-semibold">Walking home, we were caught in the rain.</td>
                            <td>Participial phrase must immediately precede the subject doing the walking</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Homophone Confusion</td>
                            <td class="font-mono text-error">They're car is over their.</td>
                            <td class="font-mono text-success font-semibold">Their car is over there.</td>
                            <td>Possessive &ldquo;their&rdquo; vs locative adverb &ldquo;there&rdquo; vs contraction &ldquo;they're&rdquo;</td>
                        </tr>
                        <tr>
                            <td class="font-bold font-mono">Pronoun Case Error</td>
                            <td class="font-mono text-error">Between you and I.</td>
                            <td class="font-mono text-success font-semibold">Between you and me.</td>
                            <td>Prepositions take objective case pronouns (&ldquo;me&rdquo;, &ldquo;him&rdquo;, &ldquo;them&rdquo;)</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-card>
