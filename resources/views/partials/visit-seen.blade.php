{{-- A real browser says so, once (VisitSeenController). Until it does, its
     pageviews are held rather than counted and Meta's landing events wait;
     scrapers and scanners, which run no script and keep no cookies, never
     report and are never counted. Once the cookie is back it stays silent. --}}
<script>
    (function () {
        try {
            if (/(?:^|;\s*){{ \App\Models\Visit::SEEN_COOKIE }}=/.test(document.cookie) || !window.fetch) return;
            var send = function () {
                var token = document.querySelector('meta[name="csrf-token"]');
                fetch({!! \Illuminate\Support\Js::from(route('visit.seen', [], false)) !!}, {
                    method: 'POST', credentials: 'same-origin', keepalive: true,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.content : '' },
                }).catch(function () {});
            };
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', send, { once: true });
            else send();
        } catch (e) {}
    })();
</script>
