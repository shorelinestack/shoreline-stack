<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Verifying your email | Shoreline Stack</title>
    <style>
        body{margin:0;display:grid;place-items:center;min-height:100svh;background:#eff8fa;color:#12344a;font:1rem/1.55 system-ui}
        main{padding:2rem;text-align:center}strong{color:#08756f}h1{font-size:1.6rem;margin:.6rem 0}
        .ring{margin:1.5rem auto 0;width:2rem;height:2rem;border:4px solid #b9dfdd;border-top-color:#08756f;border-radius:50%}
        @media(prefers-reduced-motion:no-preference){.ring{animation:spin 1s linear infinite}}
        @keyframes spin{to{transform:rotate(360deg)}}
        @media(prefers-color-scheme:dark){body{background:#102430;color:#eefaff}strong{color:#76ddd3}}
        button{background:#08756f;color:white;border:0;border-radius:.6rem;font:inherit;padding:.6rem 1rem;cursor:pointer}
    </style>
</head>
<body>
<main>
    <strong>Shoreline Stack</strong>
    <div class="ring" aria-hidden="true"></div>
    <h1 role="status">Verifying your email…</h1>
    <p>Keep this tab open while we confirm your address.</p>
    <form method="post">@csrf
        <button>Continue verification</button>
    </form>
</main>
<script>
    const form = document.querySelector('form')
    form.hidden = true
    requestAnimationFrame(() => requestAnimationFrame(() => form.submit()))
    setTimeout(() => { form.hidden = false }, 15000)
</script>
</body>
</html>
