(function () {
    var base = @json($base);
    var script = document.currentScript;
    var key = script && script.getAttribute('data-key');
    if (!key || !/^emb_[A-Za-z0-9]+$/.test(key) || document.getElementById('ghelys-agent-bubble')) return;

    var open = false;
    var frame = document.createElement('iframe');
    frame.src = base + '/embed/' + key;
    frame.title = 'Assistant';
    frame.setAttribute('allow', 'clipboard-write');
    frame.style.cssText = 'position:fixed;z-index:2147483646;border:0;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.25);background:#fff;display:none;' +
        'right:16px;bottom:84px;width:min(380px,calc(100vw - 32px));height:min(600px,calc(100vh - 110px));';

    var button = document.createElement('button');
    button.id = 'ghelys-agent-bubble';
    button.type = 'button';
    button.setAttribute('aria-label', 'Open assistant');
    button.style.cssText = 'position:fixed;z-index:2147483647;right:16px;bottom:16px;width:56px;height:56px;border-radius:50%;border:0;cursor:pointer;' +
        'background:#0b2447;color:#fff;box-shadow:0 6px 20px rgba(0,0,0,.3);display:flex;align-items:center;justify-content:center;';
    button.innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
    button.addEventListener('click', function () {
        open = !open;
        frame.style.display = open ? 'block' : 'none';
        button.setAttribute('aria-label', open ? 'Close assistant' : 'Open assistant');
    });

    document.body.appendChild(frame);
    document.body.appendChild(button);
})();
