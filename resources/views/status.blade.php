<!doctype html>
<html lang="en" data-theme="modern">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Site status · Shoreline Stack</title>
    <link rel="icon" href="/stacked-waves.svg">
    <script src="/appearance.js"></script>
    <link rel="stylesheet" href="/themes.css">
    <style>
        body { margin:0; background:var(--paper); color:var(--ink); font:1rem/1.6 system-ui,sans-serif }
        main { max-width:36rem; margin:10vh auto; padding:1.5rem }
        a { color:var(--sea); text-underline-offset:.25em }
        header,dl div { display:flex; align-items:center; gap:.75rem }
        header { font-weight:700 }
        h1 { font-size:clamp(2rem,7vw,3rem); letter-spacing:-.04em; margin:2rem 0 0 }
        p { color:var(--sea); font-weight:600; margin:.25rem 0 2rem }
        dl div { justify-content:space-between; flex-wrap:wrap; border-top:1px solid var(--line); padding:1rem 0 }
        dt { color:var(--text) }
        dd { margin:0; font-weight:600 }
    </style>
</head>
<body>
<main>
    <header><img width="34" src="/stacked-waves.svg" alt=""><a href="/">Shoreline Stack</a></header>
    <h1>Site status</h1>
    <p>● Website responding</p>
    <dl>
        <div><dt>Version</dt><dd>v{{ $version }}</dd></div>
        <div><dt>Build</dt><dd><code>{{ $build ?? 'Development' }}</code></dd></div>
        @if ($built_at)
            <div><dt>Built</dt><dd><time datetime="{{ $built_at }}">{{ gmdate('M j, Y · H:i', strtotime($built_at)) }} UTC</time></dd></div>
        @endif
    </dl>
    <a href="/api/status">View status as JSON ↗</a>
</main>
</body>
</html>
