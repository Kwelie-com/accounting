(function () {
    if (window.AutoRefresh) return;
    var AR = window.AutoRefresh = { version: '1.1' };

    var MAP = {
        accounts:          { url: 'accounts.php',          sel: '#accounts-table-fragment' },
        vat_rates:         { url: 'vat_rates.php',          sel: '#vat-rates-table-fragment' },
        vat_periods:       { url: 'vat_periods.php',       sel: '#vat-periods-table-fragment' },
        financial_periods: { url: 'financial_periods.php', sel: '#financial-periods-table-fragment' },
        users:             { url: 'users.php',             sel: '#users-table-fragment' },
        roles:             { url: 'roles.php',             sel: '#roles-table-fragment' },
        journal_entries:   { url: 'journal_entries.php',   sel: '#journal-entries-table-fragment' },
        transactions:      { url: 'transactions.php',      sel: '#transactions-table-fragment' },
        themes:             { url: 'theme.php',             sel: '#theme-table-fragment' }
    };

    var inFlight = {}, dirty = {};
    var ENDPOINT = 'change_events.php', since = null, timer = null;
    var ACTIVE_MS = 2000, HIDDEN_MS = 15000, ERR_MS = 12000, BURST_MS = 600;

    function refreshEntity(entity) {
        var m = MAP[entity];
        if (!m) return;
        var target = document.querySelector(m.sel);
        if (!target) return;
        if (inFlight[entity]) { dirty[entity] = true; return; }
        inFlight[entity] = true;
        var url = m.url + (location.search || '');
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.text() : Promise.reject(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var node = doc.querySelector(m.sel);
                if (node && node.innerHTML !== target.innerHTML) target.innerHTML = node.innerHTML;
            })
            .catch(function () { })
            .then(function () {
                inFlight[entity] = false;
                if (dirty[entity]) { dirty[entity] = false; refreshEntity(entity); }
            });
    }
    AR.dispatchRefresh = refreshEntity;

    var hasTable = false;
    for (var e in MAP) {
        if (Object.prototype.hasOwnProperty.call(MAP, e) && document.querySelector(MAP[e].sel)) {
            hasTable = true;
            break;
        }
    }
    if (!hasTable) return;

    function poll() {
        var isBaseline = (since === null);
        var url = ENDPOINT + (isBaseline ? '?baseline=1' : ('?since=' + since));
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
            .then(function (d) {
                if (typeof d.since === 'number') since = d.since;
                if (!isBaseline) {
                    var evs = d.events || [];
                    for (var i = 0; i < evs.length; i++) refreshEntity(evs[i].entity);
                    schedule(evs.length >= 200 ? BURST_MS : ACTIVE_MS);
                } else {
                    schedule(ACTIVE_MS);
                }
            })
            .catch(function () { schedule(ERR_MS); });
    }

    function schedule(delay) {
        if (timer) clearTimeout(timer);
        timer = setTimeout(function () {
            if (document.hidden) { schedule(HIDDEN_MS); return; }
            poll();
        }, delay);
    }

    schedule(ACTIVE_MS);
})();