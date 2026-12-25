<?php

namespace App\Services;

use App\Http\Controllers\Shop\SitemapController;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Tells Bing (and the engines that share its list: Yandex, Naver, Seznam) which
 * pages are new or changed, instead of waiting for them to come and look.
 * Google does not take part. https://www.indexnow.org/documentation
 *
 * Only addresses already in the public sitemap are sent, and nothing else.
 */
class IndexNow
{
    /** Kept in settings: when the last accepted list went out. */
    public const SENT_AT = 'indexnow_sent_at';

    /**
     * Where the list can be handed in, tried in turn until one takes it. The
     * engines pass lists on to each other, so one is enough. The shared door
     * and Bing's own answered 429 to this server from the first send (24-25
     * Dec 2026) while Yandex took the same list.
     */
    public const DOORS = ['https://api.indexnow.org/indexnow', 'https://yandex.com/indexnow'];

    /**
     * The key that proves the list comes from this site, served at /{key}.txt.
     * Public by design; made from APP_KEY one way, so there is nothing to set
     * up and nothing to lose when the cache is cleared.
     */
    public static function key(): string
    {
        return substr(hash_hmac('sha256', 'indexnow', (string) config('app.key')), 0, 32);
    }

    /**
     * The sitemap's pages changed since a moment (all of them without one).
     *
     * @return list<string>
     */
    public function urls(?Carbon $since = null): array
    {
        $xml = @simplexml_load_string(app(SitemapController::class)->index()->getContent());
        if ($xml === false) {
            return [];
        }

        $urls = [];
        foreach ($xml->url as $entry) {
            $changed = (string) $entry->lastmod;
            if ($since && ($changed === '' || Carbon::parse($changed)->lte($since))) {
                continue;
            }
            $urls[] = (string) $entry->loc;
        }

        return $urls;
    }

    /**
     * The answer of the first engine to take the list, or the last refusal.
     *
     * @param  list<string>  $urls
     */
    public function send(array $urls): Response
    {
        foreach (self::DOORS as $i => $door) {
            try {
                $response = $this->post($door, $urls);
                if (in_array($response->status(), [200, 202], true)) {
                    return $response;
                }
            } catch (\Throwable $e) {
                if ($i === array_key_last(self::DOORS)) {
                    throw $e;
                }
            }
        }

        return $response;
    }

    /** @param  list<string>  $urls */
    private function post(string $door, array $urls): Response
    {
        return Http::timeout(20)->asJson()->post($door, [
            'host' => parse_url(url('/'), PHP_URL_HOST),
            'key' => self::key(),
            'keyLocation' => url('/'.self::key().'.txt'),
            'urlList' => array_slice(array_values($urls), 0, 10000),
        ]);
    }
}
