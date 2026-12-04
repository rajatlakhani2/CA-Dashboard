@extends('layouts.app')

@section('header')
<div class="flex justify-between items-center w-full">
    <span>Settings</span>
</div>
@endsection

@php
    $canFirm = auth()->user()->can('updateFirm', \App\Models\Setting::class);
    $logoUrl = \App\Support\Branding::companyLogoUrl();
@endphp

@section('content')
<div class="max-w-4xl mx-auto space-y-6" x-data="{
    tab: (window.location.hash || '#profile').replace('#', '') || 'profile',
    pick(t) { this.tab = t; window.location.hash = t; },
    scale: localStorage.getItem('app_scale') || 100,
    updateScale(val) {
        this.scale = val;
        document.documentElement.style.fontSize = val + '%';
        localStorage.setItem('app_scale', val);
    }
}" x-init="window.addEventListener('hashchange', () => { tab = (window.location.hash || '#profile').replace('#', '') || 'profile' })">

    @if(session('success'))
    <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap gap-2">
        <button type="button" @click="pick('profile')"
            :class="tab === 'profile' ? 'bg-indigo-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200'"
            class="px-4 py-2 rounded-full text-sm font-bold transition">Profile</button>
        <button type="button" @click="pick('appearance')"
            :class="tab === 'appearance' ? 'bg-indigo-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200'"
            class="px-4 py-2 rounded-full text-sm font-bold transition">Appearance</button>
        @if($canFirm)
        <button type="button" @click="pick('workspace')"
            :class="tab === 'workspace' ? 'bg-indigo-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200'"
            class="px-4 py-2 rounded-full text-sm font-bold transition">Workspace</button>
        <button type="button" @click="pick('company')"
            :class="tab === 'company' ? 'bg-indigo-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200'"
            class="px-4 py-2 rounded-full text-sm font-bold transition">Company &amp; invoices</button>
        <button type="button" @click="pick('notifications')"
            :class="tab === 'notifications' ? 'bg-indigo-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200'"
            class="px-4 py-2 rounded-full text-sm font-bold transition">Notifications</button>
        <button type="button" @click="pick('security')"
            :class="tab === 'security' ? 'bg-indigo-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200'"
            class="px-4 py-2 rounded-full text-sm font-bold transition">Security</button>
        @endif
    </div>

    <form action="{{ route('settings.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="bg-white shadow sm:rounded-xl overflow-hidden border border-slate-100">
            <div class="px-4 py-5 sm:p-6 space-y-6">

                {{-- Profile --}}
                <div x-show="tab === 'profile'" x-cloak class="space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Profile information</h3>
                        <p class="mt-1 text-sm text-gray-500">Your login identity and mobile number for WhatsApp task digests.</p>
                    </div>
                    <div class="grid grid-cols-6 gap-6">
                        <div class="col-span-6 sm:col-span-4">
                            <label for="name" class="block text-sm font-medium text-gray-700">Name</label>
                            <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}" required class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                            <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}" required class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label for="mobile" class="block text-sm font-medium text-gray-700">Mobile (WhatsApp)</label>
                            <input type="text" name="mobile" id="mobile" value="{{ old('mobile', $user->mobile) }}" required placeholder="e.g. 919876543210" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                            <p class="mt-1 text-xs text-gray-500">Include country code. Required for daily task reminders.</p>
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label for="timezone" class="block text-sm font-medium text-gray-700">Timezone</label>
                            <select id="timezone" name="timezone" class="mt-1 block w-full bg-white border border-gray-300 rounded-md shadow-sm sm:text-sm">
                                <option value="" @selected(old('timezone', $user->timezone) === null || old('timezone', $user->timezone) === '')>
                                    Firm default ({{ config('app.timezone') ?: 'Asia/Kolkata' }})
                                </option>
                                @foreach(\App\Support\UserTimezone::selectOptions() as $tzId => $tzLabel)
                                <option value="{{ $tzId }}" @selected(old('timezone', $user->timezone) === $tzId)>{{ $tzLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="border-t border-gray-200 pt-6">
                        <h3 class="text-lg font-semibold text-gray-900">Update password</h3>
                        <div class="grid grid-cols-6 gap-6 mt-4">
                            <div class="col-span-6 sm:col-span-4">
                                <label for="current_password" class="block text-sm font-medium text-gray-700">Current password</label>
                                <input type="password" name="current_password" id="current_password" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                            <div class="col-span-6 sm:col-span-4">
                                <label for="new_password" class="block text-sm font-medium text-gray-700">New password</label>
                                <input type="password" name="new_password" id="new_password" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                            <div class="col-span-6 sm:col-span-4">
                                <label for="new_password_confirmation" class="block text-sm font-medium text-gray-700">Confirm password</label>
                                <input type="password" name="new_password_confirmation" id="new_password_confirmation" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Appearance --}}
                <div x-show="tab === 'appearance'" x-cloak class="space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Look &amp; feel</h3>
                        <p class="mt-1 text-sm text-gray-500">Theme density and font size for your account.</p>
                    </div>
                    @php $myTheme = old('theme', $user->theme ?: 'firm'); $firmTheme = \App\Support\UiTheme::firmDefault(); @endphp
                    <fieldset>
                        <legend class="text-sm font-semibold text-gray-900">Layout theme</legend>
                        <p class="mt-0.5 text-xs text-gray-500">Only you see your choice. Saved with the Save button below.</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <label class="th-card">
                                <input type="radio" name="theme" value="firm" @checked($myTheme === 'firm')>
                                <span class="th-card__swatch">@foreach(\App\Support\UiTheme::THEMES[$firmTheme][3] as $c)<i style="background: {{ $c }}"></i>@endforeach</span>
                                <span class="th-card__name">Firm default</span>
                                <span class="th-card__desc">Now {{ \App\Support\UiTheme::THEMES[$firmTheme][0] }} · {{ \App\Support\UiTheme::THEMES[$firmTheme][1] }}</span>
                            </label>
                            @foreach(\App\Support\UiTheme::THEMES as $key => [$letter, $name, $desc, $sw])
                            <label class="th-card">
                                <input type="radio" name="theme" value="{{ $key }}" @checked($myTheme === $key)>
                                <span class="th-card__swatch">@foreach($sw as $c)<i style="background: {{ $c }}"></i>@endforeach</span>
                                <span class="th-card__name">{{ $letter }} · {{ $name }}</span>
                                <span class="th-card__desc">{{ $desc }}</span>
                            </label>
                            @endforeach
                        </div>
                        @if($user->role === 'partner')
                        <label class="mt-3 flex flex-wrap items-center gap-2 text-sm text-gray-700">Firm default theme (for everyone who picks “Firm default”)
                            <select name="ui_theme_default" class="min-h-10 rounded-lg border border-gray-300 bg-white px-2">
                                @foreach(\App\Support\UiTheme::THEMES as $key => [$letter, $name])<option value="{{ $key }}" @selected($firmTheme === $key)>{{ $letter }} · {{ $name }}</option>@endforeach
                            </select>
                        </label>
                        @endif
                    </fieldset>
                    <div class="grid grid-cols-6 gap-6">
                        <div class="col-span-6 sm:col-span-4">
                            <label for="font_scale" class="block text-sm font-medium text-gray-700">
                                Font size: <span x-text="scale + '%'"></span>
                            </label>
                            <input type="range" id="font_scale" min="85" max="115" step="5" x-model="scale" @input="updateScale($event.target.value)"
                                class="w-full mt-2 h-2 bg-gray-200 rounded-lg appearance-none cursor-pointer">
                            <div class="flex justify-between text-xs text-gray-500 mt-1">
                                <span>Small</span><span>Default</span><span>Large</span>
                            </div>
                        </div>
                    </div>
                    @php $currentLayoutChoice = old('dashboard_layout', $dashboardLayoutChoice ?? ''); @endphp
                    <fieldset class="border-t border-gray-200 pt-6">
                        <legend class="text-lg font-semibold text-gray-900">Dashboard layout</legend>
                        <p class="mt-1 text-sm text-gray-500">Choose how your home dashboard looks. Only you see this choice; teammates pick their own.</p>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <label class="flex gap-3 rounded-xl border p-4 cursor-pointer {{ $currentLayoutChoice === '' || $currentLayoutChoice === null ? 'border-indigo-500 bg-indigo-50' : 'border-slate-200 bg-white' }}">
                                <input type="radio" name="dashboard_layout" value="" class="mt-1" {{ $currentLayoutChoice === '' || $currentLayoutChoice === null ? 'checked' : '' }}>
                                <span>
                                    <span class="block text-sm font-semibold text-slate-900">Firm default</span>
                                    <span class="block text-xs text-slate-500 mt-0.5">Currently {{ $dashboardLayouts[$dashboardLayoutFirmDefault]['label'] ?? 'Classic' }}. Follows whatever your firm sets.</span>
                                </span>
                            </label>
                            @foreach($dashboardLayouts as $key => $layout)
                            <label class="flex gap-3 rounded-xl border p-4 {{ $layout['available'] ? 'cursor-pointer' : 'opacity-60 cursor-not-allowed' }} {{ $currentLayoutChoice === $key ? 'border-indigo-500 bg-indigo-50' : 'border-slate-200 bg-white' }}">
                                <input type="radio" name="dashboard_layout" value="{{ $key }}" class="mt-1" {{ $currentLayoutChoice === $key ? 'checked' : '' }} {{ $layout['available'] ? '' : 'disabled' }}>
                                <span>
                                    <span class="block text-sm font-semibold text-slate-900">{{ $layout['label'] }}
                                        @unless($layout['available'])<span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold uppercase text-amber-800">Coming soon</span>@endunless
                                    </span>
                                    <span class="block text-xs text-slate-500 mt-0.5">{{ $layout['description'] }}</span>
                                </span>
                            </label>
                            @endforeach
                        </div>
                        @error('dashboard_layout')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">Theme gallery</p>
                            <p class="text-xs text-slate-500 mt-0.5">Preview five colour palettes side by side.</p>
                        </div>
                        <a href="{{ route('demo.themes') }}" target="_blank" rel="noopener" class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Open gallery →</a>
                    </div>
                </div>

                @if($canFirm)
                {{-- Workspace --}}
                <div x-show="tab === 'workspace'" x-cloak class="space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Dashboard name</h3>
                        <p class="mt-1 text-sm text-gray-500">Shown in the sidebar, browser tab, and login screen (separate from your legal name on invoices).</p>
                    </div>
                    <div class="grid grid-cols-6 gap-6">
                        <div class="col-span-6 sm:col-span-4">
                            <label for="dashboard_name" class="block text-sm font-medium text-gray-700">Display name</label>
                            <input type="text" name="dashboard_name" id="dashboard_name" value="{{ old('dashboard_name', $dashboard_name ?? \App\Support\Branding::DEFAULT_NAME) }}" placeholder="e.g. Vouchex" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            <p class="mt-1.5 text-xs text-gray-500">Preview: <span class="font-semibold text-gray-800">{{ old('dashboard_name', $dashboard_name ?? \App\Support\Branding::DEFAULT_NAME) }}</span></p>
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label for="dashboard_tagline" class="block text-sm font-medium text-gray-700">Login tagline <span class="text-gray-400 font-normal">(optional)</span></label>
                            <input type="text" name="dashboard_tagline" id="dashboard_tagline" value="{{ old('dashboard_tagline', $dashboard_tagline ?? '') }}" placeholder="Finance &amp; compliance workspace" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                    </div>

                    <div class="border-t border-gray-200 pt-6">
                        <h3 class="text-lg font-semibold text-gray-900">Default dashboard layout</h3>
                        <p class="mt-1 text-sm text-gray-500">Used by anyone who hasn't picked their own layout, including new staff.</p>
                        <div class="mt-4 col-span-6 sm:col-span-4 max-w-md">
                            <label for="default_dashboard_layout" class="block text-sm font-medium text-gray-700">Firm default</label>
                            <select id="default_dashboard_layout" name="{{ \App\Support\DashboardLayout::FIRM_SETTING_KEY }}" class="mt-1 block w-full bg-white border border-gray-300 rounded-md shadow-sm sm:text-sm">
                                @foreach($dashboardLayouts as $key => $layout)
                                <option value="{{ $key }}" {{ $dashboardLayoutFirmDefault === $key ? 'selected' : '' }} {{ $layout['available'] ? '' : 'disabled' }}>{{ $layout['label'] }}{{ $layout['available'] ? '' : ' (coming soon)' }}</option>
                                @endforeach
                            </select>
                            @error(\App\Support\DashboardLayout::FIRM_SETTING_KEY)<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="border-t border-gray-200 pt-6">
                        <h3 class="text-lg font-semibold text-gray-900">Workspace profile</h3>
                        <div class="mt-4 space-y-4">
                            @foreach($workspaceTypes as $typeKey => $typeLabel)
                            <label class="flex items-start gap-3 rounded-xl border p-4 cursor-pointer transition {{ ($workspaceType ?? 'ca_firm') === $typeKey ? 'border-indigo-400 bg-indigo-50/60' : 'border-gray-200 hover:border-indigo-200' }}">
                                <input type="radio" name="workspace_type" value="{{ $typeKey }}" class="mt-1 text-indigo-600" {{ ($workspaceType ?? 'ca_firm') === $typeKey ? 'checked' : '' }}>
                                <span>
                                    <span class="block text-sm font-semibold text-gray-900">{{ $typeLabel }}</span>
                                    <span class="block text-xs text-gray-500 mt-0.5">{{ $workspaceDescriptions[$typeKey] ?? '' }}</span>
                                </span>
                            </label>
                            @endforeach
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="apply_workspace_preset" value="1" checked class="rounded border-gray-300 text-indigo-600">
                                Apply recommended module preset when saving
                            </label>
                        </div>
                    </div>

                    <div class="border-t border-gray-200 pt-6">
                        <h3 class="text-lg font-semibold text-gray-900">Firm modules</h3>
                        <div class="mt-4 space-y-5">
                            @foreach($moduleGroups as $groupLabel => $moduleKeys)
                            <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">{{ $groupLabel }}</p>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                    @foreach($moduleKeys as $moduleKey)
                                    @php $locked = in_array($moduleKey, \App\Support\ModuleGate::FIRM_ALWAYS_ON, true); @endphp
                                    <label class="flex items-center gap-2 text-sm text-slate-700 bg-white rounded-lg px-3 py-2 border border-slate-200 {{ $locked ? 'opacity-60' : 'cursor-pointer hover:border-indigo-200' }}">
                                        <input type="checkbox" name="firm_modules[{{ $moduleKey }}]" value="1" {{ ($firmModules[$moduleKey] ?? true) ? 'checked' : '' }} {{ $locked ? 'checked disabled' : '' }} class="rounded border-slate-300 text-indigo-600">
                                        <span>{{ \App\Support\ModuleAccess::MODULES[$moduleKey] ?? $moduleKey }}</span>
                                    </label>
                                    @endforeach
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Company & invoices --}}
                <div x-show="tab === 'company'" x-cloak class="space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Company details</h3>
                        <p class="mt-1 text-sm text-gray-500">Legal firm information and logo on invoices (screen + PDF).</p>
                    </div>
                    @if($logoUrl)
                    <div class="flex items-center gap-4 p-4 rounded-xl border border-slate-200 bg-slate-50">
                        <img src="{{ $logoUrl }}" alt="Current logo" class="max-h-14 max-w-[160px] object-contain bg-white rounded-lg p-2 border border-slate-200">
                        <p class="text-xs text-slate-500">Current logo · upload a new file below to replace</p>
                    </div>
                    @endif
                    <div class="grid grid-cols-6 gap-6">
                        <div class="col-span-6 sm:col-span-4">
                            <label for="company_logo" class="block text-sm font-medium text-gray-700">Upload logo</label>
                            <input type="file" name="company_logo" id="company_logo" accept="image/png,image/jpeg,image/webp,image/gif" class="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                            <p class="mt-1 text-xs text-gray-500">PNG or JPG, max 2 MB. Stored under public/storage.</p>
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label for="company_logo_path" class="block text-sm font-medium text-gray-700">Or logo path (under public/)</label>
                            <input type="text" name="company_logo_path" id="company_logo_path" value="{{ old('company_logo_path', $company_logo_path ?? '') }}" placeholder="images/logo.png" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label for="company_name" class="block text-sm font-medium text-gray-700">Firm / business name</label>
                            <input type="text" name="company_name" id="company_name" value="{{ old('company_name', $company_name) }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label for="company_tagline" class="block text-sm font-medium text-gray-700">Tagline</label>
                            <input type="text" name="company_tagline" id="company_tagline" value="{{ old('company_tagline', $company_tagline ?? '') }}" placeholder="Chartered Accountants" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6">
                            <label for="company_address" class="block text-sm font-medium text-gray-700">Office address</label>
                            <textarea name="company_address" id="company_address" rows="3" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">{{ old('company_address', $company_address) }}</textarea>
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="company_phone" class="block text-sm font-medium text-gray-700">Phone</label>
                            <input type="text" name="company_phone" id="company_phone" value="{{ old('company_phone', $company_phone ?? '') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="company_email" class="block text-sm font-medium text-gray-700">Email</label>
                            <input type="email" name="company_email" id="company_email" value="{{ old('company_email', $company_email) }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="company_website" class="block text-sm font-medium text-gray-700">Website</label>
                            <input type="text" name="company_website" id="company_website" value="{{ old('company_website', $company_website ?? '') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="firm_gstin" class="block text-sm font-medium text-gray-700">GSTIN</label>
                            <input type="text" name="firm_gstin" id="firm_gstin" value="{{ old('firm_gstin', $firm_gstin ?? '') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="firm_pan" class="block text-sm font-medium text-gray-700">PAN</label>
                            <input type="text" name="firm_pan" id="firm_pan" value="{{ old('firm_pan', $firm_pan ?? '') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="firm_state_name" class="block text-sm font-medium text-gray-700">State</label>
                            <input type="text" name="firm_state_name" id="firm_state_name" value="{{ old('firm_state_name', $firm_state_name ?? 'Gujarat') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-2">
                            <label for="firm_state_code" class="block text-sm font-medium text-gray-700">State code</label>
                            <input type="text" name="firm_state_code" id="firm_state_code" value="{{ old('firm_state_code', $firm_state_code ?? '24') }}" maxlength="2" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-2">
                            <label for="default_sac_code" class="block text-sm font-medium text-gray-700">Default SAC</label>
                            <input type="text" name="default_sac_code" id="default_sac_code" value="{{ old('default_sac_code', $default_sac_code ?? '998221') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-2">
                            <label for="default_gst_rate" class="block text-sm font-medium text-gray-700">Default GST %</label>
                            <input type="number" name="default_gst_rate" id="default_gst_rate" value="{{ old('default_gst_rate', $default_gst_rate ?? '18') }}" step="0.01" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                    </div>

                    @php
                        $bankRows = old('bank_accounts');
                        if (! is_array($bankRows)) {
                            $bankRows = [];
                            foreach ($bankAccounts ?? [] as $acc) {
                                $bankRows['id-'.$acc->id] = $acc->only(['id', 'label', 'bank_name', 'account_name', 'account_number', 'ifsc', 'branch', 'upi_id']);
                            }
                        }
                        $bankRowsJs = collect($bankRows)->map(fn ($r, $k) => array_merge(
                            ['id' => null, 'label' => '', 'bank_name' => '', 'account_name' => '', 'account_number' => '', 'ifsc' => '', 'branch' => '', 'upi_id' => ''],
                            array_map(fn ($v) => $v ?? '', (array) $r),
                            ['key' => (string) $k]
                        ))->values();
                        $bankDefaultKey = (string) old('bank_default', ($d = collect($bankAccounts ?? [])->firstWhere('is_default', true)) ? 'id-'.$d->id : '');
                        $bankErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'bank_'))->flatten()->unique();
                    @endphp
                    <div class="border-t border-gray-200 pt-6" id="bank-accounts"
                         x-data="{
                            rows: @js($bankRowsJs),
                            def: @js($bankDefaultKey),
                            n: 0,
                            add() {
                                const key = 'new-' + Date.now() + '-' + (this.n++);
                                this.rows.push({ key, id: null, label: '', bank_name: '', account_name: '', account_number: '', ifsc: '', branch: '', upi_id: '' });
                                if (!this.def || !this.rows.some(r => r.key === this.def)) this.def = this.rows[0].key;
                            },
                            remove(i) {
                                const gone = this.rows.splice(i, 1)[0];
                                if (gone && gone.key === this.def) this.def = this.rows.length ? this.rows[0].key : '';
                            },
                            init() {
                                if (!this.rows.length) this.add();
                                if (!this.def || !this.rows.some(r => r.key === this.def)) this.def = this.rows[0].key;
                            }
                         }">
                        <input type="hidden" name="bank_accounts_submitted" value="1">
                        <input type="hidden" name="bank_default" :value="def">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900">Bank accounts</h3>
                                <p class="mt-1 text-sm text-gray-500">Add every account your clients can pay into. The <strong>default</strong> prints on invoices unless you pick another one on the invoice.</p>
                            </div>
                            <button type="button" @click="add()"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-100">
                                <span aria-hidden="true">+</span> Add bank account
                            </button>
                        </div>

                        @if($bankErrors->isNotEmpty())
                        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            @foreach($bankErrors as $message)<div>{{ $message }}</div>@endforeach
                        </div>
                        @endif

                        <div class="mt-4 space-y-4">
                            <template x-for="(row, i) in rows" :key="row.key">
                                <div class="rounded-xl border p-4 sm:p-5 transition"
                                     :class="def === row.key ? 'border-indigo-300 bg-indigo-50/40 ring-1 ring-indigo-200' : 'border-gray-200 bg-white'">
                                    <input type="hidden" :name="'bank_accounts[' + row.key + '][id]'" :value="row.id ?? ''">
                                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                                        <label class="inline-flex items-center gap-2 text-sm font-semibold cursor-pointer"
                                               :class="def === row.key ? 'text-indigo-700' : 'text-gray-600'">
                                            <input type="radio" class="text-indigo-600 focus:ring-indigo-500" :checked="def === row.key" @change="def = row.key">
                                            <span x-text="def === row.key ? 'Default on invoices' : 'Make default'"></span>
                                        </label>
                                        <button type="button" @click="remove(i)" x-show="rows.length > 1 || row.id"
                                                class="text-sm font-medium text-red-600 hover:text-red-700">Remove</button>
                                    </div>
                                    <div class="grid grid-cols-6 gap-4">
                                        <div class="col-span-6 sm:col-span-2">
                                            <label class="block text-sm font-medium text-gray-700" :for="'bank-label-' + row.key">Nickname</label>
                                            <input type="text" maxlength="60" placeholder="e.g. Current A/c" :id="'bank-label-' + row.key" :name="'bank_accounts[' + row.key + '][label]'" x-model="row.label" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                                        </div>
                                        <div class="col-span-6 sm:col-span-2">
                                            <label class="block text-sm font-medium text-gray-700" :for="'bank-name-' + row.key">Bank name</label>
                                            <input type="text" maxlength="100" placeholder="e.g. HDFC Bank" :id="'bank-name-' + row.key" :name="'bank_accounts[' + row.key + '][bank_name]'" x-model="row.bank_name" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                                        </div>
                                        <div class="col-span-6 sm:col-span-2">
                                            <label class="block text-sm font-medium text-gray-700" :for="'bank-branch-' + row.key">Branch</label>
                                            <input type="text" maxlength="100" :id="'bank-branch-' + row.key" :name="'bank_accounts[' + row.key + '][branch]'" x-model="row.branch" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                                        </div>
                                        <div class="col-span-6 sm:col-span-3">
                                            <label class="block text-sm font-medium text-gray-700" :for="'bank-acname-' + row.key">Account holder name</label>
                                            <input type="text" maxlength="255" :id="'bank-acname-' + row.key" :name="'bank_accounts[' + row.key + '][account_name]'" x-model="row.account_name" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                                        </div>
                                        <div class="col-span-6 sm:col-span-3">
                                            <label class="block text-sm font-medium text-gray-700" :for="'bank-acno-' + row.key">Account number</label>
                                            <input type="text" inputmode="numeric" maxlength="30" autocomplete="off" :id="'bank-acno-' + row.key" :name="'bank_accounts[' + row.key + '][account_number]'" x-model="row.account_number" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm tabular-nums">
                                        </div>
                                        <div class="col-span-6 sm:col-span-3">
                                            <label class="block text-sm font-medium text-gray-700" :for="'bank-ifsc-' + row.key">IFSC</label>
                                            <input type="text" maxlength="11" placeholder="HDFC0001234" :id="'bank-ifsc-' + row.key" :name="'bank_accounts[' + row.key + '][ifsc]'" x-model="row.ifsc" @input="row.ifsc = row.ifsc.toUpperCase()" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm uppercase">
                                        </div>
                                        <div class="col-span-6 sm:col-span-3">
                                            <label class="block text-sm font-medium text-gray-700" :for="'bank-upi-' + row.key">UPI ID</label>
                                            <input type="text" maxlength="100" placeholder="firm@hdfcbank" :id="'bank-upi-' + row.key" :name="'bank_accounts[' + row.key + '][upi_id]'" x-model="row.upi_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                        <p class="mt-3 text-xs text-gray-500">Click <strong>Save changes</strong> at the bottom to keep your edits. Removed accounts stay on invoices that already used them.</p>
                    </div>

                    <div class="border-t border-gray-200 pt-6">
                        <h3 class="text-lg font-semibold text-gray-900">Invoice PDF format</h3>
                        <div class="grid grid-cols-6 gap-6 mt-4">
                            <div class="col-span-6 sm:col-span-4">
                                <label for="invoice_title" class="block text-sm font-medium text-gray-700">Invoice heading</label>
                                <input type="text" name="invoice_title" id="invoice_title" value="{{ old('invoice_title', $invoice_title ?? 'TAX INVOICE') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                            <div class="col-span-6 sm:col-span-4">
                                <label for="invoice_number_prefix" class="block text-sm font-medium text-gray-700">Number prefix (reference)</label>
                                <input type="text" name="invoice_number_prefix" id="invoice_number_prefix" value="{{ old('invoice_number_prefix', $invoice_number_prefix ?? 'RLA/25-26/') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                            <div class="col-span-6 sm:col-span-2">
                                <label for="invoice_payment_days" class="block text-sm font-medium text-gray-700">Payment due (days)</label>
                                <input type="text" name="invoice_payment_days" id="invoice_payment_days" value="{{ old('invoice_payment_days', $invoice_payment_days ?? '15') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                            <div class="col-span-6 sm:col-span-2">
                                <label for="invoice_jurisdiction" class="block text-sm font-medium text-gray-700">Jurisdiction</label>
                                <input type="text" name="invoice_jurisdiction" id="invoice_jurisdiction" value="{{ old('invoice_jurisdiction', $invoice_jurisdiction ?? 'Ahmedabad') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                            <div class="col-span-6 sm:col-span-4">
                                <label for="invoice_signatory_name" class="block text-sm font-medium text-gray-700">Signatory name</label>
                                <input type="text" name="invoice_signatory_name" id="invoice_signatory_name" value="{{ old('invoice_signatory_name', $invoice_signatory_name ?? '') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                            </div>
                            <div class="col-span-6 sm:col-span-4">
                                <label for="invoice_show_gst_breakup" class="block text-sm font-medium text-gray-700">Show GST columns</label>
                                <select name="invoice_show_gst_breakup" id="invoice_show_gst_breakup" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                                    <option value="1" {{ ($invoice_show_gst_breakup ?? '1') == '1' ? 'selected' : '' }}>Yes</option>
                                    <option value="0" {{ ($invoice_show_gst_breakup ?? '1') == '0' ? 'selected' : '' }}>No</option>
                                </select>
                            </div>
                            <div class="col-span-6">
                                <label for="invoice_footer" class="block text-sm font-medium text-gray-700">Footer note</label>
                                <textarea name="invoice_footer" id="invoice_footer" rows="2" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">{{ old('invoice_footer', $invoice_footer ?? '') }}</textarea>
                            </div>
                            <div class="col-span-6">
                                <label for="invoice_terms" class="block text-sm font-medium text-gray-700">Terms &amp; conditions</label>
                                <textarea name="invoice_terms" id="invoice_terms" rows="3" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">{{ old('invoice_terms', $invoice_terms ?? '') }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Notifications --}}
                <div x-show="tab === 'notifications'" x-cloak class="space-y-6">
                    @php
                        $pushUser = auth()->user();
                        $pushTypes = \App\Services\PushNotificationService::TYPES;
                        if (! $pushUser->managesFirmModules()) {
                            unset($pushTypes['payment_received']);
                        }
                    @endphp
                    <div class="rounded-xl border border-slate-200 p-5 space-y-4" data-settings-push>
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">Phone app notifications</h3>
                            <p class="mt-1 text-sm text-gray-500">
                                Alerts on phones where you use the CA Dashboard Android app.
                                <a href="{{ route('app.download') }}" class="font-semibold text-indigo-600 underline">Get the app</a>
                            </p>
                        </div>
                        <input type="hidden" name="push_prefs_present" value="1">
                        <div class="space-y-3">
                            @foreach($pushTypes as $key => $label)
                            <label class="flex items-start gap-3">
                                <input type="checkbox" name="push_prefs[]" value="{{ $key }}" class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-indigo-600"
                                    {{ $pushUser->wantsPush($key) ? 'checked' : '' }}>
                                <span class="text-sm text-gray-800">{{ $label }}</span>
                            </label>
                            @endforeach
                        </div>
                        @unless(app(\App\Services\PushNotificationService::class)->isConfigured())
                        <p class="text-xs text-amber-700 bg-amber-50 rounded-lg px-3 py-2">Push notifications switch on once Firebase is connected on the server.</p>
                        @endunless
                        <div class="native-app-only hidden border-t border-slate-100 pt-4" x-data="{ lock: (localStorage.getItem('app-lock') || 'on') === 'on' }">
                            <label class="flex items-start gap-3">
                                <input type="checkbox" x-model="lock" @change="localStorage.setItem('app-lock', lock ? 'on' : 'off')" class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-indigo-600">
                                <span class="text-sm text-gray-800">
                                    Lock this app with fingerprint or face unlock
                                    <span class="block text-xs text-gray-500">Asked when you open the app and after it has been in the background for a minute. Applies to this phone only.</span>
                                </span>
                            </label>
                        </div>
                    </div>
                    <a href="{{ route('settings.automations') }}" class="flex items-center justify-between gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4 hover:border-indigo-300">
                        <span>
                            <span class="block text-sm font-semibold text-indigo-900">Automations</span>
                            <span class="block text-sm text-indigo-800">Morning WhatsApp briefs, client payment and document reminders, weekly partner summary.</span>
                        </span>
                        <span class="text-sm font-semibold text-indigo-700">Open →</span>
                    </a>
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">WhatsApp reminders</h3>
                        <p class="mt-1 text-sm text-gray-500">Daily task digests go to each team member&apos;s mobile at the times below. Partners also get a firm-wide summary.</p>
                    </div>
                    <div class="grid grid-cols-6 gap-6">
                        <div class="col-span-6 sm:col-span-3">
                            <label for="reminder_time_1" class="block text-sm font-medium text-gray-700">Morning reminder</label>
                            <input type="time" name="reminder_time_1" id="reminder_time_1" value="{{ old('reminder_time_1', $reminder_time_1 ?? '10:00') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="reminder_time_2" class="block text-sm font-medium text-gray-700">Evening reminder</label>
                            <input type="time" name="reminder_time_2" id="reminder_time_2" value="{{ old('reminder_time_2', $reminder_time_2 ?? '18:00') }}" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                        </div>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/80 p-5 space-y-3">
                        <p class="text-sm font-semibold text-emerald-900">How to test WhatsApp</p>
                        <ol class="text-sm text-emerald-800 list-decimal pl-5 space-y-1.5">
                            <li>Set <code class="text-xs bg-white/80 px-1 rounded">WHATSAPP_TOKEN</code> and <code class="text-xs bg-white/80 px-1 rounded">WHATSAPP_PHONE_NUMBER_ID</code> in your server <code class="text-xs bg-white/80 px-1 rounded">.env</code>.</li>
                            <li>Ensure every user has a mobile with country code in Profile → Mobile.</li>
                            <li>Open the <a href="{{ route('whatsapp.index') }}" class="font-semibold underline">WhatsApp test page</a> and send a template to a client.</li>
                            <li>Run <code class="text-xs bg-white/80 px-1 rounded">php artisan tasks:send-reminders</code> on the server to simulate the scheduled digest.</li>
                            <li>Production cron must run <code class="text-xs bg-white/80 px-1 rounded">php artisan schedule:run</code> every minute (times use these settings).</li>
                        </ol>
                        <a href="{{ route('whatsapp.index') }}" class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                            Open WhatsApp automation →
                        </a>
                    </div>
                </div>

                {{-- Security --}}
                <div x-show="tab === 'security'" x-cloak class="space-y-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Security &amp; data</h3>
                        <p class="mt-1 text-sm text-gray-500">Auto-logout after inactivity and nightly backups (backups need the server cron).</p>
                    </div>
                    <div class="grid grid-cols-6 gap-6">
                        <div class="col-span-6 sm:col-span-3">
                            <label for="auto_logout_minutes" class="block text-sm font-medium text-gray-700">Auto-logout after inactivity (minutes)</label>
                            <input type="number" name="auto_logout_minutes" id="auto_logout_minutes" min="0" max="120" step="1"
                                value="{{ old('auto_logout_minutes', max(0, (int) ($auto_logout_minutes ?? 0))) }}"
                                class="mt-1 block w-full max-w-[10rem] rounded-md border border-gray-300 px-3 py-2 shadow-sm sm:text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <p class="mt-2 text-xs text-gray-500"><strong>0 = off</strong> (default): nobody is signed out for being idle. Any number from 1 to 120 signs people out after that many idle minutes, with a one-minute warning. Separately, every 3 hours everyone confirms the firm's Workspace ID to continue.</p>
                            @error('auto_logout_minutes')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <div class="col-span-6 sm:col-span-3">
                            <label for="auto_backup_enabled" class="block text-sm font-medium text-gray-700">Automatic nightly backup</label>
                            <select name="auto_backup_enabled" id="auto_backup_enabled" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm sm:text-sm">
                                <option value="1" {{ ($auto_backup_enabled ?? '1') == '1' ? 'selected' : '' }}>Enabled (daily)</option>
                                <option value="0" {{ ($auto_backup_enabled ?? '1') == '0' ? 'selected' : '' }}>Disabled</option>
                            </select>
                            <p class="mt-2 text-xs text-gray-500">Manual backup: <a href="{{ route('system.index') }}" class="text-indigo-600 hover:underline">System Health</a>.</p>
                        </div>
                    </div>
                </div>
                @endif

            </div>
            <div class="px-4 py-3 bg-gray-50 text-right sm:px-6 border-t border-slate-100">
                <button type="submit" class="inline-flex justify-center py-2 px-5 border border-transparent shadow-sm text-sm font-semibold rounded-lg text-white bg-indigo-600 hover:bg-indigo-700">
                    Save changes
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
