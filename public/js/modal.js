(function () {
    'use strict';

    function getModal() { return document.getElementById('app-modal'); }
    function getHost() { return document.getElementById('modal-host'); }

    function openModal() {
        var m = getModal();
        if (m) {
            m.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeModal() {
        var m = getModal();
        var h = getHost();
        if (m) { m.classList.remove('is-open'); }
        if (h) { h.innerHTML = ''; }
        document.body.style.overflow = '';
    }

    window.openModal = openModal;
    window.closeModal = closeModal;

    function refreshFragment(fragmentId) {
        if (!window.htmx) { return; }
        var el = document.getElementById(fragmentId);
        if (el) { window.htmx.trigger(el, 'refresh'); }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var m = getModal();
        if (!m) { return; }

        m.addEventListener('click', function (e) {
            if (e.target === m) { closeModal(); }
        });
        var closeBtn = m.querySelector('.app-modal-close');
        if (closeBtn) { closeBtn.addEventListener('click', closeModal); }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && m.classList.contains('is-open')) { closeModal(); }
        });

        document.addEventListener('closeModal', closeModal);
        document.addEventListener('refreshRoles', function () { refreshFragment('roles-table-fragment'); });
        document.addEventListener('refreshVatRates', function () { refreshFragment('vat-rates-table-fragment'); });
        document.addEventListener('refreshVatPeriods', function () { refreshFragment('vat-periods-table-fragment'); });
        document.addEventListener('refreshMenuItems', function () { refreshFragment('menu-items-table-fragment'); });
        document.addEventListener('navRefresh', function () { refreshFragment('nav-fragment'); });
        document.addEventListener('refreshFinancialPeriods', function () { refreshFragment('financial-periods-table-fragment'); });
        document.addEventListener('refreshAccounts', function () { refreshFragment('accounts-table-fragment'); });
        document.addEventListener('refreshClients', function () { refreshFragment('clients-table-fragment'); });
        document.addEventListener('refreshBankAccounts', function () { refreshFragment('bank-accounts-table-fragment'); });
        document.addEventListener('refreshUsers', function () { refreshFragment('users-table-fragment'); });
        document.addEventListener('refreshTransactions', function () { refreshFragment('transaction-lines-table'); });
        document.addEventListener('refreshImages', function () { refreshFragment('images-table-fragment'); });
        document.addEventListener('refreshAuditLogs', function () { refreshFragment('audit-logs-table-fragment'); });
        document.addEventListener('refreshBudgets', function () { refreshFragment('budgets-table-fragment'); });
        document.addEventListener('refreshCategories', function () { refreshFragment('categories-table-fragment'); });
        document.addEventListener('refreshMyCategories', function () { refreshFragment('my-categories-table-fragment'); });
    });
})();