@extends('errors.layout')

@section('title', 'Page not found')

@push('styles')
<style>
    .scene { position: relative; display: flex; align-items: center; justify-content: center; gap: clamp(.25rem, 2vw, 1rem); margin: .5rem 0; animation: rise .7s .15s ease-out both; }
    .digit {
        font-size: clamp(5.5rem, 26vw, 9.5rem); font-weight: 800; line-height: 1; letter-spacing: -.04em;
        background: linear-gradient(160deg, var(--brand), var(--brand-deep));
        -webkit-background-clip: text; background-clip: text; color: transparent;
        animation: bob 4.2s ease-in-out infinite;
    }
    .digit.r { animation-delay: -2.1s; }

    /* The "0" is an orbit with the mark drifting inside it */
    .orbit { position: relative; width: clamp(5rem, 24vw, 8.5rem); aspect-ratio: 1; }
    .orbit .track { position: absolute; inset: 0; border-radius: 50%; border: 2px dashed color-mix(in srgb, var(--brand) 45%, transparent); animation: spin 22s linear infinite; }
    .orbit .ring { position: absolute; inset: 14%; border-radius: 50%; border: 1px solid var(--border); }
    .orbit .sat { position: absolute; inset: 0; animation: spin 6s linear infinite; }
    .orbit .sat::after { content: ''; position: absolute; top: -6px; left: 50%; width: 12px; height: 12px; margin-left: -6px; border-radius: 50%; background: var(--accent); box-shadow: 0 0 14px 2px var(--accent); }
    .orbit .sat.slow { animation-duration: 11s; animation-direction: reverse; inset: 14%; }
    .orbit .sat.slow::after { width: 7px; height: 7px; margin-left: -3.5px; top: -3.5px; background: var(--brand); box-shadow: 0 0 10px 1px var(--brand); }
    .orbit .core { position: absolute; inset: 30%; display: grid; place-items: center; animation: drift 5s ease-in-out infinite; }
    .orbit .core img { width: 100%; height: auto; filter: drop-shadow(0 6px 14px var(--glow)); }
    .orbit .core .on-dark { display: none; }
    @media (prefers-color-scheme: dark) { :root:not(.light) .orbit .on-light { display: none; } :root:not(.light) .orbit .on-dark { display: block; } }
    :root.dark .orbit .on-light { display: none; }
    :root.dark .orbit .on-dark { display: block; }

    .path {
        max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .8rem;
        color: var(--muted); padding: .4rem .75rem; border-radius: .5rem; background: var(--bg-2); border: 1px solid var(--border);
        animation: rise .6s .4s ease-out both;
    }
    .path .caret { display: inline-block; width: .5ch; height: 1em; vertical-align: -.15em; margin-left: 2px; background: var(--accent); animation: blink 1s steps(1) infinite; }

    @keyframes bob { 0%, 100% { transform: translateY(0) rotate(-2deg); } 50% { transform: translateY(-10px) rotate(2deg); } }
    @keyframes spin { to { transform: rotate(360deg); } }
    @keyframes drift { 0%, 100% { transform: translate(0, 0) rotate(-6deg); } 33% { transform: translate(4px, -6px) rotate(4deg); } 66% { transform: translate(-5px, 3px) rotate(-2deg); } }
    @keyframes blink { 50% { opacity: 0; } }
</style>
@endpush

@section('content')
    <span class="eyebrow"><span class="pulse"></span>Error 404</span>

    <div class="scene" id="scene" aria-hidden="true">
        <span class="digit">4</span>
        <div class="orbit">
            <div class="track"></div>
            <div class="ring"></div>
            <div class="sat"></div>
            <div class="sat slow"></div>
            <div class="core">
                <img class="on-light" src="/brand/ghelys-mark.svg" alt="">
                <img class="on-dark" src="/brand/ghelys-mark-on-dark.svg" alt="">
            </div>
        </div>
        <span class="digit r">4</span>
    </div>

    <h1>This page drifted out of orbit</h1>
    <p class="lead">The link may be broken, or the page may have moved. Let's get you back on course.</p>

    <code class="path">/{{ ltrim(\Illuminate\Support\Str::limit(request()->path(), 60), '/') }}<span class="caret"></span></code>

    <div class="actions">
        <a href="/" class="btn primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
            Back to home
        </a>
        <button type="button" class="btn" onclick="history.length > 1 ? history.back() : (location.href = '/')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
            Go back
        </button>
    </div>
@endsection

@push('scripts')
<script>
    // Subtle pointer parallax on the 404 scene.
    (function () {
        var scene = document.getElementById('scene');
        if (!scene || matchMedia('(prefers-reduced-motion: reduce)').matches || !matchMedia('(pointer: fine)').matches) return;
        scene.style.transition = 'transform .3s ease-out';
        addEventListener('pointermove', function (e) {
            var x = (e.clientX / innerWidth - .5) * 14, y = (e.clientY / innerHeight - .5) * 14;
            scene.style.transform = 'translate(' + x + 'px,' + y + 'px)';
        });
    })();
</script>
@endpush
