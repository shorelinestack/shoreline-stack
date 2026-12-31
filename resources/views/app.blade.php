<!doctype html>
<html lang="en" data-theme="modern">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="Work directly with Christopher Bittner on software fixes, websites, integrations and automation. Based in New Jersey and available worldwide.">
<link rel="icon" href="/stacked-waves.svg">
<script src="{{ asset('appearance.js') }}?v={{ filemtime(public_path('appearance.js')) }}"></script>
<link rel="stylesheet" href="/themes.css">
@vite('resources/js/app.js')
@inertiaHead
</head>
<body>
@if(request()->routeIs('profile') && session('account_status') === 'Email verified.')
    <div id="profile-loading" role="status" style="text-align:center;padding:15vh 1rem;font:1.1rem system-ui;color:var(--ink)">
        Email verified. Opening your profile…
    </div>
@endif
@inertia
</body>
</html>
