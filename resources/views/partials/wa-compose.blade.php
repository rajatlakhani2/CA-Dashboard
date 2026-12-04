{{-- Shared "WhatsApp message" window: edit, English/ગુજરાતી, ✨ Write with AI, then open WhatsApp.
     Open with: window.dispatchEvent(new CustomEvent('cd-wa-compose', { detail: { title, phone, en, gu, mark_url, ai: { purpose, ... } } })) --}}
<div x-data="cdWaCompose()" @cd-wa-compose.window="open($event.detail)" @keydown.escape.window="show = false">
    <template x-teleport="body">
        <div x-show="show" x-cloak class="mr-step" role="dialog" aria-modal="true" aria-labelledby="wac-title">
            <div class="mr-step__box" @click.outside="show = false">
                <div class="flex items-center gap-2">
                    <h2 id="wac-title" class="min-w-0 flex-1 truncate text-base font-bold text-slate-900" x-text="d.title || 'WhatsApp message'"></h2>
                    <div class="cd-seg" role="group" aria-label="Message language" x-show="d.gu">
                        <button type="button" class="cd-seg__btn" :class="lang === 'en' && 'is-on'" @click="setLang('en')">English</button>
                        <button type="button" class="cd-seg__btn" :class="lang === 'gu' && 'is-on'" @click="setLang('gu')">ગુજરાતી</button>
                    </div>
                    <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-700" @click="show = false" aria-label="Close">×</button>
                </div>
                <p class="mt-1 text-sm" :class="d.phone ? 'text-slate-600' : 'text-amber-700'" x-text="d.phone ? 'To +' + d.phone : 'No mobile saved – WhatsApp will ask you to pick the contact'"></p>
                <textarea x-model="text" rows="8" class="mt-3 w-full rounded-xl border border-slate-300 p-3 text-sm" aria-label="Message"></textarea>
                <div class="wac-ai" x-show="d.ai">
                    <select x-model="tone" class="wac-ai__tone" aria-label="Tone">
                        <option value="polite">Polite</option><option value="firm">Firm</option><option value="friendly">Friendly</option><option value="short">Short</option>
                    </select>
                    <button type="button" class="wac-ai__btn" @click="aiWrite()" :disabled="busy">
                        <span x-text="busy ? 'Writing…' : '✨ Write with AI'"></span>
                    </button>
                    <button type="button" class="wac-free" @click="freeGpt()">Free ChatGPT ↗</button>
                    <button type="button" class="wac-paste" x-show="gptOpened" @click="paste()">Paste reply</button>
                    <span class="w-full text-xs text-slate-500" x-show="aiNote" x-text="aiNote"></span>
                </div>
                <div class="mt-3 flex flex-wrap justify-end gap-2">
                    <button type="button" class="min-h-11 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700" @click="show = false">Cancel</button>
                    <button type="button" class="mr-wa-btn min-h-11 px-5" @click="send()">Open WhatsApp</button>
                </div>
            </div>
        </div>
    </template>
</div>
<script>
/* Free ChatGPT: open chatgpt.com with the request typed in (also copied to the clipboard). */
async function cdFreeChatGpt(body) {
    const win = window.open('about:blank', '_blank');            // open now so pop-up blockers allow it
    try {
        const res = await fetch(@js(route('ai.draft')), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(Object.assign({}, body, { prompt_only: true })) });
        const j = await res.json();
        if (!j.prompt) throw new Error(j.message || 'No prompt');
        try { await navigator.clipboard.writeText(j.prompt); } catch (e) {}
        const url = 'https://chatgpt.com/?q=' + encodeURIComponent(j.prompt);
        if (win) win.location.href = url; else window.open(url, '_blank');
        return true;
    } catch (e) { if (win) win.close(); return false; }
}
/* Read ChatGPT's reply from the clipboard (the browser may ask permission). */
async function cdPasteReply() {
    try { return (await navigator.clipboard.readText() || '').trim(); } catch (e) { return ''; }
}
/* "ENGLISH: … GUJARATI: …" → { en, gu } */
function cdSplitReply(t) {
    const m = t.match(/ENGLISH:?\s*([\s\S]*?)\s*GUJARATI:?\s*([\s\S]*)$/i);
    return m ? { en: m[1].trim(), gu: m[2].trim() } : { en: t.trim(), gu: '' };
}
async function cdMeetingDone(url, after) {
    try {
        const body = new FormData(); body.append('_method', 'PATCH'); body.append('status', 'done');
        const r = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' }, body });
        if (r.ok) { after && after(); }
    } catch (e) {}
}
function cdWaCompose() {
    return {
        show: false, d: {}, lang: 'en', text: '', tone: 'polite', busy: false, aiNote: '', gptOpened: false,
        async freeGpt() {
            const ok = await cdFreeChatGpt(Object.assign({}, this.d.ai, { tone: this.tone, lang: this.lang, text: this.text }));
            this.gptOpened = ok;
            this.aiNote = ok ? 'ChatGPT opened in a new tab. Copy its reply, come back and press “Paste reply” (or paste into the box).' : 'Could not open ChatGPT.';
        },
        async paste() {
            const t = await cdPasteReply();
            if (t) { this.text = t; this.aiNote = 'Pasted from ChatGPT – check before sending.'; }
            else this.aiNote = 'Clipboard not allowed here – click in the box and press Ctrl+V (long-press → Paste on phone).';
        },
        open(detail) {
            this.d = detail || {}; this.aiNote = ''; this.gptOpened = false;
            try { this.lang = (this.d.gu && localStorage.getItem('cd_wa_lang') === 'gu') ? 'gu' : 'en'; } catch (e) { this.lang = 'en'; }
            this.text = this.lang === 'gu' ? this.d.gu : (this.d.en || this.d.text || '');
            this.show = true;
        },
        setLang(v) { this.lang = v; try { localStorage.setItem('cd_wa_lang', v); } catch (e) {} this.text = v === 'gu' ? this.d.gu : this.d.en; },
        async aiWrite() {
            this.busy = true; this.aiNote = '';
            try {
                const body = Object.assign({}, this.d.ai, { tone: this.tone, lang: this.lang, text: this.text });
                const res = await fetch(@js(route('ai.draft')), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
                const j = await res.json();
                if (j.ok && j.text) { this.text = j.text; this.aiNote = 'Written by AI – check before sending.'; }
                else this.aiNote = j.error || j.message || 'AI could not write this.';
            } catch (e) { this.aiNote = 'AI could not be reached.'; }
            this.busy = false;
        },
        async send() {
            window.open('https://wa.me/' + (this.d.phone || '') + '?text=' + encodeURIComponent(this.text), '_blank', 'noopener');
            this.show = false;
            if (this.d.mark_url) {
                try {
                    const r = await fetch(this.d.mark_url, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                    const j = await r.json();
                    window.dispatchEvent(new CustomEvent('cd-wa-sent', { detail: { url: this.d.mark_url, sent: j.sent } }));
                } catch (e) {}
            }
        },
    };
}
</script>
