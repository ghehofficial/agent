@php
    // Self-contained on purpose: must render when Vite assets or the app are down.
    $appearance = request()->cookies->get('appearance', 'system');
    $appName = config('app.name', 'Ghelys');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $appearance === 'dark', 'light' => $appearance === 'light'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0b2447">
    <title>@yield('title') · {{ $appName }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @stack('head')
    <style>
        :root {
            --bg: #ffffff;
            --bg-2: #f3f6fb;
            --fg: #0b2447;
            --muted: #5b6b85;
            --border: #e3e9f3;
            --brand: #2a63b0;
            --brand-deep: #0a1f4d;
            --accent: #14b8a6;
            --glow: rgb(42 99 176 / 0.18);
            --btn-fg: #ffffff;
            --dot: rgb(11 36 71 / 0.09);
            color-scheme: light;
        }
        @media (prefers-color-scheme: dark) {
            :root:not(.light) {
                --bg: #07142b; --bg-2: #0b1d3a; --fg: #eef4ff; --muted: #9fb0cc; --border: #1c3157;
                --brand: #5ff5dd; --brand-deep: #14b8a6; --accent: #2ee6c8; --glow: rgb(46 230 200 / 0.16);
                --btn-fg: #0b2447; --dot: rgb(238 244 255 / 0.07); color-scheme: dark;
            }
        }
        :root.dark {
            --bg: #07142b; --bg-2: #0b1d3a; --fg: #eef4ff; --muted: #9fb0cc; --border: #1c3157;
            --brand: #5ff5dd; --brand-deep: #14b8a6; --accent: #2ee6c8; --glow: rgb(46 230 200 / 0.16);
            --btn-fg: #0b2447; --dot: rgb(238 244 255 / 0.07); color-scheme: dark;
        }

        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body {
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            background: var(--bg);
            color: var(--fg);
            font-family: 'Sora', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        /* Backdrop: dotted grid + two drifting glows */
        .backdrop { position: fixed; inset: 0; z-index: 0; pointer-events: none; overflow: hidden; }
        .backdrop::before {
            content: ''; position: absolute; inset: -40px;
            background-image: radial-gradient(var(--dot) 1.2px, transparent 1.2px);
            background-size: 22px 22px;
            mask-image: radial-gradient(ellipse at center, #000 30%, transparent 75%);
            animation: grid-drift 24s linear infinite;
        }
        .glow { position: absolute; width: 60vmax; height: 60vmax; border-radius: 50%; filter: blur(60px); background: var(--glow); }
        .glow.a { top: -30vmax; left: -20vmax; animation: float-a 18s ease-in-out infinite alternate; }
        .glow.b { bottom: -35vmax; right: -25vmax; animation: float-b 22s ease-in-out infinite alternate; }

        .shell {
            position: relative; z-index: 1; flex: 1;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 1.5rem; text-align: center;
            padding: max(2rem, env(safe-area-inset-top)) 16px max(2rem, env(safe-area-inset-bottom));
            width: 100%; max-width: 40rem; margin: 0 auto;
        }

        .brand { display: inline-flex; align-items: center; gap: .5rem; color: var(--fg); text-decoration: none; font-weight: 600; letter-spacing: .02em; animation: rise .6s ease-out both; }
        .brand img { width: 28px; height: auto; }
        .brand .on-dark { display: none; }
        @media (prefers-color-scheme: dark) { :root:not(.light) .brand .on-light { display: none; } :root:not(.light) .brand .on-dark { display: block; } }
        :root.dark .brand .on-light { display: none; }
        :root.dark .brand .on-dark { display: block; }

        .eyebrow {
            display: inline-flex; align-items: center; gap: .5rem;
            font-size: .75rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase;
            color: var(--muted); padding: .35rem .75rem; border: 1px solid var(--border); border-radius: 999px;
            background: color-mix(in srgb, var(--bg-2) 70%, transparent);
            animation: rise .6s .1s ease-out both;
        }
        .eyebrow .pulse { width: .5rem; height: .5rem; border-radius: 50%; background: var(--accent); box-shadow: 0 0 0 0 var(--accent); animation: ping 1.8s ease-out infinite; }

        h1 { margin: 0; font-size: clamp(1.5rem, 5.5vw, 2.25rem); line-height: 1.2; font-weight: 700; animation: rise .6s .25s ease-out both; }
        p.lead { margin: 0; color: var(--muted); font-size: 1rem; line-height: 1.6; max-width: 32rem; animation: rise .6s .35s ease-out both; }

        .actions { display: flex; flex-direction: column; gap: .75rem; width: 100%; max-width: 20rem; animation: rise .6s .45s ease-out both; }
        @media (min-width: 30rem) { .actions { flex-direction: row; justify-content: center; max-width: none; width: auto; } }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
            min-height: 44px; padding: .65rem 1.25rem; border-radius: .625rem;
            font: inherit; font-size: .9rem; font-weight: 600; text-decoration: none; cursor: pointer;
            border: 1px solid var(--border); background: var(--bg); color: var(--fg);
            transition: transform .2s ease, box-shadow .2s ease, background .2s ease;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 8px 24px -10px var(--glow); }
        .btn:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }
        .btn.primary { background: linear-gradient(135deg, var(--brand), var(--brand-deep)); color: var(--btn-fg); border-color: transparent; }
        .btn svg { width: 1rem; height: 1rem; }

        .foot { position: relative; z-index: 1; text-align: center; font-size: .75rem; color: var(--muted); padding: 0 16px max(1rem, env(safe-area-inset-bottom)); }

        @keyframes rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
        @keyframes ping { 0% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--accent) 70%, transparent); } 80%, 100% { box-shadow: 0 0 0 10px transparent; } }
        @keyframes grid-drift { to { transform: translate(22px, 22px); } }
        @keyframes float-a { to { transform: translate(12vmax, 8vmax) scale(1.1); } }
        @keyframes float-b { to { transform: translate(-10vmax, -6vmax) scale(1.15); } }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: 1ms !important; animation-iteration-count: 1 !important; transition: none !important; }
        }
    </style>
    @stack('styles')
</head>
<body>
    <div class="backdrop" aria-hidden="true"><div class="glow a"></div><div class="glow b"></div></div>

    <main class="shell">
        <a href="/" class="brand" aria-label="{{ $appName }} home">
            <img class="on-light" src="/brand/ghelys-mark.svg" alt="" width="28" height="23">
            <img class="on-dark" src="/brand/ghelys-mark-on-dark.svg" alt="" width="28" height="23">
            <span>{{ $appName }}</span>
        </a>

        @yield('content')
    </main>

    <footer class="foot">&copy; {{ date('Y') }} {{ $appName }}</footer>

    @stack('scripts')
</body>
</html>
