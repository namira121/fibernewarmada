/* Dimuat PALING AWAL di <head> semua halaman (setelah window.APP_BASE diisi server).
   1) Base path: kalau aplikasi ada di subfolder (mis. https://domain/fiber/), semua alamat yang
      diawali "/" (mis. /api/login, /login) otomatis diberi awalan base path ("/fiber").
      Di root domain APP_BASE kosong, jadi tidak ada yang berubah.
   2) Menambah header X-XSRF-TOKEN otomatis ke fetch non-GET (syarat CSRF Laravel). */
(function () {
    var BASE = String(window.APP_BASE || '').replace(/\/+$/, '');

    /* "/api/x" -> "/fiber/api/x". Biarkan: URL penuh (http..), "//host", relatif, dan yang sudah berawalan base. */
    function withBase(u) {
        if (!BASE || typeof u !== 'string') return u;
        if (u.charAt(0) !== '/' || u.charAt(1) === '/') return u;
        if (u === BASE || u.indexOf(BASE + '/') === 0 || u.indexOf(BASE + '?') === 0) return u;
        return BASE + u;
    }
    window.appUrl = withBase;

    /* ---- fetch ---- */
    var origFetch = window.fetch;

    function token() {
        var m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
        return m ? decodeURIComponent(m[1]) : '';
    }

    window.fetch = function (input, init) {
        init = init || {};
        if (typeof input === 'string') input = withBase(input);
        var method = String(init.method || (input && input.method) || 'GET').toUpperCase();
        if (method !== 'GET' && method !== 'HEAD') {
            var h = new Headers(init.headers || (input && input.headers) || {});
            if (!h.has('X-XSRF-TOKEN')) h.set('X-XSRF-TOKEN', token());
            init.headers = h;
        }
        return origFetch.call(this, input, init);
    };

    /* ---- XMLHttpRequest (dipakai store.js untuk panggilan sinkron) ---- */
    var origOpen = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url) {
        var args = Array.prototype.slice.call(arguments);
        args[1] = withBase(url);
        return origOpen.apply(this, args);
    };

    /* ---- Link statis <a href="/leader/..."> (di dalam blok @verbatim, tidak diproses Blade) ---- */
    if (BASE) {
        var fixLinks = function (root) {
            if (!root || !root.querySelectorAll) return;
            var list = root.querySelectorAll('a[href^="/"]');
            for (var i = 0; i < list.length; i++) {
                var href = list[i].getAttribute('href');
                var fixed = withBase(href);
                if (fixed !== href) list[i].setAttribute('href', fixed);
            }
            if (root.matches && root.matches('a[href^="/"]')) {
                var own = root.getAttribute('href'), ownFixed = withBase(own);
                if (ownFixed !== own) root.setAttribute('href', ownFixed);
            }
        };
        var start = function () {
            fixLinks(document);
            new MutationObserver(function (muts) {
                muts.forEach(function (m) {
                    m.addedNodes.forEach(function (n) { if (n.nodeType === 1) fixLinks(n); });
                });
            }).observe(document.documentElement, { childList: true, subtree: true });
        };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
        else start();
    }
})();
