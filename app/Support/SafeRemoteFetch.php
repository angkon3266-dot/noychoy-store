<?php

namespace App\Support;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;

/**
 * Download a file from an address somebody typed or pasted (an "image URL"
 * box in the admin, an image_url handed to the API).
 *
 * The server sits inside the host's network, so a plain fetch of whatever was
 * typed could be pointed at things the outside world cannot reach: files on
 * this disk (file://), services on the machine itself (127.0.0.1, Redis, the
 * control panel) or the host's internal addresses. So only http and https are
 * followed, and only to a public address — checked again on every redirect,
 * because a public page can simply redirect to a private one.
 */
class SafeRemoteFetch
{
    /** Redirects followed before giving up. */
    private const MAX_HOPS = 3;

    /** The body of a public http(s) URL, or null when it is refused or fails. */
    public static function get(string $url, int $timeout = 10): ?string
    {
        try {
            for ($hop = 0; $hop <= self::MAX_HOPS; $hop++) {
                $target = static::publicTarget($url);
                if ($target === null) {
                    return null;
                }

                $response = Http::timeout($timeout)
                    ->connectTimeout(min(5, $timeout))
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                    ->withOptions([
                        // Redirects are followed by hand, below, so each one
                        // is checked like the first address was.
                        'allow_redirects' => false,
                        // Connect to the address that was just checked, not to
                        // whatever the name answers with a moment later.
                        'curl' => $target['named'] && defined('CURLOPT_RESOLVE')
                            ? [CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.implode(',', $target['ips'])]]
                            : [],
                    ])
                    ->get($url);

                if ($response->redirect() && $response->header('Location') !== '') {
                    $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));

                    continue;
                }

                return $response->successful() ? $response->body() : null;
            }
        } catch (\Throwable) {
            // Unreachable, too slow, not an address at all: the same "no file".
        }

        return null;
    }

    /**
     * Where a URL really leads — host, port and the addresses the host answers
     * with — or null when it is not http(s) or any one of those addresses is
     * not a public one.
     *
     * @return array{host: string, port: int, ips: array<int, string>, named: bool}|null
     */
    public static function publicTarget(string $url): ?array
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        // The address written out (http://203.0.113.9/…) needs no lookup.
        $named = filter_var($host, FILTER_VALIDATE_IP) === false;

        if (! $named) {
            $ips = [$host];
        } else {
            $v4 = @gethostbynamel($host) ?: [];
            $v6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
            // One family is enough to connect with; IPv4 first, as before.
            $ips = $v4 ?: $v6;

            // A name that answers with a private address on either family is
            // refused outright, whichever family would have been used.
            foreach (array_merge($v4, $v6) as $ip) {
                if (! static::isPublicIp((string) $ip)) {
                    return null;
                }
            }
        }

        if ($ips === [] || array_filter($ips, fn ($ip) => ! static::isPublicIp((string) $ip)) !== []) {
            return null;
        }

        return [
            'host' => $host,
            'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)),
            'ips' => array_values($ips),
            'named' => $named,
        ];
    }

    /**
     * A public internet address: not loopback, private (10/8, 192.168/16,
     * fc00::/7…), link-local (169.254/16, fe80::/10 — where hosts keep their
     * metadata services), carrier NAT, multicast or otherwise reserved.
     */
    public static function isPublicIp(string $ip): bool
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (filter_var($ip, FILTER_VALIDATE_IP, $flags) === false
            || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            // 224.0.0.0 and up is multicast and reserved space.
            return (int) explode('.', $ip)[0] < 224;
        }

        // IPv6: only global unicast (2000::/3). That leaves out multicast and
        // the ranges that carry an IPv4 address inside them (::ffff:…, NAT64),
        // which would otherwise be a way round the IPv4 checks above.
        $first = ord((string) inet_pton($ip)[0]);

        return ($first & 0xE0) === 0x20;
    }
}
