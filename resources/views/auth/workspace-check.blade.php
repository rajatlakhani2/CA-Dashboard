<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Confirm workspace — {{ \App\Support\Branding::dashboardName() }}</title>
    @include('partials.app-shell-head')
    @include('partials.public-auth-head')
</head>
<body class="pb">
    <main class="pb-auth">
        <div class="pb-auth__card">
            @include('partials.public-auth-brand', ['heading' => 'Welcome back' . ($user?->name ? ', ' . $user->name : ''), 'sub' => 'For security, confirm your firm’s Workspace ID to continue.'])

            @if (session('status'))
            <div class="pb-auth__status" role="status" style="margin-bottom:12px;padding:10px 12px;border-radius:10px;background:rgba(59,130,246,.12);color:#bfdbfe;font-size:.9rem">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
            <div class="pb-auth__errors" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
            @endif

            <form action="{{ route('workspace.check.submit') }}" method="POST">
                @csrf
                <div class="pb-field">
                    <label for="workspace">Workspace ID</label>
                    <input id="workspace" name="workspace" type="text" required autofocus autocomplete="organization" autocapitalize="none" spellcheck="false" placeholder="e.g. rla">
                    <div class="pb-field__hint">Asked every 3 hours. You don’t need your email or password.</div>
                </div>
                <button type="submit" class="pb-btn pb-btn--primary pb-btn--lg">Continue</button>
            </form>

            <form action="{{ route('logout') }}" method="POST" class="pb-auth__foot">
                @csrf
                <input type="hidden" name="full" value="1">
                Not {{ $user?->name ?? 'you' }}? <button type="submit" style="background:none;border:0;padding:0;font:inherit;font-weight:600;color:#93c5fd;cursor:pointer">Sign out of this device</button>
            </form>
        </div>
    </main>
</body>
</html>
