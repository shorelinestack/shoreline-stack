<!doctype html>
<html lang="en" data-theme="modern">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Verify your account | Shoreline Stack</title>
    <link rel="stylesheet" href="/themes.css">
    <script src="/appearance.js"></script>
    <style>
        *{box-sizing:border-box}body{background:var(--sky);color:var(--ink);font:16px/1.55 system-ui;margin:0}
        main{width:min(92%,490px);margin:5vh auto;background:var(--paper);border:1px solid var(--line);border-radius:18px;padding:clamp(18px,5vw,36px)}
        h1{font-size:26px;line-height:1.2}p{color:var(--text)}b,button{color:var(--sea)}
        img{display:block;margin:auto;max-width:100%}code{display:block;overflow-wrap:anywhere;font-size:14px}
        input,button,a{display:block;font:inherit;padding:10px 14px;border-radius:9px;margin-top:12px;width:100%}
        input{border:1px solid var(--edge);background:var(--paper);color:inherit}
        button,a{font-weight:600;cursor:pointer;text-align:center;text-decoration:none;border:none;background:none}
        .primary{background:var(--sea);color:var(--on-sea)}[role=alert]{color:var(--alert)}
    </style>
</head>
<body><main>
    <b>Shoreline Stack</b>
    @if($codes)
        <h1>Save your recovery codes</h1>
        <p>Store these in a password manager before continuing. Each works once in place of an authenticator code. They won’t appear again.</p>
        @foreach($codes as $code)<code>{{ $code }}</code>@endforeach
        <a class="primary" href="/profile">Continue to profile</a>
    @elseif($step === 'email')
        <h1>Verify your email</h1>
        <p>Open the verification link sent to {{ auth()->user()->email }}. Check your spam folder if it hasn’t arrived.</p>
        @if(session('account_status'))<p role="status">{{session('account_status')}}</p>@endif
        <form action="/email/verification-notification" method="post">@csrf
            <button class="primary">Resend verification link</button>
        </form>
        <a href="/profile">I’ve verified my email</a>
    @else
        <h1>{{ $key ? 'Set up your authenticator' : 'Two-step verification' }}</h1>
        @if($key)
            <p>Scan this QR code in your authenticator app or enter the setup key manually. This setup expires in 10 minutes.</p>
            <img src="data:image/svg+xml;base64,{{ $qr }}" alt="Authenticator setup QR code">
            <details><summary>Show setup key</summary><code>{{ $key }}</code></details>
        @else
            <p>Enter the six-digit code from your authenticator app or one of your saved recovery codes.</p>
        @endif
        <form action="/security/code" method="post">@csrf
            <label>Verification code<input name="code" required autocomplete="one-time-code" maxlength="32" @if($key) inputmode="numeric" @endif></label>
            @error('code')<p role="alert">{{ $message }}</p>@enderror
            <button class="primary">Verify code</button>
        </form>
    @endif
    <form action="/logout" method="post">@csrf<button>Sign out</button></form>
</main></body></html>
