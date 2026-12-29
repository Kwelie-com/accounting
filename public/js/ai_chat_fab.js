(function () {
    'use strict';
    if (window.__aichatDisableFab) return;
    if (window.__aichatFabLoaded) return;
    window.__aichatFabLoaded = true;

    var ENDPOINT = 'ai_chat.php';
    var SS_OPEN = 'aichat_open', SS_CONV = 'aichat_active_conv', SS_LAST = 'aichat_last_seen_msg_id', SS_COLLAPSED = 'aichat_collapsed';
    var DASHBOARD_ACTIONS = ['add_dashboard_widget', 'resize_dashboard_widget', 'move_dashboard_widget', 'remove_dashboard_widget', 'reset_dashboard_layout'];
    var ACCOUNT_ACTIONS = ['create_account', 'edit_account', 'delete_account'];
    var JOURNAL_TXN_ACTIONS = ['create_journal', 'edit_journal_entry', 'delete_journal_entry', 'create_transaction', 'delete_transaction'];
    var THEME_ACTIONS = ['create_theme', 'update_theme', 'set_theme'];

    var LAYOUT_PATCH_ACTIONS = ['create_blank_layout', 'move_layout_element', 'resize_layout_element', 'set_layout_element_property', 'add_layout_element', 'delete_layout_element', 'copy_layout_elements'];

    var dnteLayoutChannel = (function () {
        var ch = null;
        return function () {
            if (ch !== null) return ch;
            try { ch = (typeof BroadcastChannel !== 'undefined') ? new BroadcastChannel('dnte-layout-patch') : false; }
            catch (e) { ch = false; }
            return ch;
        };
    })();

    function csrf() { return window.CSRF_TOKEN || ''; }
    function ss(k, v) {
        try {
            if (v === undefined) return sessionStorage.getItem(k);
            if (v === null) sessionStorage.removeItem(k);
            else sessionStorage.setItem(k, v);
        } catch (e) { }
    }
    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }
    function trunc(s, n) { s = String(s == null ? '' : s); return s.length > n ? s.slice(0, n) + '…' : s; }

    function draftKey(conv) { return 'aichat_draft_' + (conv || '0'); }
    function lsGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function lsSet(k, v) { try { if (v === '' || v == null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) {} }
    function saveDraft() {
        var inp = document.getElementById('aichat-input');
        if (!inp) return;
        lsSet(draftKey(ss(SS_CONV) || '0'), inp.value);
    }
    function restoreDraft() {
        var inp = document.getElementById('aichat-input');
        if (!inp) return;
        inp.value = lsGet(draftKey(ss(SS_CONV) || '0')) || '';
    }
    function clearDraft() { lsSet(draftKey(ss(SS_CONV) || '0'), ''); }

    function populateConvPicker() {
        var sel = document.getElementById('aichat-conv-picker');
        if (!sel) return Promise.resolve();
        return fetch(ENDPOINT + '?ajax=list_conversations', { headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var convs = (data && data.conversations) ? data.conversations : [];
                var current = ss(SS_CONV);
                if (current) {
                    var found = convs.some(function (c) { return String(c.id) === String(current); });
                    if (!found) convs.unshift({ id: current, title: '#' + current });
                }
                sel.innerHTML = '';
                var newOpt = document.createElement('option');
                newOpt.value = '0'; newOpt.textContent = '— New —';
                sel.appendChild(newOpt);
                convs.forEach(function (c) {
                    var o = document.createElement('option');
                    o.value = String(c.id);
                    o.textContent = trunc(c.title || ('#' + c.id), 28);
                    sel.appendChild(o);
                });
                sel.value = current ? String(current) : '0';
            }).catch(function () { });
    }

    function renameConversation() {
        var conv = ss(SS_CONV);
        if (!conv) return;
        var sel = document.getElementById('aichat-conv-picker');
        var current = '';
        if (sel) {
            for (var i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === String(conv)) { current = sel.options[i].textContent; break; }
            }
        }
        var name = window.prompt('Rename this conversation:', current);
        if (name === null) return;
        name = name.trim();
        if (name === '' || name === current) return;
        fetch(ENDPOINT + '?ajax=rename_conversation', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf() },
            body: 'conversation_id=' + encodeURIComponent(conv) + '&title=' + encodeURIComponent(name)
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ok && sel) {
                for (var i = 0; i < sel.options.length; i++) {
                    if (sel.options[i].value === String(conv)) { sel.options[i].textContent = trunc(name, 28); break; }
                }
            }
        }).catch(function () { });
    }

    var streaming = false;
    function setBusy(busy) {
        streaming = !!busy;
        window.AI_CHAT_STREAMING = streaming;
        if (!streaming) { removeNavGuardModal(); navGuardBypass = false; }
        var sendBtn = document.getElementById('aichat-send');
        if (sendBtn) { sendBtn.disabled = streaming; sendBtn.textContent = streaming ? 'Sending…' : 'Send'; }
        var attBtn = document.getElementById('aichat-attach');
        if (attBtn) attBtn.disabled = streaming;
    }

    var navGuardBypass = false;
    function showNavGuardModal(pendingUrl) {
        if (document.getElementById('aichat-navguard-modal')) return;
        var overlay = document.createElement('div');
        overlay.id = 'aichat-navguard-modal';
        overlay.className = 'aichat-navguard-overlay';
        overlay.innerHTML =
            '<div class="aichat-navguard-card">' +
            '  <div class="aichat-navguard-spinner"></div>' +
            '  <h3>AI chat is still working</h3>' +
            '  <p>Your message is being processed. You can wait for it to finish, or leave now — ' +
            '  the AI keeps working in the background and the reply will be here when you return.</p>' +
            '  <div class="aichat-navguard-actions">' +
            '    <button type="button" class="button aichat-navguard-wait">Wait</button>' +
            '    <button type="button" class="button button-orange aichat-navguard-leave">Leave anyway</button>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(overlay);
        overlay.querySelector('.aichat-navguard-wait').addEventListener('click', function () {
            overlay.remove();
        });
        var leaveBtn = overlay.querySelector('.aichat-navguard-leave');
        leaveBtn.addEventListener('click', function () {
            overlay.remove();
            if (pendingUrl) {
                navGuardBypass = true;
                window.location.href = pendingUrl;
            } else {
                navGuardBypass = true;
                setTimeout(function () { navGuardBypass = false; }, 5000);
            }
        });
    }
    function removeNavGuardModal() {
        var m = document.getElementById('aichat-navguard-modal');
        if (m) m.remove();
    }
    function installNavGuard() {
        document.addEventListener('click', function (e) {
            if (!window.AI_CHAT_STREAMING || navGuardBypass) return;
            var a = e.target.closest ? e.target.closest('a[href]') : null;
            if (a) {
                var href = a.getAttribute('href') || '';
                if (href === '#' || href.indexOf('javascript:') === 0 || a.target === '_blank') return;
                e.preventDefault();
                e.stopPropagation();
                showNavGuardModal(a.href);
                return;
            }
        }, true);
        document.addEventListener('submit', function (e) {
            if (!window.AI_CHAT_STREAMING || navGuardBypass) return;
            e.preventDefault();
            e.stopPropagation();
            showNavGuardModal(null);
        }, true);
        window.addEventListener('beforeunload', function (e) {
            if (!window.AI_CHAT_STREAMING || navGuardBypass) return;
            e.preventDefault();
            e.returnValue = '';
        });
    }

    var pendingFiles = [];
    function onFilesSelected() {
        var fi = document.getElementById('aichat-file-input');
        if (!fi || !fi.files) return;
        for (var i = 0; i < fi.files.length; i++) {
            var f = fi.files[i];
            var isImg = (f.type || '').indexOf('image/') === 0;
            pendingFiles.push({ file: f, url: isImg ? URL.createObjectURL(f) : '', name: f.name, type: f.type || '' });
        }
        fi.value = '';
        renderAttachRow();
    }
    function fileIcon(name) {
        if (window.AiChatRender && window.AiChatRender.buildFileIcon) return window.AiChatRender.buildFileIcon(name);
        var n = String(name == null ? '' : name);
        var i = n.lastIndexOf('.');
        var ext = (i >= 0 && i < n.length - 1) ? n.slice(i + 1).toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 5) : '';
        var s = document.createElement('span');
        s.className = 'aichat-file-icon aichat-fic-other';
        s.textContent = ext !== '' ? ext.toUpperCase() : 'FILE';
        return s;
    }
    function renderAttachRow() {
        var row = document.getElementById('aichat-attach-row');
        if (!row) return;
        row.innerHTML = '';
        pendingFiles.forEach(function (p, idx) {
            var chip = document.createElement('div');
            chip.className = 'aichat-attach-chip';
            if ((p.type || '').indexOf('image/') === 0) {
                var img = document.createElement('img');
                img.src = p.url; img.alt = p.name; img.title = p.name;
                chip.appendChild(img);
            } else {
                chip.appendChild(fileIcon(p.name));
                var nm = document.createElement('span');
                nm.className = 'aichat-file-name'; nm.textContent = p.name; nm.title = p.name;
                chip.appendChild(nm);
            }
            var x = document.createElement('button');
            x.type = 'button'; x.className = 'aichat-attach-x'; x.textContent = '×';
            x.setAttribute('aria-label', 'Remove ' + p.name);
            x.addEventListener('click', function () {
                if (p.url) { try { URL.revokeObjectURL(p.url); } catch (e) {} }
                pendingFiles.splice(idx, 1);
                renderAttachRow();
            });
            chip.appendChild(x);
            row.appendChild(chip);
        });
    }
    function clearAttachments() {
        pendingFiles.forEach(function (p) { if (p.url) { try { URL.revokeObjectURL(p.url); } catch (e) {} } });
        pendingFiles = [];
        renderAttachRow();
    }

    var fabBuilt = false, drawerBuilt = false;

    function buildFab() {
        if (fabBuilt || document.getElementById('aichat-fab')) return;
        var b = document.createElement('button');
        b.id = 'aichat-fab'; b.type = 'button'; b.title = 'AI Chat';
        b.setAttribute('aria-label', 'Open AI Chat');
        b.innerHTML = '<span class="aichat-fab-icon">AI</span>';
        b.addEventListener('click', toggle);
        document.body.appendChild(b);
        fabBuilt = true;
    }

    function buildDrawer() {
        if (drawerBuilt || document.getElementById('aichat-drawer')) return;
        var d = document.createElement('div');
        d.id = 'aichat-drawer'; d.className = 'aichat-drawer';
        d.innerHTML =
            '<div class="aichat-head">'
            + '<span class="aichat-title">AI Chat</span>'
            + '<button class="aichat-collapse" type="button" aria-label="Collapse chat" title="Collapse">-</button>'
            + '<a class="aichat-expand" id="aichat-expand" href="' + ENDPOINT + '" target="_blank" rel="noopener">expand ↗</a>'
            + '<button class="aichat-readonly" id="aichat-readonly" type="button" aria-label="Toggle read-only mode" title="Read-only: OFF — the AI can read and write. Click to switch to read-only.">Read-only</button>'
            + '<button class="aichat-compact" type="button" aria-label="Compact conversation" title="Compact now — summarize the earlier messages to free up context (uses a little AI credit)">Compact</button>'
            + '<button class="aichat-clear" type="button" aria-label="Clear chat" title="Clear chat">Clear</button>'
            + '<button class="aichat-close" type="button" aria-label="Close">&times;</button>'
            + '</div>'
            + '<div class="aichat-conv-row">'
            + '<select class="aichat-conv-picker" id="aichat-conv-picker" title="Switch conversation" aria-label="Switch conversation"></select>'
            + '<button class="aichat-conv-rename" id="aichat-conv-rename" type="button" title="Rename this conversation" aria-label="Rename conversation">&#9998;</button>'
            + '</div>'
            + '<div class="aichat-body" id="aichat-body"></div>'
            + '<span class="aichat-token-usage" id="aichat-token-usage" hidden title="Left: estimated tokens in this conversation over the model&rsquo;s context window (rough, ~3 chars/token — UI only). Right: your AI credit used as a percentage of your plan&rsquo;s Rands quota (the same total shown in your client area)."></span>'
            + '<div class="aichat-foot">'
            + '<div class="aichat-attach-row" id="aichat-attach-row"></div>'
            + '<div class="aichat-compose-row">'
            + '<textarea id="aichat-input" rows="2" placeholder="Ask about your books… (Enter to send, Shift+Enter for newline)"></textarea>'
            + (window.AI_CHAT_ATTACHMENTS_ENABLED === true
                ? '<div class="aichat-send-stack"><button id="aichat-send" type="button">Send</button><button id="aichat-attach" type="button" class="aichat-attach-btn" title="Attach file(s) to your message" aria-label="Attach file">&#128206;</button></div>'
                : '<button id="aichat-send" type="button">Send</button>')
            + '</div>'
            + (window.AI_CHAT_ATTACHMENTS_ENABLED === true ? '<input type="file" id="aichat-file-input" accept="image/*,.pdf,.txt,.md,.csv,.tsv,.json,.xml,.log" multiple style="display:none">' : '')
            + '</div>';
        document.body.appendChild(d);
        drawerBuilt = true;
        d.querySelector('.aichat-close').addEventListener('click', close);
        d.querySelector('.aichat-clear').addEventListener('click', clearChat);
        d.querySelector('.aichat-compact').addEventListener('click', compactChat);
        d.querySelector('.aichat-readonly').addEventListener('click', toggleReadonly);
        d.querySelector('.aichat-collapse').addEventListener('click', toggleCollapsed);
        d.querySelector('#aichat-send').addEventListener('click', send);
        var attBtnEl = d.querySelector('#aichat-attach');
        if (attBtnEl) attBtnEl.addEventListener('click', function () { var fi = document.getElementById('aichat-file-input'); if (fi) fi.click(); });
        var attFileEl = d.querySelector('#aichat-file-input');
        if (attFileEl) attFileEl.addEventListener('change', onFilesSelected);
        d.querySelector('#aichat-conv-picker').addEventListener('change', function () {
            var v = this.value;
            if (!v || v === '0') { ss(SS_CONV, null); ss(SS_LAST, null); }
            else { ss(SS_CONV, v); ss(SS_LAST, null); }
            setExpandHref();
            resync(false);
            restoreDraft();
        });
        d.querySelector('#aichat-conv-rename').addEventListener('click', renameConversation);
        var chatBody = d.querySelector('#aichat-body');
        var chatScrollSaving = false;
        chatBody.addEventListener('scroll', function () {
            if (chatScrollSaving) return;
            chatScrollSaving = true;
            requestAnimationFrame(function () {
                chatScrollSaving = false;
                var conv = ss(SS_CONV) || '0';
                try { sessionStorage.setItem('aichat_scroll_' + conv, String(chatBody.scrollTop)); } catch (e) { }
            });
        }, { passive: true });
        setReadonlyState(window.AI_CHAT_READONLY === true);
        setToolsHidden(window.AI_CHAT_TOOL_STEPS_ENABLED !== true);
        var inp = d.querySelector('#aichat-input');
        inp.addEventListener('input', saveDraft);
        inp.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (!streaming) send(); }
        });
    }

    function setExpandHref() {
        var a = document.getElementById('aichat-expand');
        if (!a) return;
        var conv = ss(SS_CONV);
        a.href = ENDPOINT + (conv ? ('?conv=' + encodeURIComponent(conv)) : '');
    }

    function open() {
        buildDrawer();
        var d = document.getElementById('aichat-drawer');
        d.classList.add('open');
        var f = document.getElementById('aichat-fab');
        if (f) f.classList.add('hidden');
        ss(SS_OPEN, '1');
        setExpandHref();
        var hadConv = !!ss(SS_CONV);
        populateConvPicker().then(function () {
            if (!hadConv) {
                var sel = document.getElementById('aichat-conv-picker');
                if (sel && sel.options.length > 1) {
                    ss(SS_CONV, sel.options[1].value);
                    ss(SS_LAST, null);
                    sel.value = sel.options[1].value;
                    setExpandHref();
                }
            }
            resync(true);
        });
        restoreDraft();
        applyVv();
    }
    function close() {
        stopCatchup();
        var d = document.getElementById('aichat-drawer');
        if (d) { d.classList.remove('open'); d.style.height = ''; d.style.top = ''; d.style.bottom = ''; }
        var f = document.getElementById('aichat-fab');
        if (f) f.classList.remove('hidden');
        ss(SS_OPEN, null);
    }
    function toggle() {
        var d = document.getElementById('aichat-drawer');
        if (d && d.classList.contains('open')) close(); else open();
    }

    function applyVv() {
        var d = document.getElementById('aichat-drawer');
        if (!d || !d.classList.contains('open')) return;
        if (d.classList.contains('collapsed')) { d.style.height = ''; d.style.top = ''; d.style.bottom = ''; return; }
        var vv = window.visualViewport;
        if (!vv) return;
        if (!window.matchMedia('(max-width: 768px)').matches) {
            d.style.height = ''; d.style.top = ''; d.style.bottom = '';
            return;
        }
        var kbUp = (window.innerHeight - vv.height - vv.offsetTop) > 10;
        if (kbUp) {
            d.style.height = vv.height + 'px';
            d.style.top = vv.offsetTop + 'px';
            d.style.bottom = 'auto';
        } else {
            d.style.height = ''; d.style.top = ''; d.style.bottom = '';
        }
    }

    function clearChat() {
        var conv = ss(SS_CONV);
        if (conv && !window.confirm('Clear this conversation? It will be removed from your chat list.')) return;
        hideThinking();
        var reset = function () { ss(SS_CONV, null); ss(SS_LAST, null); setExpandHref(); populateConvPicker(); renderWelcome(); restoreDraft(); };
        if (!conv) { reset(); return; }
        fetch(ENDPOINT + '?ajax=clear', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf() },
            body: 'conversation_id=' + encodeURIComponent(conv)
        }).then(reset).catch(reset);
    }

    function compactChat() {
        var conv = ss(SS_CONV);
        if (!conv) { window.alert('Start a conversation first — there\'s nothing to compact yet.'); return; }
        if (!window.confirm('Compact this conversation now?\n\nThis summarizes the earlier messages to free up context. It uses a little AI credit (billed like a normal message).')) return;
        var body = document.getElementById('aichat-body');
        showCompactionNote(body, 'start');
        fetch(ENDPOINT + '?ajax=compact', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf() },
            body: 'conversation_id=' + encodeURIComponent(conv)
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ok && data.summarized > 0) {
                showCompactionNote(body, 'done', 'Compacted — summarized ' + data.summarized + ' earlier message' + (data.summarized === 1 ? '' : 's') + '.');
                refreshTokenUsage();
            } else if (data && data.ok) {
                showCompactionNote(body, 'done', 'Nothing to compact yet — keep chatting until there\'s more history.');
            } else {
                showCompactionNote(body, 'done', (data && data.text ? 'Compaction failed — ' + data.text : 'Compaction failed.'));
            }
        }).catch(function () {
            showCompactionNote(body, 'done', 'Compaction failed — check your connection and try again.');
        });
    }

    function setReadonlyState(on) {
        window.AI_CHAT_READONLY = !!on;
        var btn = document.getElementById('aichat-readonly');
        if (btn) {
            if (on) {
                btn.classList.add('active');
                btn.innerHTML = '&#x1f512; Read-only';
                btn.title = 'Read-only: ON — the AI can only read and explain. Click to allow writes.';
                btn.setAttribute('aria-label', 'Read-only mode is on');
            } else {
                btn.classList.remove('active');
                btn.innerHTML = 'Read-only';
                btn.title = 'Read-only: OFF — the AI can read and write. Click to switch to read-only.';
                btn.setAttribute('aria-label', 'Toggle read-only mode');
            }
        }
        var inp = document.getElementById('aichat-input');
        if (inp) inp.placeholder = on
            ? 'Ask about your books… (read-only — the AI can only read and explain)'
            : 'Ask about your books… (Enter to send, Shift+Enter for newline)';
    }
    function toggleReadonly() {
        var target = window.AI_CHAT_READONLY ? '0' : '1';
        fetch(ENDPOINT + '?ajax=set_readonly', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf() },
            body: 'readonly=' + encodeURIComponent(target)
        }).then(function (r) { return r.json(); }).then(function (data) {
            setReadonlyState(!!(data && data.ok && data.readonly === true));
        }).catch(function () { });
    }

    function setCollapsed(collapsed) {
        var d = document.getElementById('aichat-drawer');
        if (!d) return;
        if (collapsed) d.classList.add('collapsed'); else d.classList.remove('collapsed');
        var btn = d.querySelector('.aichat-collapse');
        if (btn) { btn.textContent = collapsed ? '+' : '-'; btn.setAttribute('aria-label', collapsed ? 'Expand chat' : 'Collapse chat'); }
        ss(SS_COLLAPSED, collapsed ? '1' : '0');
    }
    function toggleCollapsed() {
        var d = document.getElementById('aichat-drawer');
        setCollapsed(d ? !d.classList.contains('collapsed') : true);
    }

    function setToolsHidden(hidden) {
        document.body.classList.toggle('aichat-hide-tools', !!hidden);
    }

    function existingIds() {
        var ids = {}, nodes = document.querySelectorAll('#aichat-body .aichat-msg[data-id]');
        nodes.forEach(function (n) { ids[n.getAttribute('data-id')] = true; });
        return ids;
    }

    function updateToolGroupSummary(group) {
        var n = group.querySelectorAll('.aichat-tool-step').length;
        var summary = group.querySelector('summary');
        if (summary) summary.textContent = '\u{1F527} ' + n + ' tool step' + (n === 1 ? '' : 's');
    }

    function appendToolCard(body, card) {
        var last = body.lastElementChild;
        if (last && last.classList.contains('aichat-tool-group')) {
            var groupBody = last.querySelector('.aichat-tool-group-body');
            groupBody.appendChild(card);
            updateToolGroupSummary(last);
            return;
        }
        if (last && last.classList.contains('aichat-tool-step')) {
            var group = document.createElement('details');
            group.className = 'aichat-tool-group';
            var summary = document.createElement('summary');
            summary.className = 'aichat-tool-group-summary';
            var gBody = document.createElement('div');
            gBody.className = 'aichat-tool-group-body';
            group.appendChild(summary);
            group.appendChild(gBody);
            last.replaceWith(group);
            gBody.appendChild(last);
            gBody.appendChild(card);
            updateToolGroupSummary(group);
            return;
        }
        body.appendChild(card);
    }

    function appendMessage(msg) {
        var body = document.getElementById('aichat-body');
        if (!body) return;
        var id = msg.id ? String(msg.id) : '';
        if (id && existingIds()[id]) return;
        if (msg.role === 'assistant' && String(msg.content == null ? '' : msg.content).trim() === '') {
            if (id) ss(SS_LAST, id);
            return;
        }
        var wrap = document.createElement('div');
        wrap.className = 'aichat-msg aichat-' + (msg.role || 'user');
        if (id) wrap.setAttribute('data-id', id);
        if (msg.role === 'tool') {
            if (window.AiChatRender && window.AiChatRender.buildToolCardFromContent) {
                var card = window.AiChatRender.buildToolCardFromContent(msg.tool_name || '', msg.content || '');
                if (id) card.setAttribute('data-id', id);
                appendToolCard(body, card);
                body.scrollTop = body.scrollHeight;
                if (id) ss(SS_LAST, id);
                return;
            }
            wrap.innerHTML = '<em>tool ' + esc(msg.tool_name || '') + ':</em> <code>' + esc(trunc(msg.content || '', 240)) + '</code>';
        } else if (msg.role === 'assistant') {
            if (msg.thinking && window.AiChatRender) wrap.appendChild(window.AiChatRender.buildReasoning(msg.thinking));
            var md = document.createElement('div');
            md.className = 'aichat-md';
            if (window.AiChatRender) window.AiChatRender.fillMarkdown(md, msg.content || '');
            else md.textContent = msg.content || '';
            wrap.appendChild(md);
        } else if (msg.role === 'system') {
            wrap.textContent = msg.content || '';
        } else {
            wrap.textContent = msg.content || '';
            if (msg.role === 'user' && msg.images && msg.images.length) {
                var grid = document.createElement('div');
                grid.className = 'aichat-images';
                for (var ii = 0; ii < msg.images.length; ii++) {
                    (function (im) {
                        var img = document.createElement('img');
                        img.src = im.thumb_url || ('ai_image.php?ref=' + encodeURIComponent(im.ref) + '&thumb=1');
                        img.alt = im.filename || 'attached image';
                        img.title = im.filename || '';
                        grid.appendChild(img);
                    })(msg.images[ii]);
                }
                wrap.appendChild(grid);
            }
            if (msg.role === 'user' && msg.files && msg.files.length) {
                var frow = document.createElement('div');
                frow.className = 'aichat-files';
                for (var fi2 = 0; fi2 < msg.files.length; fi2++) {
                    (function (f) {
                        var href = f.url || (f.ref != null ? ('ai_file.php?ref=' + encodeURIComponent(f.ref)) : '');
                        var a = document.createElement(href ? 'a' : 'span');
                        a.className = 'aichat-file-chip';
                        if (href) { a.href = href; a.target = '_blank'; a.rel = 'noopener'; }
                        a.title = f.filename || 'attached file';
                        a.appendChild(fileIcon(f.filename));
                        var nm = document.createElement('span');
                        nm.textContent = f.filename || 'file';
                        a.appendChild(nm);
                        frow.appendChild(a);
                    })(msg.files[fi2]);
                }
                wrap.appendChild(frow);
            }
            if (msg.role === 'user') {
                var rs = document.createElement('button');
                rs.type = 'button';
                rs.className = 'aichat-resend';
                rs.title = 'Resend this message (if the AI is not responding)';
                rs.textContent = '↻';
                rs.addEventListener('click', function () { resendLast(); });
                wrap.appendChild(rs);
            }
            if (msg.role === 'user' && id) {
                var br = document.createElement('button');
                br.type = 'button';
                br.className = 'aichat-branch';
                br.title = 'Branch from here (start a new chat from this message)';
                br.textContent = '⑂';
                br.addEventListener('click', function () { branchFrom(id); });
                wrap.appendChild(br);
            }
        }
        body.appendChild(wrap);
        body.scrollTop = body.scrollHeight;
        if (id) ss(SS_LAST, id);
        updateResendIcons();
    }

    function updateResendIcons() {
        var body = document.getElementById('aichat-body');
        if (!body) return;
        var users = body.querySelectorAll('.aichat-msg.aichat-user');
        for (var i = 0; i < users.length; i++) {
            var btn = users[i].querySelector('.aichat-resend');
            if (!btn) continue;
            if (i === users.length - 1) btn.classList.remove('aichat-resend-hidden');
            else btn.classList.add('aichat-resend-hidden');
        }
    }

    function resendLast() {
        if (streaming) return;
        var body = document.getElementById('aichat-body');
        if (!body) return;
        var conv = ss(SS_CONV) || '0';
        if (conv === '0') return;
        hideThinking();
        setBusy(true);
        var streamBubble = body.querySelector('.aichat-msg.aichat-assistant.aichat-streaming');
        if (streamBubble) streamBubble.remove();
        showThinking();
        var fd = new FormData();
        fd.append('conversation_id', conv);
        fd.append('csrf_token', csrf());
        fetch(ENDPOINT + '?ajax=resend', {
            method: 'POST', body: fd,
            headers: { 'Accept': 'text/event-stream', 'X-CSRF-Token': csrf() }
        }).then(function (resp) {
            var ctype = resp.headers.get('Content-Type') || '';
            if (resp.ok && ctype.indexOf('text/event-stream') !== -1 && resp.body) {
                return window.AiChatRender.parseSseStream(resp, function (event, data) {
                    onResendEvent(event, data);
                });
            }
            return resp.text().then(function (t) {
                hideThinking();
                try { var r = JSON.parse(t); appendMessage({ role: 'assistant', content: r.text || r.message || 'Resend failed.' }); }
                catch (e) { appendMessage({ role: 'assistant', content: 'Resend failed.' }); }
                setBusy(false);
            });
        }).catch(function () {
            hideThinking();
            appendMessage({ role: 'assistant', content: '(resend interrupted)' });
            setBusy(false);
        });
    }

    var resendState = { bubble: null, content: null, accText: '', accThinking: '' };
    function onResendEvent(event, data) {
        var body = document.getElementById('aichat-body');
        if (!body) return;
        function ensureBubble() {
            if (resendState.bubble) return resendState.content;
            resendState.bubble = document.createElement('div');
            resendState.bubble.className = 'aichat-msg aichat-assistant aichat-streaming';
            if (resendState.accThinking) resendState.bubble.appendChild(window.AiChatRender.buildReasoning(resendState.accThinking));
            resendState.content = document.createElement('div');
            resendState.content.className = 'aichat-md';
            resendState.bubble.appendChild(resendState.content);
            body.appendChild(resendState.bubble);
            return resendState.content;
        }
        function scroll() { body.scrollTop = body.scrollHeight; }
        if (event === 'thinking') {
            resendState.accThinking += data.text || '';
            var rb = resendState.bubble ? resendState.bubble.querySelector('.aichat-reasoning-body') : null;
            if (rb) { rb.textContent = resendState.accThinking; scroll(); }
        } else if (event === 'token') {
            ensureBubble();
            resendState.accText += data.text || '';
            resendState.content.textContent = resendState.accText;
            scroll();
        } else if (event === 'tool') {
            appendToolCard(body, window.AiChatRender.buildToolCard(data.name, data.summary, data.ok, data.preview));
            scroll();
        } else if (event === 'compacting') {
            showCompactionNote(body, 'start'); scroll();
        } else if (event === 'compacted') {
            showCompactionNote(body, 'done'); scroll();
        } else if (event === 'done') {
            hideThinking();
            ensureBubble();
            var finalText = (data.text != null && data.text !== '') ? data.text : resendState.accText;
            window.AiChatRender.fillMarkdown(resendState.content, finalText);
            resendState.bubble.classList.remove('aichat-streaming');
            if (data.conversation_id) { ss(SS_CONV, String(data.conversation_id)); setExpandHref(); populateConvPicker(); }
            if (data.last_message_id) { resendState.bubble.setAttribute('data-id', String(data.last_message_id)); ss(SS_LAST, String(data.last_message_id)); }
            scroll();
            refreshTokenUsage();
            setBusy(false);
            resendState = { bubble: null, content: null, accText: '', accThinking: '' };
        } else if (event === 'error') {
            hideThinking();
            ensureBubble();
            resendState.content.textContent = data.message || ('Error: ' + (data.raw || ''));
            resendState.bubble.classList.remove('aichat-streaming');
            scroll();
            setBusy(false);
            resendState = { bubble: null, content: null, accText: '', accThinking: '' };
        }
    }

    function branchFrom(messageId) {
        if (streaming) return;
        var conv = ss(SS_CONV);
        if (!conv) return;
        var sel = document.getElementById('aichat-conv-picker');
        var currentTitle = '';
        if (sel) {
            for (var i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === String(conv)) { currentTitle = sel.options[i].textContent; break; }
            }
        }
        var name = window.prompt('Name this branch:', 'Branch of ' + (currentTitle || conv));
        if (name === null) return;
        name = name.trim();
        fetch(ENDPOINT + '?ajax=branch', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf() },
            body: 'conversation_id=' + encodeURIComponent(conv) + '&message_id=' + encodeURIComponent(messageId) + '&title=' + encodeURIComponent(name)
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ok) {
                ss(SS_CONV, String(data.conversation_id));
                ss(SS_LAST, null);
                setExpandHref();
                populateConvPicker();
                resync(false);
                restoreDraft();
            } else {
                appendMessage({ role: 'assistant', content: (data && data.error) || 'Could not branch this conversation.' });
            }
        }).catch(function () {
            appendMessage({ role: 'assistant', content: 'Could not branch (network error).' });
        });
    }

    function attachConfirm(body, data) {
        if (!body) return;
        if (!window.AiChatRender || !window.AiChatRender.buildConfirmCard) {
            appendMessage({ role: 'assistant', content: data.summary || data.text || 'Confirmation required.' });
            return;
        }
        var card = window.AiChatRender.buildConfirmCard(data.action_name, data.summary || data.text, data.pending_id);
        body.appendChild(card);
        body.scrollTop = body.scrollHeight;
        window.AiChatRender.wireConfirmCard(card, ENDPOINT + '?ajax=resume', csrf(), function (resp, c) {
            hideThinking();
            var msg = window.AiChatRender.resultBubble(resp.text || (resp.ok ? 'Done.' : 'Action not completed.'), resp.last_message_id);
            c.replaceWith(msg);
            body.scrollTop = body.scrollHeight;
            if (resp.last_message_id) ss(SS_LAST, String(resp.last_message_id));
            if (resp.next && resp.next.kind === 'confirm' && resp.next.pending_id) {
                attachConfirm(body, resp.next);
            } else if (resp.next && resp.next.kind === 'final' && resp.next.text) {
                appendMessage({ role: 'assistant', content: resp.next.text, id: resp.next.last_message_id || 0 });
                if (resp.next.last_message_id) ss(SS_LAST, String(resp.next.last_message_id));
            }
            body.scrollTop = body.scrollHeight;
            if (resp.kind === 'resume_done' && resp.ok && DASHBOARD_ACTIONS.indexOf(data.action_name) !== -1) {
                try { document.dispatchEvent(new CustomEvent('dashboard:layout-changed')); } catch (e) { }
            }
            if (resp.kind === 'resume_done' && resp.ok && ACCOUNT_ACTIONS.indexOf(data.action_name) !== -1) {
                try { if (window.AutoRefresh && window.AutoRefresh.dispatchRefresh) window.AutoRefresh.dispatchRefresh('accounts'); } catch (e) { }
            }
            if (resp.kind === 'resume_done' && resp.ok && JOURNAL_TXN_ACTIONS.indexOf(data.action_name) !== -1) {
                try {
                    if (window.AutoRefresh && window.AutoRefresh.dispatchRefresh) {
                        window.AutoRefresh.dispatchRefresh('journal_entries');
                        window.AutoRefresh.dispatchRefresh('transactions');
                    }
                } catch (e) { }
            }
            if (resp.kind === 'resume_done' && resp.ok && THEME_ACTIONS.indexOf(data.action_name) !== -1) {
                try { if (window.AutoRefresh && window.AutoRefresh.dispatchRefresh) window.AutoRefresh.dispatchRefresh('themes'); } catch (e) { }
            }
            if (resp.kind === 'resume_done' && resp.ok && LAYOUT_PATCH_ACTIONS.indexOf(data.action_name) !== -1) {
                try {
                    var fn = resp.result && resp.result.filename ? String(resp.result.filename) : '';
                    if (!fn) { }
                    else {
                        document.dispatchEvent(new CustomEvent('dnte:layout-patched', { detail: { layout: fn, action: data.action_name } }));
                        var bc = dnteLayoutChannel();
                        if (bc) bc.postMessage({ layout: fn, action: data.action_name });
                    }
                } catch (e) { }
            }
        }, function (intent) {
            if (intent === 'confirm') showThinking();
        });
    }

    function renderWelcome() {
        var body = document.getElementById('aichat-body');
        if (!body) return;
        body.innerHTML = '<div class="aichat-msg aichat-system">Ask me about your books — accounts, the open period, trial balance, or a report.</div>';
    }

    var catchupTimer = null;
    var catchupCount = 0;
    var CATCHUP_INTERVAL = 2500;
    var CATCHUP_MAX = 120;
    function stopCatchup() {
        if (catchupTimer) { clearTimeout(catchupTimer); catchupTimer = null; }
        catchupCount = 0;
        hideThinking();
    }
    function maybeStartCatchup(conv, body, msgs) {
        if (!msgs.length) return;
        if (msgs[msgs.length - 1].role !== 'user') return;
        showThinking(true);
        function poll() {
            catchupCount++;
            if (catchupCount > CATCHUP_MAX) { stopCatchup(); return; }
            var d = document.getElementById('aichat-drawer');
            if (!d || !d.classList.contains('open')) { stopCatchup(); return; }
            if (ss(SS_CONV) !== conv) { stopCatchup(); return; }
            fetch(ENDPOINT + '?ajax=history&conv=' + encodeURIComponent(conv), {
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() }
            }).then(function (r) { return r.json(); }).then(function (data) {
                var m = data.messages || [];
                if (!m.length) { catchupTimer = setTimeout(poll, CATCHUP_INTERVAL); return; }
                if (m[m.length - 1].role !== 'user') {
                    stopCatchup();
                    body.innerHTML = '';
                    m.forEach(appendMessage);
                    body.scrollTop = body.scrollHeight;
                } else {
                    catchupTimer = setTimeout(poll, CATCHUP_INTERVAL);
                }
            }).catch(function () {
                catchupTimer = setTimeout(poll, CATCHUP_INTERVAL);
            });
        }
        catchupTimer = setTimeout(poll, CATCHUP_INTERVAL);
    }

    function numFmt(n) {
        return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function refreshTokenUsage() {
        var el = document.getElementById('aichat-token-usage');
        if (!el) return;
        if (window.AI_CHAT_TOKEN_USAGE_ENABLED !== true) { el.hidden = true; return; }
        var conv = ss(SS_CONV);
        if (!conv) { el.hidden = true; return; }
        fetch(ENDPOINT + '?ajax=context_tokens&conv=' + encodeURIComponent(conv), {
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() }
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data || data.enabled !== true) { el.hidden = true; return; }
            var tokens = (typeof data.tokens === 'number') ? data.tokens : 0;
            var ctxWindow = (typeof data.window === 'number') ? data.window : 0;
            var html = '<span class="aichat-usage-ctx">' + numFmt(tokens) + '/' + numFmt(ctxWindow) + ' ctx</span>';
            var q = data.quota;
            if (q && typeof q.limit === 'number' && q.limit > 0) {
                var used = (typeof q.used === 'number') ? q.used : 0;
                var pct = Math.min(100, Math.round(used * 100 / q.limit));
                var cls = pct >= 100 ? ' aichat-usage-bar--full' : (pct >= 90 ? ' aichat-usage-bar--warn' : '');
                html += '<span class="aichat-usage-rands">'
                    + '<span class="aichat-usage-bar"><span class="aichat-usage-bar__fill' + cls + '" style="width:' + pct + '%"></span></span>'
                    + '<span class="aichat-usage-rands__txt">' + pct + '%</span>'
                    + '</span>';
            }
            el.innerHTML = html;
            el.hidden = false;
        }).catch(function () { el.hidden = true; });
    }

    function resync(restoreScroll) {
        var conv = ss(SS_CONV);
        var body = document.getElementById('aichat-body');
        if (!body) return;
        if (!conv) { renderWelcome(); return; }
        if (catchupTimer) { clearTimeout(catchupTimer); catchupTimer = null; }
        catchupCount = 0;
        fetch(ENDPOINT + '?ajax=history&conv=' + encodeURIComponent(conv), {
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() }
        }).then(function (r) { return r.json(); }).then(function (data) {
            var msgs = data.messages || [];
            refreshTokenUsage();
            body.innerHTML = '';
            if (!msgs.length) { renderWelcome(); hideThinking(); return; }
            msgs.forEach(appendMessage);
            if (msgs[msgs.length - 1].role === 'user') {
                maybeStartCatchup(conv, body, msgs);
                return;
            }
            hideThinking();
            if (data.pending && data.pending.pending_id) {
                attachConfirm(body, data.pending);
                body.scrollTop = body.scrollHeight;
                return;
            }
            if (restoreScroll) {
                var saved = null;
                try { saved = sessionStorage.getItem('aichat_scroll_' + (conv || '0')); } catch (e) {}
                if (saved !== null) {
                    var y = parseInt(saved, 10);
                    if (!isNaN(y) && y >= 0) { body.scrollTop = y; return; }
                }
            }
            body.scrollTop = body.scrollHeight;
        }).catch(function (e) {
            console.error('[aichat] history resync failed:', e);
        });
    }

    var lastFocusResync = 0;
    function resyncIfOpen() {
        var now = Date.now();
        if (now - lastFocusResync < 1500) return;
        lastFocusResync = now;
        var d = document.getElementById('aichat-drawer');
        if (!d || !d.classList.contains('open')) return;
        var conv = ss(SS_CONV);
        if (!conv) return;
        fetch(ENDPOINT + '?ajax=history&conv=' + encodeURIComponent(conv), {
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() }
        }).then(function (r) { return r.json(); }).then(function (data) {
            var msgs = data.messages || [];
            if (!msgs.length) return;
            var body = document.getElementById('aichat-body');
            if (!body) return;
            var lastId = String(msgs[msgs.length - 1].id);
            var shown = {};
            body.querySelectorAll('.aichat-msg[data-id]').forEach(function (n) { shown[n.getAttribute('data-id')] = true; });
            if (shown[lastId]) return;
            body.innerHTML = '';
            msgs.forEach(appendMessage);
            if (data.pending && data.pending.pending_id) attachConfirm(body, data.pending);
            body.scrollTop = body.scrollHeight;
            refreshTokenUsage();
        }).catch(function (e) { console.error('[aichat] focus re-sync failed:', e); });
    }

    function showThinking(withCancel) {
        var body = document.getElementById('aichat-body');
        if (!body) return;
        var t = document.createElement('div');
        t.id = 'aichat-thinking'; t.className = 'aichat-msg aichat-thinking';
        if (withCancel) {
            t.innerHTML = 'Thinking… <button type="button" class="aichat-thinking-cancel" id="aichat-thinking-cancel">Cancel</button>';
        } else {
            t.textContent = 'Thinking…';
        }
        body.appendChild(t);
        if (withCancel) {
            var btn = t.querySelector('.aichat-thinking-cancel');
            if (btn) btn.addEventListener('click', cancelThinking);
        }
        body.scrollTop = body.scrollHeight;
    }
    function hideThinking() {
        var t = document.getElementById('aichat-thinking');
        if (t) t.remove();
    }
    function cancelThinking() {
        var conv = ss(SS_CONV);
        if (!conv) return;
        var btn = document.getElementById('aichat-thinking-cancel');
        if (btn) { btn.disabled = true; btn.textContent = 'Cancelling…'; }
        fetch(ENDPOINT + '?ajax=cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-CSRF-Token': csrf() },
            body: 'conversation_id=' + encodeURIComponent(conv)
        }).then(function (r) { return r.json(); }).then(function () {
            stopCatchup();
            resync(false);
        }).catch(function () {
            if (btn) { btn.disabled = false; btn.textContent = 'Cancel'; }
        });
    }

    function send() {
        if (streaming) return;
        var inp = document.getElementById('aichat-input');
        if (!inp) return;
        var text = inp.value.trim();
        var files = pendingFiles.slice();
        if (!text && !files.length) return;
        stopCatchup();
        var conv = ss(SS_CONV) || '0';
        var liveImgs = files.filter(function (p) { return (p.type || '').indexOf('image/') === 0; })
            .map(function (p) { return { thumb_url: p.url, filename: p.name }; });
        var liveDocs = files.filter(function (p) { return (p.type || '').indexOf('image/') !== 0; })
            .map(function (p) { return { filename: p.name, url: '' }; });
        appendMessage({ role: 'user', content: text, images: liveImgs, files: liveDocs.length ? liveDocs : undefined });
        inp.value = '';
        clearDraft();
        clearAttachments();
        streamSend(conv, text, files);
    }

    function showCompactionNote(container, phase, msg) {
        if (!container) return;
        var note = container.querySelector('.aichat-compact-note');
        if (phase === 'start') {
            if (!note) {
                note = document.createElement('div');
                note.className = 'aichat-compact-note aichat-compact-note--active';
                container.appendChild(note);
            }
            note.classList.add('aichat-compact-note--active');
            note.textContent = 'Compacting conversation…';
        } else {
            if (!note) {
                note = document.createElement('div');
                note.className = 'aichat-compact-note';
                container.appendChild(note);
            }
            note.classList.remove('aichat-compact-note--active');
            note.textContent = msg || 'Conversation compacted — earlier messages summarized to keep the chat running.';
        }
    }

    function streamSend(conv, text, files) {
        var body = document.getElementById('aichat-body');
        if (!body) return;
        setBusy(true);
        if (!window.AiChatRender || !window.AiChatRender.parseSseStream) { fallbackSend(conv, text); return; }
        var state = { bubble: null, content: null, accText: '', accThinking: '', started: false };

        function ensureBubble() {
            if (state.bubble) return state.content;
            state.bubble = document.createElement('div');
            state.bubble.className = 'aichat-msg aichat-assistant aichat-streaming';
            if (state.accThinking) state.bubble.appendChild(window.AiChatRender.buildReasoning(state.accThinking));
            state.content = document.createElement('div');
            state.content.className = 'aichat-md';
            state.bubble.appendChild(state.content);
            body.appendChild(state.bubble);
            return state.content;
        }
        function scroll() { body.scrollTop = body.scrollHeight; }
        function onEvent(event, data) {
            state.started = true;
            if (event === 'thinking') {
                state.accThinking += data.text || '';
                var rb = state.bubble ? state.bubble.querySelector('.aichat-reasoning-body') : null;
                if (rb) { rb.textContent = state.accThinking; scroll(); }
            } else if (event === 'token') {
                ensureBubble();
                state.accText += data.text || '';
                state.content.textContent = state.accText;
                scroll();
            } else if (event === 'tool') {
                appendToolCard(body, window.AiChatRender.buildToolCard(data.name, data.summary, data.ok, data.preview));
                scroll();
            } else if (event === 'compacting') {
                showCompactionNote(body, 'start'); scroll();
            } else if (event === 'compacted') {
                showCompactionNote(body, 'done'); scroll();
            } else if (event === 'done') {
                if (data.kind === 'confirm' && data.pending_id) {
                    if (data.conversation_id) { ss(SS_CONV, String(data.conversation_id)); setExpandHref(); populateConvPicker(); }
                    if (state.bubble) {
                        if (state.accText && state.accText.trim() !== '') {
                            window.AiChatRender.fillMarkdown(state.content, state.accText);
                            state.bubble.classList.remove('aichat-streaming');
                        } else {
                            state.bubble.remove();
                        }
                    }
                    attachConfirm(body, data);
                    scroll();
                    refreshTokenUsage();
                    setBusy(false);
                    return;
                }
                ensureBubble();
                var finalText = (data.text != null && data.text !== '') ? data.text : state.accText;
                window.AiChatRender.fillMarkdown(state.content, finalText);
                state.bubble.classList.remove('aichat-streaming');
                if (data.conversation_id) { ss(SS_CONV, String(data.conversation_id)); setExpandHref(); populateConvPicker(); }
                if (data.last_message_id) { state.bubble.setAttribute('data-id', String(data.last_message_id)); ss(SS_LAST, String(data.last_message_id)); }
                scroll();
                refreshTokenUsage();
                setBusy(false);
            } else if (event === 'error') {
                ensureBubble();
                state.content.textContent = data.message || ('Error: ' + (data.raw || ''));
                if (state.bubble) state.bubble.classList.remove('aichat-streaming');
                scroll();
                setBusy(false);
            }
        }

        var fd = new FormData();
        fd.append('conversation_id', conv);
        fd.append('message', text);
        fd.append('csrf_token', csrf());
        if (files && files.length) for (var sf = 0; sf < files.length; sf++) fd.append('attachments[]', files[sf].file);
        fetch(ENDPOINT + '?ajax=stream', {
            method: 'POST', body: fd,
            headers: { 'Accept': 'text/event-stream', 'X-CSRF-Token': csrf() }
        }).then(function (resp) {
            var ctype = resp.headers.get('Content-Type') || '';
            if (resp.ok && ctype.indexOf('text/event-stream') !== -1 && resp.body) {
                return window.AiChatRender.parseSseStream(resp, onEvent);
            }
            return resp.text().then(function (t) {
                if (state.bubble) state.bubble.remove();
                try { handleSendResult(JSON.parse(t)); setBusy(false); }
                catch (e) { fallbackSend(conv, text, files); }
            });
        }).catch(function () {
            if (state.started) {
                ensureBubble();
                if (state.bubble) state.bubble.classList.remove('aichat-streaming');
                if (!state.accText) state.content.textContent = '(stream interrupted)';
                scroll();
                setBusy(false);
            } else {
                if (state.bubble) state.bubble.remove();
                fallbackSend(conv, text, files);
            }
        });
    }

    function fallbackSend(conv, text, files) {
        showThinking();
        var fd = new FormData();
        fd.append('conversation_id', conv);
        fd.append('message', text);
        fd.append('csrf_token', csrf());
        if (files && files.length) for (var sf = 0; sf < files.length; sf++) fd.append('attachments[]', files[sf].file);
        fetch(ENDPOINT + '?ajax=send', {
            method: 'POST', body: fd,
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() }
        }).then(function (r) { return r.json(); }).then(function (data) {
            hideThinking();
            handleSendResult(data);
            setBusy(false);
        }).catch(function (e) {
            hideThinking();
            appendMessage({ role: 'assistant', content: '(network error: ' + e + ')' });
            setBusy(false);
        });
    }

    function handleSendResult(data) {
        if (!data) return;
        if (data.conversation_id) {
            ss(SS_CONV, String(data.conversation_id));
            setExpandHref();
            populateConvPicker();
            refreshTokenUsage();
        }
        if (data.kind === 'confirm' && data.pending_id) {
            var cbody = document.getElementById('aichat-body');
            if (data.text && data.text.trim() !== '') {
                appendMessage({ role: 'assistant', content: data.text, thinking: data.thinking || '', id: data.last_message_id });
            }
            attachConfirm(cbody, data);
            return;
        }
        if (data.text) appendMessage({ role: 'assistant', content: data.text, thinking: data.thinking || '', id: data.last_message_id });
    }

    function init() {
        buildFab();
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', applyVv);
            window.visualViewport.addEventListener('scroll', applyVv);
        }
        window.addEventListener('focus', resyncIfOpen);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') resyncIfOpen();
        });
        installNavGuard();
        if (ss(SS_OPEN) === '1') open();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    document.addEventListener('htmx:load', function () {
        if (!fabBuilt || !document.getElementById('aichat-fab')) buildFab();
        if (ss(SS_OPEN) === '1' && !document.getElementById('aichat-drawer')) open();
    });

    window.aiTransport = { send: send, resync: resync, open: open, close: close };
})();