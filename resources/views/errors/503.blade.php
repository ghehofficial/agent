@extends('errors.layout')

@section('title', 'Under maintenance')

@php
    // Seconds from `php artisan down --retry=N`, if set.
    $headers = isset($exception) && method_exists($exception, 'getHeaders') ? $exception->getHeaders() : [];
    $retry = (int) ($headers['Retry-After'] ?? 0);
@endphp

@push('styles')
<style>
    .rig { position: relative; width: clamp(9rem, 44vw, 12rem); aspect-ratio: 1; margin: .25rem 0; animation: rise .7s .15s ease-out both; }
    .rig .gear { position: absolute; color: color-mix(in srgb, var(--brand) 55%, transparent); }
    .rig .gear.big { inset: 0; animation: spin 14s linear infinite; }
    .rig .gear.small { width: 42%; right: -12%; bottom: -4%; color: color-mix(in srgb, var(--accent) 70%, transparent); animation: spin 7s linear infinite reverse; }
    .rig .gear.tiny { width: 26%; left: -6%; top: 2%; color: color-mix(in srgb, var(--brand) 35%, transparent); animation: spin 5s linear infinite reverse; }
    .rig .core {
        position: absolute; inset: 27%; display: grid; place-items: center; border-radius: 50%;
        background: var(--bg); border: 1px solid var(--border); box-shadow: 0 10px 30px -12px var(--glow);
        animation: breathe 3s ease-in-out infinite;
    }
    .rig .core img { width: 62%; height: auto; }
    .rig .core .on-dark { display: none; }
    @media (prefers-color-scheme: dark) { :root:not(.light) .rig .on-light { display: none; } :root:not(.light) .rig .on-dark { display: block; } }
    :root.dark .rig .on-light { display: none; }
    :root.dark .rig .on-dark { display: block; }
    .rig .spark { position: absolute; width: 6px; height: 6px; border-radius: 50%; background: var(--accent); opacity: 0; animation: spark 2.4s ease-out infinite; }
    .rig .spark.s1 { left: 68%; top: 70%; }
    .rig .spark.s2 { left: 74%; top: 64%; animation-delay: .8s; }
    .rig .spark.s3 { left: 64%; top: 76%; animation-delay: 1.6s; }

    .progress { position: relative; width: 100%; max-width: 20rem; height: 6px; border-radius: 999px; background: var(--bg-2); border: 1px solid var(--border); overflow: hidden; animation: rise .6s .4s ease-out both; }
    .progress::after { content: ''; position: absolute; inset: 0; width: 40%; border-radius: inherit; background: linear-gradient(90deg, transparent, var(--accent), var(--brand), transparent); animation: sweep 1.8s ease-in-out infinite; }

    .status { min-height: 1.4em; font-size: .85rem; color: var(--muted); animation: rise .6s .45s ease-out both; }
    .status span { display: inline-block; animation: swap .5s ease-out; }
    .status .dots::after { content: ''; animation: dots 1.5s steps(4) infinite; }

    @keyframes spin { to { transform: rotate(360deg); } }
    @keyframes breathe { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.05); } }
    @keyframes sweep { from { transform: translateX(-110%); } to { transform: translateX(260%); } }
    @keyframes spark { 0% { opacity: 1; transform: translate(0, 0) scale(1); } 100% { opacity: 0; transform: translate(18px, -22px) scale(.2); } }
    @keyframes swap { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
    @keyframes dots { 0% { content: ''; } 25% { content: '.'; } 50% { content: '..'; } 75% { content: '...'; } }
</style>
@endpush

@php
    $gear = '<svg viewBox="0 0 100 100" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M43 4h14l2 11a36 36 0 0 1 9 4l9-6 10 10-6 9a36 36 0 0 1 4 9l11 2v14l-11 2a36 36 0 0 1-4 9l6 9-10 10-9-6a36 36 0 0 1-9 4l-2 11H43l-2-11a36 36 0 0 1-9-4l-9 6-10-10 6-9a36 36 0 0 1-4-9L4 57V43l11-2a36 36 0 0 1 4-9l-6-9 10-10 9 6a36 36 0 0 1 9-4zM50 30a20 20 0 1 0 0 40 20 20 0 1 0 0-40z"/></svg>';
@endphp

@section('content')
    <span class="eyebrow"><span class="pulse"></span>Scheduled maintenance</span>

    <div class="rig" aria-hidden="true">
        <div class="gear big">{!! $gear !!}</div>
        <div class="gear small">{!! $gear !!}</div>
        <div class="gear tiny">{!! $gear !!}</div>
        <div class="core">
            <img class="on-light" src="/brand/ghelys-mark.svg" alt="">
            <img class="on-dark" src="/brand/ghelys-mark-on-dark.svg" alt="">
        </div>
        <i class="spark s1"></i><i class="spark s2"></i><i class="spark s3"></i>
    </div>

    <h1>We're tuning things up</h1>
    <p class="lead">{{ config('app.name', 'Ghelys') }} is getting an upgrade and will be back shortly. This page checks in on its own and reloads when we're live again.</p>

    <div class="progress" role="progressbar" aria-label="Maintenance in progress"></div>
    <p class="status" aria-live="polite"><span id="status">Applying updates</span><span class="dots"></span></p>

    <div class="actions">
        <button type="button" class="btn primary" onclick="location.reload()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36L21 8M21 3v5h-5"/></svg>
            Try again
        </button>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        // Cycle status lines.
        var lines = ['Applying updates', 'Polishing the interface', 'Running final checks', 'Almost there'];
        var el = document.getElementById('status'), i = 0;
        setInterval(function () {
            i = (i + 1) % lines.length;
            var s = document.createElement('span');
            s.id = 'status'; s.textContent = lines[i];
            el.replaceWith(s); el = s;
        }, 3200);

        // Poll until the site is back, then reload.
        var wait = Math.min(Math.max({{ $retry }} || 30, 15), 120) * 1000;
        function check() {
            fetch(location.href, { method: 'HEAD', cache: 'no-store' })
                .then(function (r) { r.status !== 503 ? location.reload() : setTimeout(check, wait); })
                .catch(function () { setTimeout(check, wait); });
        }
        setTimeout(check, wait);
    })();
</script>
@endpush
