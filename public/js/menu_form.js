(function () {
    'use strict';

    function getNavMap(form) {
        try {
            var m = JSON.parse(form.getAttribute('data-nav-map') || '{"main":[],"module":[]}');
            return { main: m.main || [], module: m.module || [] };
        } catch (e) {
            return { main: [], module: [] };
        }
    }

    function syncUrl(form) {
        var dropdown = form.querySelector('input[name="is_dropdown"]');
        var urlField = form.querySelector('input[name="url"]');
        if (!dropdown || !urlField) return;
        if (dropdown.checked) {
            urlField.disabled = true;
            urlField.value = '';
        } else {
            urlField.disabled = false;
        }
    }

    function neighbors(items, order) {
        var before = null, after = null, tie = [];
        items.forEach(function (it) {
            if (it.order < order && (before === null || it.order > before.order)) before = it;
            if (it.order > order && (after === null || it.order < after.order)) after = it;
            if (it.order === order) tie.push(it.name);
        });
        return { before: before, after: after, tie: tie };
    }

    function phrase(n) {
        var pos = [];
        pos.push(n.before ? 'after \u201c' + n.before.name + '\u201d' : 'at the start');
        pos.push(n.after ? 'before \u201c' + n.after.name + '\u201d' : 'at the end');
        return pos[0] + ', ' + pos[1];
    }

    function updateHint(form) {
        var orderField = form.querySelector('input[name="order_num"]');
        var orderHint = form.querySelector('#order-hint');
        var parentSelect = form.querySelector('select[name="parent_id"]');
        var dropdown = form.querySelector('input[name="is_dropdown"]');
        if (!orderField || !orderHint) return;
        if (parentSelect && parentSelect.value !== '') {
            orderHint.textContent = 'Nested under the selected parent \u2014 order positions it among that parent\u2019s children (lower = higher).';
            return;
        }
        var order = parseInt(orderField.value, 10);
        if (isNaN(order)) { orderHint.textContent = ''; return; }
        var isDropdown = dropdown ? dropdown.checked : false;
        var hasChildren = form.getAttribute('data-has-children') === 'true';
        var navMap = getNavMap(form);
        if (isDropdown || hasChildren) {
            var n = neighbors(navMap.module, order);
            var msg = 'Module dropdown: will appear ' + phrase(n) + '.';
            if (n.tie.length) msg += ' Note: ' + n.tie.join(', ') + ' also use order ' + order + '.';
            orderHint.textContent = msg;
        } else {
            var m = neighbors(navMap.main, order);
            var msg2 = 'Top nav: will appear ' + phrase(m) + '.';
            if (m.tie.length) msg2 += ' Note: ' + m.tie.join(', ') + ' also use order ' + order + ', so the exact slot is shared.';
            orderHint.textContent = msg2;
        }
    }

    function initForm(form) {
        syncUrl(form);
        updateHint(form);
    }

    document.addEventListener('change', function (e) {
        var form = e.target.closest ? e.target.closest('form') : null;
        if (!form) return;
        if (e.target.name === 'is_dropdown') { syncUrl(form); updateHint(form); }
        if (e.target.name === 'parent_id') updateHint(form);
    });
    document.addEventListener('input', function (e) {
        var form = e.target.closest ? e.target.closest('form') : null;
        if (!form) return;
        if (e.target.name === 'order_num') updateHint(form);
    });

    function initAll() {
        document.querySelectorAll('form[data-nav-map]').forEach(initForm);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
    document.addEventListener('htmx:afterSwap', function () {
        document.querySelectorAll('form[data-nav-map]').forEach(initForm);
    });
})();