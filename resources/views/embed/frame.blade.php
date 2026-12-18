<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $embed->title }}</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111827;background:#fff;height:100vh;display:flex;flex-direction:column}
        header{padding:12px 14px;border-bottom:1px solid #e5e7eb;font-weight:600}
        header small{display:block;font-weight:400;color:#6b7280;font-size:11px}
        #log{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px}
        .me,.bot{max-width:85%;padding:8px 11px;border-radius:14px;white-space:pre-wrap;word-wrap:break-word}
        .me{align-self:flex-end;background:#111827;color:#fff;border-top-right-radius:4px}
        .bot{align-self:flex-start;background:#f3f4f6;border-top-left-radius:4px}
        .note{font-size:12px;color:#6b7280;padding-left:4px}
        .err{font-size:12px;color:#b91c1c}
        .ask{border:1px solid #f59e0b;background:#fffbeb;border-radius:12px;padding:10px;font-size:13px}
        .ask dl{margin:6px 0;display:grid;gap:4px}
        .ask dt{font-size:11px;color:#6b7280}
        .ask dd{margin:0;white-space:pre-wrap;word-wrap:break-word}
        .row{display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap}
        button{font:inherit;border-radius:8px;border:1px solid #d1d5db;background:#fff;padding:6px 12px;cursor:pointer}
        button.primary{background:#111827;color:#fff;border-color:#111827}
        button:disabled{opacity:.5;cursor:default}
        .chips{display:flex;flex-wrap:wrap;gap:6px}
        .chips button{font-size:12px;border-radius:999px}
        form{display:flex;gap:6px;padding:10px;border-top:1px solid #e5e7eb}
        textarea{flex:1;font:inherit;resize:none;border:1px solid #d1d5db;border-radius:10px;padding:8px 10px;min-height:40px;max-height:120px}
        footer{font-size:10px;color:#9ca3af;text-align:center;padding:0 0 6px}
    </style>
</head>
<body>
<header>{{ $embed->title }}<small>AI assistant. It may make mistakes.</small></header>
<div id="log" aria-live="polite"></div>
<form id="f">
    <textarea id="q" rows="1" maxlength="4000" placeholder="Ask a question…" aria-label="Message"></textarea>
    <button class="primary" id="send" type="submit">Send</button>
</form>
<footer>{{ config('agent.name') }}</footer>
<script>
(function () {
    var api = @json($base . '/api/embed/' . $embed->public_key);
    var tasks = @json(array_values($embed->tasks ?? []));
    var log = document.getElementById('log'), form = document.getElementById('f'), q = document.getElementById('q'), send = document.getElementById('send');
    var run = null, busy = false;

    // Anonymous visitor token, only for this tab
    var visitor;
    try { visitor = sessionStorage.getItem('agent_visitor'); } catch (e) {}
    if (!visitor || !/^[A-Za-z0-9]{32}$/.test(visitor)) {
        var a = new Uint8Array(24), c = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        crypto.getRandomValues(a);
        visitor = '';
        for (var i = 0; i < 32; i++) visitor += c[a[i % 24] % 62];
        try { sessionStorage.setItem('agent_visitor', visitor); } catch (e) {}
    }

    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }

    function post(path, data) {
        return fetch(api + path, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Agent-Visitor': visitor},
            body: JSON.stringify(data || {})
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (b) {
                if (!r.ok) throw new Error(b.message || 'Something went wrong.');
                return b.run;
            });
        });
    }

    function render() {
        log.textContent = '';
        if (!run) {
            log.appendChild(el('div', 'bot', 'Hi! How can I help?'));
            if (tasks.length) {
                var chips = el('div', 'chips');
                tasks.forEach(function (t) { var b = el('button', null, t); b.type = 'button'; b.onclick = function () { ask(t); }; chips.appendChild(b); });
                log.appendChild(chips);
            }
            return;
        }
        run.steps.forEach(function (s) {
            if (s.kind === 'user') log.appendChild(el('div', 'me', s.input && s.input.text));
            else if (s.kind === 'text') log.appendChild(el('div', 'bot', s.output));
            else if (s.kind === 'error') log.appendChild(el('div', 'err', s.output));
        });
        run.pending.forEach(function (p) {
            var box = el('div', 'ask');
            box.appendChild(el('strong', null, p.label));
            box.appendChild(el('div', 'note', 'Please check before this happens.'));
            var dl = el('dl');
            Object.keys(p.input || {}).forEach(function (k) {
                var v = p.input[k];
                dl.appendChild(el('dt', null, k));
                dl.appendChild(el('dd', null, typeof v === 'string' ? v : JSON.stringify(v)));
            });
            box.appendChild(dl);
            var row = el('div', 'row');
            var skip = el('button', null, 'Skip'), ok = el('button', 'primary', 'Approve');
            skip.type = ok.type = 'button';
            skip.onclick = function () { decide(p.id, 'skip'); };
            ok.onclick = function () { decide(p.id, 'approve'); };
            row.appendChild(skip); row.appendChild(ok); box.appendChild(row);
            log.appendChild(box);
        });
        if (run.status === 'running') log.appendChild(el('div', 'note', 'Thinking…'));
        if (run.status === 'failed') log.appendChild(el('div', 'err', run.error || 'Something went wrong.'));
        log.scrollTop = log.scrollHeight;
    }

    function setBusy(b) { busy = b; send.disabled = b || (run && (run.status === 'running' || run.status === 'waiting')); }

    function loop() {
        if (!run || run.status !== 'running') { setBusy(false); return; }
        post('/runs/' + run.id + '/advance').then(function (r) { run = r; render(); loop(); }).catch(fail);
    }

    function fail(e) { setBusy(false); log.appendChild(el('div', 'err', e.message)); log.scrollTop = log.scrollHeight; }

    function ask(text) {
        if (busy || !text.trim()) return;
        setBusy(true);
        q.value = '';
        var p = run && (run.status === 'done' || run.status === 'stopped')
            ? post('/runs/' + run.id + '/reply', {text: text})
            : post('/runs', {prompt: text});
        p.then(function (r) { run = r; render(); loop(); }).catch(fail);
    }

    function decide(id, action) {
        setBusy(true);
        post('/runs/' + run.id + '/decide', {tool_use_id: id, action: action}).then(function (r) { run = r; render(); loop(); }).catch(fail);
    }

    form.addEventListener('submit', function (e) { e.preventDefault(); ask(q.value); });
    q.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(q.value); } });
    render();
})();
</script>
</body>
</html>
