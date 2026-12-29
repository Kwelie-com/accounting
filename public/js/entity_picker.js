(function () {
    'use strict';

    function applyHighlight() {
        var h = document.getElementById('picker-entity-id');
        var sel = h ? h.value : '';
        document.querySelectorAll('.entity-option').forEach(function (li) {
            var isSel = sel !== '' && li.getAttribute('data-id') === sel;
            li.classList.toggle('selected', isSel);
            li.setAttribute('aria-selected', isSel ? 'true' : 'false');
        });
    }

    function syncDateVisibility() {
        var t = document.getElementById('picker-type');
        if (!t) { return; }
        var isAccount = t.value === 'account';
        document.querySelectorAll('.picker-date-field').forEach(function (el) {
            el.style.display = isAccount ? 'none' : '';
        });
    }

    function selectRow(li) {
        var h = document.getElementById('picker-entity-id');
        if (h) { h.value = li.getAttribute('data-id'); }
        applyHighlight();
    }

    document.addEventListener('click', function (e) {
        var li = e.target.closest ? e.target.closest('.entity-option') : null;
        if (li) { selectRow(li); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') { return; }
        var li = e.target.closest ? e.target.closest('.entity-option') : null;
        if (!li) { return; }
        e.preventDefault();
        selectRow(li);
    });

    document.addEventListener('change', function (e) {
        if (!e.target || e.target.id !== 'picker-type') { return; }
        syncDateVisibility();
        var h = document.getElementById('picker-entity-id');
        if (h) { h.value = ''; }
        applyHighlight();
    });

    document.addEventListener('htmx:afterSwap', function () {
        applyHighlight();
        syncDateVisibility();
    });

    document.addEventListener('DOMContentLoaded', function () {
        applyHighlight();
        syncDateVisibility();
    });
})();