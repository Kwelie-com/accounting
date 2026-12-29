(function () {
    'use strict';

    var FRAGMENT_URL = 'account_picker_options.php';
    var AI_URL = 'ai_suggest_account.php';

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function descriptionEl() {
        return document.getElementById('demo-description');
    }

    function pickerFor(context) {
        return document.querySelector('.account-picker[data-context="' + context + '"]');
    }

    function hiddenOf(picker) {
        return picker ? picker.querySelector('input[type="hidden"]') : null;
    }

    function listOf(picker) {
        return picker ? picker.querySelector('.account-options-list') : null;
    }

    function statusOf(picker) {
        return picker ? picker.querySelector('.account-picker-status') : null;
    }

    function setStatus(picker, text) {
        var s = statusOf(picker);
        if (s) { s.textContent = text || ''; }
    }

    function applyHighlight(picker) {
        if (!picker) { return; }
        var hidden = hiddenOf(picker);
        var sel = hidden ? hidden.value : '';
        picker.querySelectorAll('.account-option').forEach(function (li) {
            var isSel = sel !== '' && li.getAttribute('data-code') === sel;
            li.classList.toggle('selected', isSel);
            li.setAttribute('aria-selected', isSel ? 'true' : 'false');
        });
    }

    function setPickerValue(picker, code, name) {
        if (!picker || !code) { return; }
        var hidden = hiddenOf(picker);
        if (hidden) { hidden.value = code; }
        var chip = picker.querySelector('.account-picker-chip');
        if (chip) {
            chip.textContent = (name || code) + ' (' + code + ')';
            chip.style.display = 'inline-block';
        }
        applyHighlight(picker);
    }

    function fetchPicker(picker, q) {
        if (!picker) { return; }
        var list = listOf(picker);
        if (!list) { return; }

        var descEl = descriptionEl();
        var context = picker.getAttribute('data-context') || 'debit';
        var hidden = hiddenOf(picker);
        var selected = hidden ? hidden.value : '';
        var params = new URLSearchParams();
        params.set('q', q || '');
        params.set('desc', descEl ? descEl.value : '');
        params.set('context', context);
        params.set('selected', selected);

        picker._reqId = (picker._reqId || 0) + 1;
        var myId = picker._reqId;
        setStatus(picker, q ? 'Searching…' : 'Loading…');

        fetch(FRAGMENT_URL + '?' + params.toString(), { headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) {
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                return r.text();
            })
            .then(function (html) {
                if (picker._reqId !== myId) { return; }
                list.innerHTML = html;
                applyHighlight(picker);
                var n = list.querySelectorAll('.account-option').length;
                setStatus(picker, q ? (n + ' result' + (n === 1 ? '' : 's')) : 'Showing chart — type to search');
            })
            .catch(function () {
                if (picker._reqId !== myId) { return; }
                list.innerHTML = '<div class="account-list-empty">Could not load accounts.</div>';
                setStatus(picker, 'Error loading accounts');
            });
    }

    function debounce(fn, ms) {
        var t = null;
        return function () {
            var args = arguments, ctx = this;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(ctx, args); }, ms);
        };
    }

    function wirePicker(picker) {
        if (!picker) { return; }
        var input = picker.querySelector('.account-picker-search');
        if (!input) { return; }

        input.addEventListener('focus', function () {
            if (input.value === '') {
                fetchPicker(picker, '');
            }
        });

        var searchDebounce = debounce(function () {
            fetchPicker(picker, input.value.trim());
        }, 200);
        input.addEventListener('input', function () {
            searchDebounce();
        });

        input.addEventListener('change', function () {
            if (input.value.trim() === '') {
                fetchPicker(picker, '');
            }
        });
    }

    function selectOption(li) {
        var picker = li.closest('.account-picker');
        if (!picker) { return; }
        var code = li.getAttribute('data-code');
        var name = li.getAttribute('data-name') || code;
        setPickerValue(picker, code, name);
        var input = picker.querySelector('.account-picker-search');
        if (input) { input.blur(); }
    }

    document.addEventListener('click', function (e) {
        var li = e.target.closest ? e.target.closest('.account-option') : null;
        if (li) { selectOption(li); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') { return; }
        var li = e.target.closest ? e.target.closest('.account-option') : null;
        if (!li) { return; }
        e.preventDefault();
        selectOption(li);
    });

    var descDebounce = debounce(function () {
        var descEl = descriptionEl();
        var desc = descEl ? descEl.value.trim() : '';
        document.querySelectorAll('.account-picker').forEach(function (picker) {
            var input = picker.querySelector('.account-picker-search');
            if (input && input.value.trim() !== '') { return; }
            var hasSpace = /\s/.test(desc);
            if (desc !== '' && !hasSpace) {
                fetchPicker(picker, desc);
            } else {
                fetchPicker(picker, '');
            }
        });
    }, 300);

    function suggestAccount() {
        var descEl = descriptionEl();
        var desc = descEl ? descEl.value.trim() : '';
        if (!desc) {
            var card = document.getElementById('demo-suggest-card');
            if (card) {
                card.style.display = 'block';
                card.innerHTML = '<div class="ai-suggest-error">Enter a description first.</div>';
            }
            return;
        }
        var card = document.getElementById('demo-suggest-card');
        if (!card) { return; }
        card.style.display = 'block';
        card.innerHTML = '<div class="ai-suggest-loading">✨ Thinking…</div>';
        fetch(AI_URL + '?desc=' + encodeURIComponent(desc) + '&context=debit', { headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) {
                    card.innerHTML = '<div class="ai-suggest-error">' + escapeHtml(data.error || 'AI suggestion failed.') + '</div>';
                    return;
                }
                card.innerHTML =
                    '<div class="ai-suggest-result">' +
                    '<div class="ai-suggest-title">✨ AI suggests: ' + escapeHtml(data.name) +
                    ' <span class="account-option-code">(' + escapeHtml(data.code) + ')</span></div>' +
                    (data.reason ? '<div class="ai-suggest-reason">' + escapeHtml(data.reason) + '</div>' : '') +
                    '<div class="ai-suggest-actions">' +
                    '<button type="button" class="button button-sm" id="ai-suggest-use">Use this account</button>' +
                    '<button type="button" class="button-sm" id="ai-suggest-dismiss">Dismiss</button>' +
                    '</div></div>';
                document.getElementById('ai-suggest-use').addEventListener('click', function () {
                    setPickerValue(pickerFor('debit'), data.code, data.name);
                    card.style.display = 'none';
                });
                document.getElementById('ai-suggest-dismiss').addEventListener('click', function () {
                    card.style.display = 'none';
                });
            })
            .catch(function () {
                card.innerHTML = '<div class="ai-suggest-error">AI request failed.</div>';
            });
    }

    function onTemplateChange() {
        var sel = document.getElementById('demo-template');
        if (!sel) { return; }
        var t = sel.options[sel.selectedIndex];
        if (!t || !t.value) { return; }
        var debit = t.getAttribute('data-debit');
        var credit = t.getAttribute('data-credit');
        if (debit) { setPickerValue(pickerFor('debit'), debit, t.getAttribute('data-debit-name') || debit); }
        if (credit) { setPickerValue(pickerFor('credit'), credit, t.getAttribute('data-credit-name') || credit); }
    }

    function onAiToggle() {
        var toggle = document.getElementById('demo-ai-toggle');
        var btn = document.getElementById('demo-suggest');
        var card = document.getElementById('demo-suggest-card');
        if (!toggle || !btn) { return; }
        btn.style.display = toggle.checked ? 'inline-block' : 'none';
        if (!toggle.checked && card) { card.style.display = 'none'; }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.account-picker').forEach(wirePicker);

        var descEl = descriptionEl();
        if (descEl) {
            descEl.addEventListener('input', descDebounce);
        }

        var suggestBtn = document.getElementById('demo-suggest');
        if (suggestBtn) { suggestBtn.addEventListener('click', suggestAccount); }
        var template = document.getElementById('demo-template');
        if (template) { template.addEventListener('change', onTemplateChange); }
        var toggle = document.getElementById('demo-ai-toggle');
        if (toggle) {
            toggle.addEventListener('change', onAiToggle);
            onAiToggle();
        }
        var resetBtn = document.getElementById('demo-reset');
        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                document.querySelectorAll('.account-picker').forEach(function (picker) {
                    var hidden = hiddenOf(picker);
                    if (hidden) { hidden.value = ''; }
                    var chip = picker.querySelector('.account-picker-chip');
                    if (chip) { chip.style.display = 'none'; }
                    var input = picker.querySelector('.account-picker-search');
                    if (input) { input.value = ''; }
                    var list = listOf(picker);
                    if (list) { list.innerHTML = '<div class="account-list-empty">Click to choose an account…</div>'; }
                    setStatus(picker, '');
                });
                var d = descriptionEl();
                if (d) { d.value = ''; }
                if (template) { template.selectedIndex = 0; }
                var card = document.getElementById('demo-suggest-card');
                if (card) { card.style.display = 'none'; }
            });
        }
    });
})();