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
                Not {{ $user?->name ?? 'you' }}? <button type="submit" style="background:none;border:0;padding:0;font:inherit;font-weight:600;color:#93c5fd;cursor:pointer">Sign out</button>
            </form>
        </div>
    </main>
</body>
</html>
