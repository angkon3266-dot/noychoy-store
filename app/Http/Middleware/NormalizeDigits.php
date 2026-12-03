<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bangla (০–৯) and Arabic-Indic digits → 0–9 in the fields that hold numbers
 * a shopper types: phone numbers, order numbers, one-time codes.
 *
 * A phone with a Bangla keyboard types "০১৭১২৩৪৫৬৭৮". That is a perfectly
 * good number, but every check in the shop reads ASCII digits, so checkout
 * answered "please check the highlighted field" and the lead capture never
 * saved the number for a follow-up call (found 4 Dec 2026). Converting at the
 * door fixes checkout, the lead, order tracking, sign-in codes and the rest
 * at once, without each form having to remember.
 *
 * Addresses, names and notes are left exactly as typed.
 */
class NormalizeDigits
{
    /** Input keys holding a number to convert (matched anywhere in the key). */
    protected const KEYS = '/phone|mobile|otp|order_number|^code$|^number$|whatsapp/i';

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || $request->query->count()) {
            foreach ([$request->request, $request->query] as $bag) {
                foreach ($bag->all() as $key => $value) {
                    if (is_string($value) && preg_match(self::KEYS, (string) $key) && ($ascii = ascii_digits($value)) !== $value) {
                        $bag->set($key, $ascii);
                    }
                }
            }
            if ($request->isJson()) {
                $json = $request->json();
                foreach ($json->all() as $key => $value) {
                    if (is_string($value) && preg_match(self::KEYS, (string) $key)) {
                        $json->set($key, ascii_digits($value));
                    }
                }
            }
        }

        return $next($request);
    }
}
