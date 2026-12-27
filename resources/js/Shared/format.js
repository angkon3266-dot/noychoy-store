// Client-side money formatting — mirrors app/helpers.php money():
// currency symbol + number_format($amount, 0).
export function money(amount, symbol = '৳') {
    return symbol + Math.round(Number(amount) || 0).toLocaleString('en-US');
}

export function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function cookie(name) {
    const m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : null;
}

/**
 * A JSON request sent exactly the way Inertia sends its own: XMLHttpRequest,
 * with the token read from the XSRF-TOKEN cookie at the moment of sending.
 *
 * It used to be fetch() carrying the page's <meta name="csrf-token">. In
 * Facebook's in-app browser the two were seen to disagree (session recording
 * 3290, 15 Dec 2026): the mini-cart, fetched, said "Your bag (0)" on a
 * checkout holding an item, and three seconds later Inertia's own request for
 * the checkout found the item still there. The checkout's lead save, also
 * fetched, found the same empty cart and stored nothing. Sending these the
 * way Inertia sends its own keeps them on whatever session Inertia is on.
 *
 * Same contract as before: resolves to the parsed JSON, throws Error(status)
 * on any non-2xx (callers rely on that to retry), and on a network failure.
 */
export function fetchJson(url, options = {}) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open((options.method || 'GET').toUpperCase(), url, true);

        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        // The cookie is the session's live token; the meta tag is the token of
        // whichever session rendered the page, which may not be this one. Only
        // without the cookie (cookies refused) is the meta tag the best there is.
        // Never both: Laravel checks X-CSRF-TOKEN first, so a stale one would
        // fail the request even beside a good X-XSRF-TOKEN.
        const xsrf = cookie('XSRF-TOKEN');
        if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;
        else headers['X-CSRF-TOKEN'] = csrf();

        Object.entries({ ...headers, ...(options.headers || {}) }).forEach(([k, v]) => {
            // FormData sets its own multipart boundary.
            if (k.toLowerCase() === 'content-type' && options.body instanceof FormData) return;
            xhr.setRequestHeader(k, String(v));
        });

        xhr.onload = () => {
            if (xhr.status < 200 || xhr.status >= 300) {
                // The answer's own words, for callers that show them (a 422's
                // field messages): error.body, null when it was not JSON.
                const error = new Error(String(xhr.status));
                error.status = xhr.status;
                try { error.body = JSON.parse(xhr.responseText); } catch (e) { error.body = null; }
                reject(error);
                return;
            }
            try {
                resolve(xhr.responseText ? JSON.parse(xhr.responseText) : null);
            } catch (e) {
                reject(e);
            }
        };
        xhr.onerror = () => reject(new Error('network'));
        xhr.onabort = () => reject(new Error('aborted'));
        if (options.signal) {
            if (options.signal.aborted) { xhr.abort(); return; }
            options.signal.addEventListener('abort', () => xhr.abort());
        }

        xhr.send(options.body ?? null);
    });
}

// One id shared by the browser Pixel and the server CAPI call, so Meta collapses
// the pair into a single event instead of counting it twice.
export function newEventId(name) {
    const rand = (self.crypto && crypto.randomUUID)
        ? crypto.randomUUID()
        : (Date.now() + '-' + Math.random().toString(16).slice(2));

    return name + '.' + rand;
}
