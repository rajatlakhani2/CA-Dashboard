@extends('layouts.app')

@section('header', 'Financials from TB')

@section('content')
<div class="space-y-4" x-data="fsTool(@js($toolUrl), @js($helperUrl), @js($helperVersion))" x-init="start()">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="space-y-1">
            <p class="text-sm text-slate-600">
                Tally TB &rarr; Groupings &rarr; Notes &rarr; Balance Sheet &amp; P&amp;L (ICAI Guidance Note, non-corporate entities).
            </p>
            <p class="text-sm font-semibold" x-show="helper" style="display: none;">
                <span class="text-emerald-700">Tally Helper connected</span>
                <span class="text-slate-400">&middot;</span>
                <span x-show="tally === 1" class="text-emerald-700">Tally is open</span>
                <span x-show="tally === 0" class="text-amber-700">Tally is not open &ndash; open it with the company before fetching</span>
                <span x-show="tally > 1" class="text-amber-700">More than one Tally is open &ndash; keep only one</span>
            </p>
        </div>
        <div class="flex items-center gap-2 shrink-0" x-show="state === 'up'" style="display: none;">
            <button type="button" @click="reload()" class="inline-flex items-center px-3 py-2 rounded-lg border border-slate-300 bg-white text-sm font-semibold text-slate-700 hover:bg-slate-50">
                Reload
            </button>
            <a :href="url" target="_blank" rel="noopener" class="inline-flex items-center px-3 py-2 rounded-lg bg-indigo-600 text-sm font-semibold text-white hover:bg-indigo-500">
                Open in new window
            </a>
        </div>
    </div>

    <div x-show="outdated" style="display: none;" class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        A newer version of the tool is available.
        <a href="{{ route('tools.tally-helper') }}" class="font-bold underline">Download the update</a> and double-click it. Your saved mappings are kept.
    </div>

    <!-- helper not found on this laptop -->
    <div x-show="state === 'down'" style="display: none;" class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900 space-y-3">
        <p class="font-bold text-base">The Tally Helper is not connected on this laptop.</p>
        <p><strong>First time on this laptop?</strong> Set it up once (Windows laptop, internet needed, a few minutes):</p>
        <ol class="list-decimal pl-5 space-y-1">
            <li>Download the setup and double-click it. If Windows shows a warning, click <strong>More info &rarr; Run anyway</strong>.</li>
            <li>Wait until it says <strong>Done</strong>. After this the helper starts by itself with Windows.</li>
            <li>Open Tally with the company and come back here. This page connects by itself.</li>
        </ol>
        <div class="flex flex-wrap items-center gap-2 pt-1">
            <a href="{{ route('tools.tally-helper') }}" class="inline-flex items-center px-3 py-2 rounded-lg bg-indigo-600 text-sm font-semibold text-white hover:bg-indigo-500">
                Download Tally Helper setup
            </a>
            <button type="button" @click="check()" class="inline-flex items-center px-3 py-2 rounded-lg border border-amber-300 bg-white text-sm font-semibold text-amber-900 hover:bg-amber-100">
                Try again
            </button>
        </div>
        <p class="text-amber-800"><strong>Already set up?</strong> Open <strong>CA Dashboard Tally Helper</strong> from the Windows Start menu.
            If the browser asked to let this site reach other apps or devices on this computer, it must be <strong>allowed</strong>
            (click the icon left of the web address &rarr; site permissions).</p>
    </div>

    <div x-show="state === 'checking' || state === 'starting'" class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-500">
        <span x-show="state === 'checking'">Looking for the Tally Helper on this laptop&hellip; If the browser asks for permission, click <strong>Allow</strong>.</span>
        <span x-show="state === 'starting'" style="display: none;">The Tally Helper is starting the tool&hellip;</span>
    </div>

    <div x-show="state === 'up'" style="display: none;" class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <iframe x-ref="frame" title="Financials from TB" class="w-full block border-0 bg-white"
                style="height: calc(100vh - 13rem); min-height: 600px;"
                allow="clipboard-read; clipboard-write; local-network-access; loopback-network"></iframe>
    </div>
</div>

<script>
    function fsTool(localUrl, helperUrl, latest) {
        return {
            url: localUrl,
            state: 'checking',
            helper: false,
            outdated: false,
            tally: null,
            busy: false,
            start() {
                this.check();
                setInterval(() => { if (!document.hidden) this.check(); }, 5000);
            },
            async check() {
                if (this.busy) return;
                this.busy = true;
                try {
                    const h = await fetch(helperUrl + '/ping', { cache: 'no-store' }).then((r) => r.ok ? r.json() : null).catch(() => null);
                    this.helper = !!h;
                    if (h) {
                        this.tally = h.tally;
                        this.outdated = h.version !== latest;
                        if (h.tool) this.open(h.tool_url); else if (this.state !== 'up') this.state = 'starting';
                        return;
                    }
                    this.outdated = false;
                    // no helper: the copy started by start-app.bat, when the dashboard runs on this PC
                    const local = localUrl && await fetch(localUrl + '/_stcore/health', { mode: 'no-cors', cache: 'no-store' }).then(() => true).catch(() => false);
                    if (local) this.open(localUrl);
                    else if (this.state !== 'up') this.state = 'down';   // never take away work already on screen
                } finally {
                    this.busy = false;
                }
            },
            open(url) {
                if (this.state === 'up') return;
                this.url = url;
                this.state = 'up';
                this.$refs.frame.src = url + '/';
            },
            reload() {
                this.$refs.frame.src = this.url + '/?t=' + Date.now();
            },
        };
    }
</script>
@endsection
