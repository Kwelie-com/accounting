(function () {
    'use strict';
    if (window.__kwelieSessionGuard) return;
    window.__kwelieSessionGuard = true;

    var LOGIN = 'login.php';
    var redirecting = false;

    function redirectToLogin() {
        if (redirecting) return;
        var path = window.location.pathname || '';
        if (path.replace(/^\//, '').split('/').pop() === 'login.php') return;
        redirecting = true;
        var here = window.location.pathname + window.location.search;
        try { sessionStorage.setItem('kwelie_return_to', here); } catch (e) { }
        window.location.href = LOGIN + '?return_to=' + encodeURIComponent(here);
    }

    var origFetch = window.fetch;
    if (typeof origFetch === 'function') {
        window.fetch = function (input, init) {
            init = init || {};
            var h = new Headers(init.headers || (typeof input === 'object' && input && input.headers) || {});
            if (!h.has('X-Requested-With')) h.set('X-Requested-With', 'XMLHttpRequest');
            init.headers = h;
            return origFetch.call(window, input, init).then(function (resp) {
                if (resp && resp.status === 401) {
                    try {
                        resp.clone().json().then(function (j) {
                            if (j && j.unauthorized === true) redirectToLogin();
                        })['catch'](function () { });
                    } catch (e) { }
                }
                return resp;
            });
        };
    }

    function wireHtmx() {
        if (!window.htmx || typeof window.htmx.on !== 'function') return;
        window.htmx.on('htmx:responseError', function (evt) {
            var xhr = evt && evt.detail && evt.detail.xhr;
            if (!xhr || xhr.status !== 401) return;
            redirectToLogin();
        });
    }
    if (window.htmx) { wireHtmx(); }
    else { window.addEventListener('DOMContentLoaded', wireHtmx); }

    (function pageScroll() {
        try { if ('scrollRestoration' in history) history.scrollRestoration = 'manual'; } catch (e) {}
        var key = 'kwelie_scroll_' + location.pathname + location.search;
        var saving = false;
        window.addEventListener('scroll', function () {
            if (saving) return;
            saving = true;
            requestAnimationFrame(function () {
                saving = false;
                try { sessionStorage.setItem(key, String(window.scrollY)); } catch (e) { }
            });
        }, { passive: true });
        function restore() {
            var y = null;
            try { y = sessionStorage.getItem(key); } catch (e) {}
            if (y === null) return;
            y = parseInt(y, 10);
            if (isNaN(y) || y < 0) return;
            window.scrollTo(0, y);
        }
        function schedule() { requestAnimationFrame(function () { requestAnimationFrame(restore); }); }
        if (document.readyState === 'loading') {
            window.addEventListener('DOMContentLoaded', schedule);
        } else {
            schedule();
        }
    })();
})();