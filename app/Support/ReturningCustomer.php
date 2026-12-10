<?php

namespace App\Support;

use App\Models\Address;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checkout autofill for a returning customer (owner, 10 Dec 2026: "if any
 * existing customer put their phone number, address are automatically
 * filled").
 *
 * A phone number is not proof of anything: anyone can type anyone's. So the
 * full name and address only come back to a browser that has a claim on the
 * number:
 *  - the signed-in member whose number it is, or
 *  - a browser that once placed an order on that number with details typed
 *    by hand (a long-lived encrypted cookie, KNOWN_COOKIE).
 *
 * Every other browser gets a masked preview ("R•••• K••••, H•••• 1•, …,
 * Mirpur 10") that she can recognise but a stranger cannot read, and a
 * "Deliver here" that keeps the real details on the server: the order is
 * written from the session's copy (SESSION_KEY) and the page never sees them.
 *
 * The lookup is rate limited per address and capped per session, so walking
 * a list of numbers to learn which ones have shopped here is slow and noisy.
 */
class ReturningCustomer
{
    public const SESSION_KEY = 'checkout_saved';

    /** Order numbers placed from a masked preview: their thank-you page drops the name. */
    public const MASKED_ORDERS_KEY = 'masked_orders';

    public const KNOWN_COOKIE = 'nc_known';

    /** Distinct numbers one session may look up. A shopper has one, maybe a second for a gift. */
    public const SESSION_CAP = 3;

    /**
     * The checkout's answer to a phone number, or null when there is nothing
     * to offer (no earlier order, a limit reached).
     *
     * @return array{mode:string,phone:string,name?:string,address?:string,area?:string,inside:bool,nameMasked?:string,addressMasked?:string}|null
     */
    public function lookup(Request $request, string $phone): ?array
    {
        $phone = bd_phone($phone);
        if (! preg_match('/^01[3-9]\d{8}$/', $phone)) {
            return null;
        }

        $session = $request->session();
        $seen = (array) $session->get('checkout_lookups', []);
        if (! in_array($phone, $seen, true)) {
            if (count($seen) >= self::SESSION_CAP) {
                return null;
            }
            // Per address: a carrier NAT holds many shoppers, so this is a
            // ceiling for scripts, not something a person reaches.
            $key = 'returning-lookup:'.$request->ip();
            if (RateLimiter::tooManyAttempts($key, 30)) {
                return null;
            }
            RateLimiter::hit($key, 3600);
            $seen[] = $phone;
            $session->put('checkout_lookups', $seen);
        }

        $saved = $this->find($phone);
        if (! $saved) {
            $session->forget(self::SESSION_KEY);

            return null;
        }

        if ($this->trusted($request, $phone)) {
            $session->forget(self::SESSION_KEY);

            return ['mode' => 'full', 'phone' => $phone] + $saved;
        }

        $session->put(self::SESSION_KEY, ['phone' => $phone] + $saved);

        return [
            'mode' => 'saved',
            'phone' => $phone,
            'nameMasked' => self::mask($saved['name']),
            'addressMasked' => self::maskAddress($saved['address'], $saved['area']),
            'inside' => $saved['inside'],
        ];
    }

    /**
     * The details behind a masked preview, when the form asks to use them for
     * this number. Null when this session was never shown one for it.
     *
     * @return array{name:string,address:string,area:string,inside:bool}|null
     */
    public function savedFor(Request $request, string $phone): ?array
    {
        $saved = $request->session()->get(self::SESSION_KEY);

        if (! is_array($saved) || ($saved['phone'] ?? null) !== bd_phone($phone)) {
            return null;
        }

        return [
            'name' => (string) $saved['name'],
            'address' => (string) $saved['address'],
            'area' => (string) ($saved['area'] ?? ''),
            'inside' => (bool) $saved['inside'],
        ];
    }

    /**
     * The most recent delivery details on a number: its latest order that was
     * not cancelled (the address a parcel last went to, or is going to), then
     * any order at all, then the member's saved address book.
     *
     * @return array{name:string,address:string,area:string,inside:bool}|null
     */
    public function find(string $phone): ?array
    {
        $phone = bd_phone($phone);
        if ($phone === '' || \App\Models\BlockedPhone::blocks($phone)) {
            return null;
        }

        $orders = Order::where('customer_phone', $phone)
            ->where('shipping_address', '!=', '')
            ->latest('id');

        $order = (clone $orders)->where('status', '!=', 'cancelled')->first() ?? $orders->first();

        if ($order) {
            return [
                'name' => (string) $order->customer_name,
                'address' => trim((string) $order->shipping_address),
                'area' => trim((string) $order->area),
                'inside' => (bool) $order->is_inside_dhaka,
            ];
        }

        $customer = Customer::where('phone', $phone)->first();
        $address = $customer
            ? Address::where('customer_id', $customer->id)->orderByDesc('is_default')->latest('id')->first()
            : null;

        if ($address && trim((string) $address->address) !== '') {
            return [
                'name' => (string) ($address->name ?: $customer->name),
                'address' => trim((string) $address->address),
                'area' => trim((string) $address->area),
                'inside' => (bool) $address->is_inside_dhaka,
            ];
        }

        return null;
    }

    /** Does this browser have a claim on the number? See the class comment. */
    public function trusted(Request $request, string $phone): bool
    {
        $phone = bd_phone($phone);
        $member = auth('customer')->user();

        if ($member && bd_phone($member->phone) === $phone) {
            return true;
        }

        return in_array(self::fingerprint($phone), $this->knownFingerprints($request), true);
    }

    /**
     * Remember that this browser ordered on this number with details typed by
     * hand. Called after an order that did not come from a masked preview —
     * ordering from one proves nothing about the number, so it never earns
     * the full details.
     */
    public function rememberDevice(Request $request, string $phone): void
    {
        $known = array_values(array_unique(array_merge(
            [self::fingerprint($phone)],
            $this->knownFingerprints($request),
        )));

        // A year, and a handful of numbers: her own and the ones she sends gifts on.
        Cookie::queue(self::KNOWN_COOKIE, implode('.', array_slice($known, 0, 5)), 60 * 24 * 365);
    }

    protected function knownFingerprints(Request $request): array
    {
        return array_filter(explode('.', (string) $request->cookie(self::KNOWN_COOKIE, '')));
    }

    /** Short keyed hash, so the cookie never carries the numbers themselves. */
    protected static function fingerprint(string $phone): string
    {
        return substr(hash_hmac('sha256', bd_phone($phone), (string) config('app.key')), 0, 20);
    }

    /**
     * Every letter and digit after the first of each word becomes a dot:
     * "Rahima Khatun" → "R••••• K•••••". Enough for her to recognise, not
     * enough for anyone else to read.
     */
    public static function mask(string $text): string
    {
        return (string) preg_replace_callback('/[\p{L}\p{M}\p{N}]+/u', function ($m) {
            $word = $m[0];
            $len = mb_strlen($word);

            return mb_substr($word, 0, 1).str_repeat('•', min(max($len - 1, 0), 8));
        }, trim($text));
    }

    /**
     * The address masked word by word, except its last comma-separated part
     * when that is short — in practice the area or thana ("Mirpur 10"),
     * which is what makes the preview recognisable and says little on its
     * own. The order's own area is added when the address does not name it.
     */
    public static function maskAddress(string $address, string $area = ''): string
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,\n]+/', $address)), 'strlen'));
        $plain = null;

        if (count($parts) > 1 && mb_strlen(end($parts)) <= 24) {
            $plain = array_pop($parts);
        }

        $out = array_map(fn ($p) => self::mask($p), $parts);
        if ($plain !== null) {
            $out[] = $plain;
        }
        if ($area !== '' && mb_stripos($address, $area) === false) {
            $out[] = $area;
        }

        return implode(', ', $out);
    }
}
