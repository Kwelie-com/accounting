(function () {
    'use strict';

    var FRAGMENT_URL = 'account_picker_options.php';

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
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

    function lookupName(code) {
        if (!code) { return ''; }
        if (window.accountMap && window.accountMap[code]) {
            var v = String(window.accountMap[code]);
            var suffix = ' (' + code + ')';
            if (v.slice(-suffix.length) === suffix) { return v.slice(0, -suffix.length); }
            return v;
        }
        return '';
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

    function setPickerValue(picker, code, name, type) {
        if (!picker || !code) { return; }
        var hidden = hiddenOf(picker);
        if (hidden) { hidden.value = code; }
        var input = picker.querySelector('.account-picker-search');
        if (input) {
            input.value = (name || code) + ' (' + code + ')';
            input.setAttribute('readonly', '');
        }
        var changeBtn = picker.querySelector('.account-picker-change');
        if (changeBtn) { changeBtn.hidden = false; }
        applyHighlight(picker);
        emitSelect(picker, code, name, type);
    }

    function clearPickerValue(picker) {
        if (!picker) { return; }
        var hidden = hiddenOf(picker);
        if (hidden) { hidden.value = ''; }
        var input = picker.querySelector('.account-picker-search');
        if (input) {
            input.value = '';
            input.removeAttribute('readonly');
        }
        var changeBtn = picker.querySelector('.account-picker-change');
        if (changeBtn) { changeBtn.hidden = true; }
        applyHighlight(picker);
        emitClear(picker);
    }

    function emitSelect(picker, code, name, type) {
        if (!picker) { return; }
        picker.dispatchEvent(new CustomEvent('accountpicker:select', {
            bubbles: true,
            detail: { code: code, name: name || code, type: (type || '').toLowerCase() }
        }));
    }

    function emitClear(picker) {
        if (!picker) { return; }
        picker.dispatchEvent(new CustomEvent('accountpicker:clear', {
            bubbles: true,
            detail: {}
        }));
    }

    function openList(picker) {
        var list = listOf(picker);
        if (list) { list.classList.remove('closed'); }
    }

    function closeList(picker) {
        var list = listOf(picker);
        if (list) { list.classList.add('closed'); }
    }

    function fetchPicker(picker, q, cat, browse) {
        if (!picker) { return; }
        var list = listOf(picker);
        if (!list) { return; }

        var descId = picker.getAttribute('data-description');
        var descEl = descId ? document.getElementById(descId) : null;
        var context = picker.getAttribute('data-context') || 'debit';
        var hidden = hiddenOf(picker);
        var selected = hidden ? hidden.value : '';
        var category = cat || picker._cat || 'all';
        var params = new URLSearchParams();
        params.set('q', q || '');
        params.set('desc', descEl ? descEl.value : '');
        params.set('context', context);
        params.set('selected', selected);
        params.set('cat', category);
        params.set('browse', browse ? '1' : '0');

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

    function onCategoryClick(picker, btn) {
        var cat = btn.getAttribute('data-cat') || 'all';
        picker._cat = cat;
        var group = btn.closest('.account-picker-cats');
        if (group) {
            group.querySelectorAll('.account-picker-cat').forEach(function (b) {
                b.classList.toggle('active', b === btn);
            });
        }
        var input = picker.querySelector('.account-picker-search');
        var q = input ? input.value.trim() : '';
        openList(picker);
        fetchPicker(picker, q, cat, false);
    }

    function wirePicker(picker) {
        if (!picker) { return; }
        var input = picker.querySelector('.account-picker-search');
        if (!input) { return; }

        input.addEventListener('focus', function () {
            if (input.hasAttribute('readonly')) { return; }
            openList(picker);
            if (input.value === '') {
                fetchPicker(picker, '', null, true);
            }
        });

        var searchDebounce = debounce(function () {
            openList(picker);
            fetchPicker(picker, input.value.trim(), null, false);
        }, 200);
        input.addEventListener('input', function () {
            searchDebounce();
        });

        input.addEventListener('change', function () {
            if (input.value.trim() === '') {
                openList(picker);
                fetchPicker(picker, '', null, true);
            }
        });

        var group = picker.querySelector('.account-picker-cats');
        if (group) {
            group.querySelectorAll('.account-picker-cat').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    onCategoryClick(picker, btn);
                });
            });
        }
    }

    function selectOption(li) {
        var picker = li.closest('.account-picker');
        if (!picker) { return; }
        var code = li.getAttribute('data-code');
        var name = li.getAttribute('data-name') || code;
        var type = li.getAttribute('data-type') || '';
        setPickerValue(picker, code, name, type);
        closeList(picker);
        setStatus(picker, '');
    }

    document.addEventListener('click', function (e) {
        var li = e.target.closest ? e.target.closest('.account-option') : null;
        if (li) { selectOption(li); return; }

        var changeBtn = e.target.closest ? e.target.closest('.account-picker-change') : null;
        if (changeBtn) {
            var p = changeBtn.closest('.account-picker');
            if (p) {
                clearPickerValue(p);
                var input = p.querySelector('.account-picker-search');
                if (input) { input.focus(); }
                setStatus(p, '');
            }
            return;
        }

        document.querySelectorAll('.account-picker.smart-account-picker').forEach(function (picker) {
            if (!picker.contains(e.target)) {
                closeList(picker);
            }
        });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') { return; }
        var li = e.target.closest ? e.target.closest('.account-option') : null;
        if (!li) { return; }
        e.preventDefault();
        selectOption(li);
    });

    function wireDescription(picker) {
        var descId = picker.getAttribute('data-description');
        if (!descId) { return; }
        var descEl = document.getElementById(descId);
        if (!descEl) { return; }
        descEl.addEventListener('input', debounce(function () {
            var desc = descEl.value.trim();
            var input = picker.querySelector('.account-picker-search');
            if (input && input.value.trim() !== '') { return; }
            var hasSpace = /\s/.test(desc);
            if (desc !== '' && !hasSpace) {
                openList(picker);
                fetchPicker(picker, desc, null, false);
            } else {
                openList(picker);
                fetchPicker(picker, '', null, false);
            }
        }, 300));
    }

    function wireHiddenChange(picker) {
        var hidden = hiddenOf(picker);
        if (!hidden) { return; }
        hidden.addEventListener('change', function () {
            var code = hidden.value;
            if (code === '') {
                clearPickerValue(picker);
                return;
            }
            var name = lookupName(code);
            var type = '';
            var list = listOf(picker);
            if (list) {
                var opt = list.querySelector('.account-option[data-code="' + code + '"]');
                if (opt) {
                    if (!name) { name = opt.getAttribute('data-name') || code; }
                    type = opt.getAttribute('data-type') || '';
                }
            }
            setPickerValue(picker, code, name || code, type);
        });
    }

    function wireValidationOnce(form) {
        if (form._apValidated) { return; }
        form._apValidated = true;
        form.addEventListener('submit', function (e) {
            var pickers = form.querySelectorAll('.account-picker.smart-account-picker[data-required="true"]');
            for (var i = 0; i < pickers.length; i++) {
                var hidden = hiddenOf(pickers[i]);
                if (hidden && hidden.value === '') {
                    e.preventDefault();
                    e.stopPropagation();
                    setStatus(pickers[i], 'Please choose an account.');
                    var input = pickers[i].querySelector('.account-picker-search');
                    if (input) { input.focus(); }
                    return;
                }
            }
        });
    }

    function wireAllValidation(root) {
        (root || document).querySelectorAll('form').forEach(wireValidationOnce);
    }

    function wireAllPickers(root) {
        (root || document).querySelectorAll('.account-picker.smart-account-picker').forEach(function (picker) {
            if (picker._apWired) { return; }
            picker._apWired = true;
            wirePicker(picker);
            wireDescription(picker);
            wireHiddenChange(picker);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        wireAllPickers(document);
        wireAllValidation(document);
        document.addEventListener('htmx:afterSwap', function (e) {
            if (e && e.target) {
                wireAllPickers(e.target);
                wireAllValidation(e.target);
            }
        });
    });
})();