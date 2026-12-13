<template x-teleport="body">
<div x-show="step.open" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-slate-900/50 p-4" @keydown.escape.window="step.open = false">
    <div class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl" @click.outside="step.open = false">
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm font-semibold text-slate-500" x-text="'Reminder ' + Math.min(step.i + 1, step.list.length) + ' of ' + step.list.length"></p>
            <div class="ml-auto flex rounded-lg border border-slate-200 p-0.5 text-xs font-semibold" role="group" aria-label="Message language">
                <button type="button" class="rounded-md px-2 py-1" :class="lang === 'en' ? 'bg-slate-900 text-white' : 'text-slate-600'" @click="setLang('en')">English</button>
                <button type="button" class="rounded-md px-2 py-1" :class="lang === 'gu' ? 'bg-slate-900 text-white' : 'text-slate-600'" @click="setLang('gu')">ગુજરાતી</button>
            </div>
            <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-700" @click="step.open = false" aria-label="Close">×</button>
        </div>
        <template x-if="step.list[step.i]">
            <div>
                <p class="mt-1 text-lg font-bold text-slate-900" x-text="step.list[step.i].holder"></p>
                <p class="text-sm text-slate-600" x-text="step.list[step.i].policy_no + ' · ₹' + step.list[step.i].premium + ' · due ' + step.list[step.i].due_label"></p>
                <p class="text-sm" :class="step.list[step.i].phone ? 'text-slate-600' : 'text-amber-700'" x-text="step.list[step.i].phone ? '+' + step.list[step.i].phone : 'No mobile saved – WhatsApp will ask for the contact'"></p>
                <textarea x-model="step.text" rows="7" class="mt-3 w-full rounded-xl border border-slate-300 p-3 text-sm"></textarea>
                <div class="mt-3 flex flex-wrap justify-end gap-2">
                    <button type="button" class="min-h-11 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700" @click="stepNext()">Skip</button>
                    <button type="button" class="min-h-11 rounded-xl bg-emerald-600 px-5 text-sm font-semibold text-white hover:bg-emerald-700" @click="stepSend()">Send &amp; next →</button>
                </div>
            </div>
        </template>
        <template x-if="!step.list[step.i]">
            <div class="py-6 text-center">
                <p class="text-lg font-bold text-emerald-700">All done ✓</p>
                <button type="button" class="mt-3 min-h-10 rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white" @click="step.open = false">Close</button>
            </div>
        </template>
    </div>
</div>
</template>
