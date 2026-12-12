<?php

namespace App\Http\Controllers;

use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Meta's WhatsApp webhook (object: whatsapp_business_account, field:
 * messages): delivery receipts for what the shop sent, and customers' replies.
 *
 *  GET  — the subscription handshake: Meta echoes back hub.challenge when the
 *         verify token matches the one shown in Settings → WhatsApp.
 *  POST — deliveries, signed with the app secret (X-Hub-Signature-256).
 *
 * Under /webhooks/*, so CSRF and visit tracking skip it.
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request, WhatsAppService $whatsapp)
    {
        $expected = (string) ($whatsapp->settings()['verify_token'] ?? '');
        $token = (string) $request->query('hub_verify_token', '');

        if ($request->query('hub_mode') === 'subscribe' && $expected !== '' && hash_equals($expected, $token)) {
            return response((string) $request->query('hub_challenge', ''), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function handle(Request $request, WhatsAppService $whatsapp)
    {
        $secret = trim((string) ($whatsapp->settings()['app_secret'] ?? '')) ?: config('meta.oauth.app_secret');

        if ($secret) {
            $signature = (string) $request->header('X-Hub-Signature-256');
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

            if ($signature === '' || ! hash_equals($expected, $signature)) {
                Log::error('WhatsApp webhook: bad signature (is the app secret in Settings → WhatsApp the one for this app?)');

                return response('Invalid signature', 403);
            }
        }

        try {
            $whatsapp->handleWebhook((array) $request->json()->all());
        } catch (\Throwable $e) {
            // Still 200: a non-200 makes Meta retry the same delivery for hours,
            // and the failure is already reported.
            report($e);
        }

        return response()->json(['received' => true]);
    }
}
