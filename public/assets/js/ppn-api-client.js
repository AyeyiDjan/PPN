/* ========================================================================
   Private Personal Network - API Client & Cookie-Auth CSRF Protection
   ======================================================================== */

(function () {
    if (typeof window === 'undefined' || typeof window.fetch !== 'function' || window.__ppnFetchWrapped) {
        return;
    }
    window.__ppnFetchWrapped = true;

    const nativeFetch = window.fetch.bind(window);

    function getCookieValue(name) {
        const prefix = name + '=';
        const parts = document.cookie ? document.cookie.split(';') : [];
        for (let i = 0; i < parts.length; i++) {
            const cookie = parts[i].trim();
            if (cookie.indexOf(prefix) === 0) {
                return decodeURIComponent(cookie.slice(prefix.length));
            }
        }
        return '';
    }

    function isSameOriginApiRequest(input) {
        try {
            const rawUrl = typeof input === 'string'
                ? input
                : (input && typeof input.url === 'string' ? input.url : '');
            if (!rawUrl) return false;
            const parsed = new URL(rawUrl, window.location.origin);
            return parsed.origin === window.location.origin && parsed.pathname.indexOf('/api/') === 0;
        } catch (e) {
            return false;
        }
    }

    window.fetch = function (input, init) {
        if (!isSameOriginApiRequest(input)) {
            return nativeFetch(input, init);
        }

        const nextInit = Object.assign({}, init || {});
        if (!nextInit.credentials) {
            nextInit.credentials = 'same-origin';
        }

        const baseHeaders = new Headers(
            nextInit.headers || (input instanceof Request ? input.headers : undefined) || {}
        );

        if (!baseHeaders.has('X-Requested-With')) {
            baseHeaders.set('X-Requested-With', 'XMLHttpRequest');
        }

        const method = String(
            nextInit.method || (input instanceof Request ? input.method : 'GET')
        ).toUpperCase();

        if (method !== 'GET' && method !== 'HEAD' && method !== 'OPTIONS') {
            if (!baseHeaders.has('Authorization') && !baseHeaders.has('X-PPN-CSRF')) {
                const csrfToken = getCookieValue('ppn_csrf_token');
                if (csrfToken) {
                    baseHeaders.set('X-PPN-CSRF', csrfToken);
                }
            }
        }

        nextInit.headers = baseHeaders;
        return nativeFetch(input, nextInit);
    };
})();
