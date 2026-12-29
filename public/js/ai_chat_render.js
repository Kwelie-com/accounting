(function () {
    'use strict';
    if (window.AiChatRender) return;

    var PURIFY_CFG = {
        FORBID_TAGS: ['style', 'iframe', 'form', 'script', 'object', 'embed', 'link', 'meta'],
        FORBID_ATTR: ['style', 'onerror', 'onload', 'onclick', 'onmouseover', 'onmouseout', 'onfocus', 'onblur', 'onchange'],
        ALLOWED_URI_REGEXP: /^(?:(?:https?|mailto):|#|\/|[A-Za-z0-9_.\/?=&%~-]+$)/i
    };

    function renderMarkdown(md) {
        if (typeof marked === 'undefined' || typeof DOMPurify === 'undefined') return '';
        var raw = md == null ? '' : String(md);
        if (raw === '') return '';
        try {
            var html = DOMPurify.sanitize(marked.parse(raw), PURIFY_CFG);
            var tmp = document.createElement('div');
            tmp.innerHTML = html;
            var anchors = tmp.querySelectorAll('a');
            for (var i = 0; i < anchors.length; i++) {
                var a = anchors[i];
                var href = a.getAttribute('href') || '';
                if (/^(?:https?:|mailto:|\/\/)/i.test(href)) {
                    a.setAttribute('target', '_blank');
                    a.setAttribute('rel', 'noopener noreferrer');
                }
            }
            return tmp.innerHTML;
        }
        catch (e) { return ''; }
    }

    function fillMarkdown(container, md) {
        if (!container) return;
        var html = renderMarkdown(md);
        if (html !== '') container.innerHTML = html;
        else container.textContent = md == null ? '' : String(md);
    }

    function el(tag, cls, txt) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (txt != null) e.textContent = txt;
        return e;
    }

    function buildReasoning(text) {
        var det = el('details', 'aichat-reasoning');
        det.appendChild(el('summary', null, 'Reasoning'));
        var body = el('div', 'aichat-reasoning-body');
        body.textContent = text == null ? '' : String(text);
        det.appendChild(body);
        det.open = false;
        return det;
    }

    function buildToolCard(name, summary, ok, preview) {
        var card = el('div', 'aichat-msg aichat-tool aichat-tool-step' + (ok ? '' : ' aichat-tool-fail'));
        card.appendChild(el('em', null, 'tool ' + (name || '') + ':'));
        card.appendChild(document.createTextNode(' '));
        card.appendChild(el('code', null, summary == null ? '' : String(summary)));
        if (preview != null && String(preview) !== '') {
            var body = el('div', 'aichat-md aichat-tool-preview');
            fillMarkdown(body, String(preview));
            card.appendChild(body);
        }
        return card;
    }

    function toolSummary(name, content) {
        var n = name == null ? '' : String(name);
        var c = content == null ? '' : String(content);
        try {
            var o = JSON.parse(c);
            if (o && o.ok) {
                var r = o.result;
                if (Array.isArray(r)) return n + ' ok (' + r.length + ' rows)';
                if (r && typeof r === 'object') return n + ' ok (' + Object.keys(r).length + ' rows)';
                return n + ' ok';
            }
            if (o) return n + ' failed: ' + (o.message == null ? 'failed' : String(o.message));
        } catch (e) { }
        return c.length > 240 ? (c.slice(0, 237) + '...') : c;
    }

    function buildToolCardFromContent(name, content) {
        var ok = true, preview = null, c = content == null ? '' : String(content);
        try { var o = JSON.parse(c); if (o) { ok = !!o.ok; preview = o.preview || null; } } catch (e) { ok = true; }
        return buildToolCard(name, toolSummary(name, content), ok, preview);
    }

    function buildPdfIcon() {
        var s = document.createElement('span');
        s.className = 'aichat-file-icon-wrap';
        s.innerHTML = '<svg class="aichat-fic-pdf-svg" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true" focusable="false">'
            + '<path d="M14 14V4.5L9.5 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2M9.5 3A1.5 1.5 0 0 0 11 4.5h2V14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1h5.5z"/>'
            + '<path d="M4.603 14.087a.8.8 0 0 1-.438-.42c-.195-.388-.13-.776.08-1.102.198-.307.526-.568.897-.787a7.7 7.7 0 0 1 1.482-.645 20 20 0 0 0 1.062-2.227 7.3 7.3 0 0 1-.43-1.295c-.086-.4-.119-.796-.046-1.136.075-.354.274-.672.65-.823.192-.077.4-.12.602-.077a.7.7 0 0 1 .477.365c.088.164.12.356.127.538.007.188-.012.396-.047.614-.084.51-.27 1.134-.52 1.794a11 11 0 0 0 .98 1.686 5.8 5.8 0 0 1 1.334.05c.364.066.734.195.96.465.12.144.193.32.2.518.007.192-.047.382-.138.563a1.04 1.04 0 0 1-.354.416.86.86 0 0 1-.51.138c-.331-.014-.654-.196-.933-.417a5.7 5.7 0 0 1-.911-.95 11.7 11.7 0 0 0-1.997.406 11.3 11.3 0 0 1-1.02 1.51c-.292.35-.609.656-.927.787a.8.8 0 0 1-.58.029m1.379-1.901q-.25.115-.459.238c-.328.194-.541.383-.647.547-.094.145-.096.25-.04.361q.016.032.026.044l.035-.012c.137-.056.355-.235.635-.572a8 8 0 0 0 .45-.606m1.64-1.33a13 13 0 0 1 1.01-.193 12 12 0 0 1-.51-.858 21 21 0 0 1-.5 1.05zm2.446.45q.226.245.435.41c.24.19.407.253.498.256a.1.1 0 0 0 .07-.015.3.3 0 0 0 .094-.125.44.44 0 0 0 .059-.2.1.1 0 0 0-.026-.063c-.052-.062-.2-.152-.518-.209a4 4 0 0 0-.612-.053zM8.078 7.8a7 7 0 0 0 .2-.828q.046-.282.038-.465a.6.6 0 0 0-.032-.198.5.5 0 0 0-.145.04c-.087.035-.158.106-.196.283-.04.192-.03.469.046.822q.036.167.09.346z"/>'
            + '</svg>';
        return s;
    }

    function buildFileIcon(name) {
        var n = String(name == null ? '' : name);
        var i = n.lastIndexOf('.');
        var ext = (i >= 0 && i < n.length - 1) ? n.slice(i + 1).toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 5) : '';
        if (ext === 'pdf') return buildPdfIcon();
        var label = ext !== '' ? ext.toUpperCase() : 'FILE';
        var cls = 'aichat-fic-other';
        if (ext === 'csv' || ext === 'tsv') cls = 'aichat-fic-csv';
        else if (ext === 'json') cls = 'aichat-fic-json';
        else if (ext === 'xml') cls = 'aichat-fic-xml';
        else if (ext === 'txt' || ext === 'md' || ext === 'log') cls = 'aichat-fic-txt';
        var s = document.createElement('span');
        s.className = 'aichat-file-icon ' + cls;
        s.textContent = label;
        return s;
    }

    function buildConfirmCard(actionName, summary, pendingId) {
        var card = el('div', 'aichat-msg aichat-confirm');
        card.setAttribute('data-pending-id', String(pendingId == null ? '' : pendingId));
        card.appendChild(el('div', 'aichat-confirm-head', 'Confirm action: ' + (actionName || '')));
        card.appendChild(el('div', 'aichat-confirm-body', summary == null ? 'Confirmation required.' : String(summary)));
        var btns = el('div', 'aichat-confirm-btns');
        var ok = el('button', 'aichat-confirm-ok', 'Confirm'); ok.type = 'button'; ok.setAttribute('data-intent', 'confirm');
        var no = el('button', 'aichat-confirm-no', 'Cancel'); no.type = 'button'; no.setAttribute('data-intent', 'cancel');
        btns.appendChild(ok); btns.appendChild(no);
        card.appendChild(btns);
        return card;
    }

    function wireConfirmCard(card, endpoint, csrfToken, onResult, onStart) {
        if (!card) return;
        var pendingId = card.getAttribute('data-pending-id');
        function fire(intent, btn) {
            var all = card.querySelectorAll('button');
            all.forEach(function (b) { b.disabled = true; });
            if (btn) btn.textContent = intent === 'confirm' ? 'Posting…' : 'Cancelling…';
            if (typeof onStart === 'function') { try { onStart(intent); } catch (e) { } }
            var fd = new FormData();
            fd.append('pending_id', pendingId);
            fd.append('intent', intent);
            fd.append('csrf_token', csrfToken || '');
            fetch(endpoint, {
                method: 'POST', body: fd,
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrfToken || '' }
            }).then(function (r) {
                return r.json().catch(function () { return { ok: false, text: 'Bad response from server.' }; });
            }).then(function (resp) {
                try { onResult(resp || { ok: false, text: 'No response.' }, card); } catch (e) { }
            }).catch(function () {
                try { onResult({ ok: false, text: 'Network error — please retry.' }, card); } catch (e) {}
                all.forEach(function (b) { b.disabled = false; });
                if (btn) btn.textContent = intent === 'confirm' ? 'Confirm' : 'Cancel';
            });
        }
        card.querySelectorAll('button').forEach(function (b) {
            b.addEventListener('click', function () { fire(b.getAttribute('data-intent'), b); });
        });
    }

    function resultBubble(text, lastMessageId) {
        var msg = el('div', 'aichat-msg aichat-assistant');
        if (lastMessageId) msg.setAttribute('data-id', String(lastMessageId));
        var md = el('div', 'aichat-md');
        fillMarkdown(md, text == null ? '' : String(text));
        msg.appendChild(md);
        return msg;
    }

    function parseSseStream(response, onEvent) {
        return new Promise(function (resolve, reject) {
            if (!response.body || typeof response.body.getReader !== 'function') {
                reject(new Error('no-stream'));
                return;
            }
            var reader = response.body.getReader();
            var decoder = new TextDecoder('utf-8');
            var buffer = '';

            function handleFrame(frame) {
                var event = 'message', dataLines = [];
                frame.split('\n').forEach(function (line) {
                    if (line.indexOf('event:') === 0) event = line.slice(6).trim();
                    else if (line.indexOf('data:') === 0) dataLines.push(line.slice(5).replace(/^ /, ''));
                });
                if (!dataLines.length) return;
                var dataStr = dataLines.join('\n');
                var data = null;
                try { data = JSON.parse(dataStr); }
                catch (e) { data = { raw: dataStr }; }
                try { onEvent(event, data); }
                catch (e) { }
            }

            function pump() {
                reader.read().then(function (r) {
                    if (r.done) {
                        if (buffer.trim() !== '') handleFrame(buffer);
                        buffer = '';
                        reader.cancel().catch(function () {});
                        resolve();
                        return;
                    }
                    buffer += decoder.decode(r.value, { stream: true });
                    var idx;
                    while ((idx = buffer.indexOf('\n\n')) !== -1) {
                        handleFrame(buffer.slice(0, idx));
                        buffer = buffer.slice(idx + 2);
                    }
                    pump();
                }).catch(function (e) { reject(e); });
            }
            pump();
        });
    }

    window.AiChatRender = {
        renderMarkdown: renderMarkdown,
        fillMarkdown: fillMarkdown,
        buildReasoning: buildReasoning,
        buildToolCard: buildToolCard,
        toolSummary: toolSummary,
        buildToolCardFromContent: buildToolCardFromContent,
        buildFileIcon: buildFileIcon,
        buildConfirmCard: buildConfirmCard,
        wireConfirmCard: wireConfirmCard,
        resultBubble: resultBubble,
        parseSseStream: parseSseStream
    };
})();

(function () {
    'use strict';
    if (typeof document === 'undefined' || typeof document.getElementById !== 'function') return;
    if (document.getElementById('aichat-image-modal')) return;

    function fullUrlFromThumb(src) {
        if (!src) return src;
        if (src.indexOf('blob:') === 0) return src;
        try {
            var u = new URL(src, window.location.href);
            u.searchParams.delete('thumb');
            return u.href;
        } catch (e) {
            return String(src).replace(/[?&]thumb=1\b/gi, '').replace(/[?&]$/, '').replace(/&&/g, '&');
        }
    }

    function buildModal() {
        var tmp = document.createElement('div');
        tmp.innerHTML =
            '<div id="aichat-image-modal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5);'
          + ' z-index:2147483647; align-items:center; justify-content:center;">'
          +   '<div id="aichat-image-modal-card" style="background:var(--color-surface,#fff);'
          +   ' border:1px solid var(--color-border,#ccc); border-radius:8px; max-width:92vw; max-height:92vh;'
          +   ' display:flex; flex-direction:column; box-shadow:0 8px 32px rgba(0,0,0,0.3);">'
          +     '<div style="display:flex; align-items:center; justify-content:space-between; gap:12px;'
          +     ' padding:8px 12px; border-bottom:1px solid var(--color-border,#ccc);">'
          +       '<span id="aichat-image-modal-title" style="font-weight:600; color:var(--color-text,#111);'
          +       ' overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"></span>'
          +       '<button id="aichat-image-modal-close" type="button" class="button"'
          +       ' style="flex:0 0 auto; cursor:pointer;">&#10005;</button>'
          +     '</div>'
          +     '<div style="padding:12px; overflow:auto;">'
          +       '<img id="aichat-image-modal-main" alt=""'
          +       ' style="max-width:88vw; max-height:78vh; object-fit:contain; display:block;">'
          +     '</div>'
          +   '</div>'
          + '</div>';
        var modal = tmp.firstElementChild;
        document.body.appendChild(modal);
        return modal;
    }

    var modal, mainImg, titleEl;

    function closeModal() { if (modal) modal.style.display = 'none'; }
    function showImage(url, label) {
        if (!modal) return;
        mainImg.src = url;
        titleEl.textContent = label || '';
        modal.style.display = 'flex';
    }

    function init() {
        if (document.getElementById('aichat-image-modal')) return;
        if (!document.body) return;
        modal = buildModal();
        mainImg = document.getElementById('aichat-image-modal-main');
        titleEl = document.getElementById('aichat-image-modal-title');
        var closeBtn = document.getElementById('aichat-image-modal-close');

        closeBtn.addEventListener('click', function (e) { e.stopPropagation(); closeModal(); });
        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.style.display !== 'none') closeModal();
        });

        document.addEventListener('click', function (e) {
            var t = e.target;
            if (!t || t.tagName !== 'IMG' || !t.closest || !t.closest('.aichat-images')) return;
            e.preventDefault();
            showImage(fullUrlFromThumb(t.src), t.title || t.alt || 'Attached image');
        });
    }

    if (typeof document.addEventListener !== 'function' || typeof document.readyState === 'undefined') return;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

(function () {
    'use strict';
    if (typeof document === 'undefined' || typeof document.getElementById !== 'function') return;
    if (document.getElementById('aichat-file-modal')) return;

    function buildModal() {
        var overlay = document.createElement('div');
        overlay.id = 'aichat-file-modal';
        overlay.style.cssText = 'display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:2147483647; align-items:center; justify-content:center;';
        var card = document.createElement('div');
        card.id = 'aichat-file-modal-card';
        card.style.cssText = 'background:var(--color-surface,#fff); border:1px solid var(--color-border,#ccc); border-radius:8px; max-width:92vw; max-height:92vh; display:flex; flex-direction:column; box-shadow:0 8px 32px rgba(0,0,0,0.3);';
        var head = document.createElement('div');
        head.style.cssText = 'display:flex; align-items:center; justify-content:space-between; gap:12px; padding:8px 12px; border-bottom:1px solid var(--color-border,#ccc);';
        var title = document.createElement('span');
        title.id = 'aichat-file-modal-title';
        title.style.cssText = 'font-weight:600; color:var(--color-text,#111); overflow:hidden; text-overflow:ellipsis; white-space:nowrap;';
        var closeBtn = document.createElement('button');
        closeBtn.id = 'aichat-file-modal-close';
        closeBtn.type = 'button';
        closeBtn.className = 'button';
        closeBtn.style.cssText = 'flex:0 0 auto; cursor:pointer;';
        closeBtn.innerHTML = '&#10005;';
        head.appendChild(title); head.appendChild(closeBtn);
        var body = document.createElement('div');
        body.style.cssText = 'padding:12px; overflow:auto; flex:1; min-height:0;';
        var frame = document.createElement('iframe');
        frame.id = 'aichat-file-modal-frame';
        frame.style.cssText = 'width:88vw; height:78vh; border:none; display:block; background:var(--color-bg,#f5f5f5);';
        frame.setAttribute('title', 'Document preview');
        body.appendChild(frame);
        card.appendChild(head); card.appendChild(body);
        overlay.appendChild(card);
        document.body.appendChild(overlay);
        return overlay;
    }

    var modal, frame, titleEl;

    function closeModal() {
        if (!modal) return;
        modal.style.display = 'none';
        if (frame) frame.src = 'about:blank';
    }
    function showFile(url, label) {
        if (!modal || !url) return;
        frame.src = url;
        titleEl.textContent = label || 'Document';
        modal.style.display = 'flex';
    }

    function init() {
        if (document.getElementById('aichat-file-modal')) return;
        if (!document.body) return;
        modal = buildModal();
        frame = document.getElementById('aichat-file-modal-frame');
        titleEl = document.getElementById('aichat-file-modal-title');
        var closeBtn = document.getElementById('aichat-file-modal-close');
        closeBtn.addEventListener('click', function (e) { e.stopPropagation(); closeModal(); });
        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.style.display !== 'none') closeModal();
        });

        document.addEventListener('click', function (e) {
            var t = e.target;
            if (!t || !t.closest) return;
            var chip = t.closest('.aichat-file-chip');
            if (!chip) return;
            var name = chip.getAttribute('title') || '';
            if (!/\.pdf$/i.test(name)) return;
            var href = chip.getAttribute('href');
            if (!href) return;
            e.preventDefault();
            showFile(href, name);
        });
    }

    if (typeof document.addEventListener !== 'function' || typeof document.readyState === 'undefined') return;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();