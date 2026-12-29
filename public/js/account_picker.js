(function () {
    'use strict';

    function formOf(li) {
        return li.closest ? li.closest('.reconcile-form') : null;
    }

    function applyHighlight() {
        document.querySelectorAll('.account-picker').forEach(function (picker) {
            var hidden = picker.querySelector('input[name="new_account"]');
            var sel = hidden ? hidden.value : '';
            picker.querySelectorAll('.account-option').forEach(function (li) {
                var isSel = sel !== '' && li.getAttribute('data-code') === sel;
                li.classList.toggle('selected', isSel);
                li.setAttribute('aria-selected', isSel ? 'true' : 'false');
            });
        });
    }

    function syncVatVisibility(li) {
        var form = formOf(li);
        if (!form) { return; }
        var vatSection    = form.querySelector('.vat-section');
        var vatCheckbox   = form.querySelector('.vat-checkbox');
        var vatRateLabel  = form.querySelector('.vat-rate-label');
        var vatRateSelect = form.querySelector('.vat-rate-select');
        if (!vatSection) { return; }
        var accType = (li.getAttribute('data-type') || '').toLowerCase();
        if (accType === 'expense' || accType === 'revenue') {
            vatSection.style.display = 'block';
        } else {
            vatSection.style.display = 'none';
            if (vatCheckbox)   { vatCheckbox.checked = false; }
            if (vatRateSelect) { vatRateSelect.selectedIndex = 0; }
            if (vatRateLabel)  { vatRateLabel.style.display = 'none'; }
            if (vatRateSelect) { vatRateSelect.style.display = 'none'; }
        }
    }

    function selectRow(li) {
        var form = formOf(li);
        if (!form) { return; }
        var hidden = form.querySelector('input[name="new_account"]');
        if (hidden) { hidden.value = li.getAttribute('data-code'); }
        applyHighlight();
        syncVatVisibility(li);
    }

    document.addEventListener('click', function (e) {
        var li = e.target.closest ? e.target.closest('.account-option') : null;
        if (li) { selectRow(li); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') { return; }
        var li = e.target.closest ? e.target.closest('.account-option') : null;
        if (!li) { return; }
        e.preventDefault();
        selectRow(li);
    });

    document.addEventListener('htmx:afterSwap', function () {
        applyHighlight();
    });

    document.addEventListener('DOMContentLoaded', function () {
        applyHighlight();
    });
})();