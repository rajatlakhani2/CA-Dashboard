{{-- WhatsApp reminders, one by one, like IPO Manager: wa.me opens with the message ready, then it is marked sent. --}}
<script>
function licRemind(rows) {
    return {
        rows, lang: 'en',
        step: { open: false, list: [], i: 0, text: '' },
        init() { try { this.lang = localStorage.getItem('cd_wa_lang') === 'gu' ? 'gu' : 'en'; } catch (e) {} },
        setLang(v) { this.lang = v; try { localStorage.setItem('cd_wa_lang', v); } catch (e) {} if (this.step.open) this.loadStep(); },
        link(row, text) { return 'https://wa.me/' + (row.phone || '') + '?text=' + encodeURIComponent(text); },
        async mark(row, undo = false) {
            try {
                const res = await fetch(@js(route('lic.reminders.sent')), {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ policy_id: row.policy_id, due: row.due, kind: row.kind, lang: this.lang, undo: undo ? 1 : 0 }),
                });
                const j = await res.json();
                row.sent = j.sent; row.sent_by = j.sent_by;
            } catch (e) {}
        },
        send(row, text = null) { window.open(this.link(row, text ?? row[this.lang]), '_blank', 'noopener'); this.mark(row); },
        undo(row) { this.mark(row, true); },
        stepper(list) { this.step = { open: true, list: list.filter(x => !x.sent), i: 0, text: '' }; this.loadStep(); },
        loadStep() { const r = this.step.list[this.step.i]; this.step.text = r ? r[this.lang] : ''; },
        stepSend() { const r = this.step.list[this.step.i]; if (r) this.send(r, this.step.text); this.stepNext(); },
        stepNext() { this.step.i++; this.loadStep(); },
    };
}
</script>
