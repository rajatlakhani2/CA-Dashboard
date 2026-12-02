@extends('layouts.app')

@section('header', 'Financials from TB')

@section('content')
<div class="space-y-4" x-data="fsTool(@js($toolUrl))" x-init="check()">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <p class="text-sm text-slate-600">
            Tally TB &rarr; Groupings &rarr; Notes &rarr; Balance Sheet &amp; P&amp;L (ICAI Guidance Note, non-corporate entities).
            Use the <strong>6 &middot; Update</strong> tab inside the tool to refresh prepared financials with a revised TB.
        </p>
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" @click="reload()" class="inline-flex items-center px-3 py-2 rounded-lg border border-slate-300 bg-white text-sm font-semibold text-slate-700 hover:bg-slate-50">
                Reload
            </button>
            <a :href="url" target="_blank" rel="noopener" class="inline-flex items-center px-3 py-2 rounded-lg bg-indigo-600 text-sm font-semibold text-white hover:bg-indigo-500">
                Open in new window
            </a>
        </div>
    </div>

    <!-- tool not running -->
    <div x-show="state === 'down'" style="display: none;" class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900 space-y-2">
        <p class="font-bold text-base">The Financials tool is not running on this computer.</p>
        <p>Start it with <strong>start-app.bat</strong> (it now starts the tool together with the dashboard), or double-click
            <strong>Run Tool.bat</strong> in the <em>TB - Grouping\fs_tool</em> folder. Then click <strong>Try again</strong>.</p>
        <p class="text-amber-700">Expected at <code x-text="url"></code></p>
        <button type="button" @click="check()" class="mt-2 inline-flex items-center px-3 py-2 rounded-lg bg-amber-600 text-sm font-semibold text-white hover:bg-amber-500">
            Try again
        </button>
    </div>

    <div x-show="state === 'checking'" class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-500">
        Connecting to the Financials tool&hellip;
    </div>

    <div x-show="state === 'up'" style="display: none;" class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <iframe x-ref="frame" title="Financials from TB" class="w-full block border-0 bg-white"
                style="height: calc(100vh - 13rem); min-height: 600px;"
                allow="clipboard-read; clipboard-write"></iframe>
    </div>
</div>

<script>
    function fsTool(url) {
        return {
            url: url,
            state: 'checking',
            async check() {
                this.state = 'checking';
                try {
                    // opaque request: succeeds only if something is listening at the tool's address
                    await fetch(this.url + '/_stcore/health', { mode: 'no-cors', cache: 'no-store' });
                    this.state = 'up';
                    if (!this.$refs.frame.src) this.$refs.frame.src = this.url + '/';
                } catch (e) {
                    this.state = 'down';
                }
            },
            reload() {
                if (this.state === 'up') {
                    this.$refs.frame.src = this.url + '/?t=' + Date.now();
                } else {
                    this.check();
                }
            },
        };
    }
</script>
@endsection
