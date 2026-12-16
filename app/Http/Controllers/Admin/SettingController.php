<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\SmsService;
use App\Services\SteadfastService;
use App\Support\DuplicateOrders;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /** Everything set up once and rarely touched, as cards (2026-12-05). */
    public function hub(Request $request)
    {
        return view('admin.settings-hub', [
            'cards' => \App\Support\AdminNav::settingsCards($request->user()),
        ]);
    }

    public function index(SteadfastService $steadfast, SmsService $sms)
    {
        return view('admin.settings', [
            'general' => [
                'store_name' => store_name(),
                'store_phone' => Setting::get('store_phone', config('store.phone')),
                'store_email' => Setting::get('store_email', config('store.email')),
                'shipping_inside' => Setting::get('shipping_inside', config('store.shipping.inside_dhaka')),
                'shipping_outside' => Setting::get('shipping_outside', config('store.shipping.outside_dhaka')),
                'shipping_zone_picker' => \App\Support\DeliveryZone::enabled(),
                'shipping_flat' => Setting::get(\App\Support\DeliveryZone::FLAT_SETTING),
                'free_shipping_threshold' => free_shipping_threshold(),
                'prevent_duplicate_orders' => DuplicateOrders::enabled(),
            ],
            'integrations' => [
                'steadfast_configured' => $steadfast->isConfigured(),
                'sms_enabled' => $sms->isEnabled(),
            ],
            'mail' => [
                'enabled' => (bool) Setting::get('mail_enabled', false),
                'host' => Setting::get('mail_host', ''),
                'port' => Setting::get('mail_port', '465'),
                'username' => Setting::get('mail_username', ''),
                'has_password' => filled(Setting::get('mail_password')),
                'encryption' => Setting::get('mail_encryption', 'ssl'),
                'from_address' => Setting::get('mail_from_address', ''),
                'from_name' => Setting::get('mail_from_name', store_name()),
            ],
        ]);
    }

    /** Save SMTP email settings (used to send order confirmations & invoices). */
    public function updateMail(Request $request)
    {
        $data = $request->validate([
            'mail_host' => ['nullable', 'string', 'max:160'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:160'],
            'mail_password' => ['nullable', 'string', 'max:200'],
            'mail_encryption' => ['nullable', 'in:ssl,tls,none'],
            'mail_from_address' => ['nullable', 'email', 'max:160'],
            'mail_from_name' => ['nullable', 'string', 'max:120'],
        ]);

        Setting::put('mail_enabled', $request->boolean('mail_enabled'));
        Setting::put('mail_host', $data['mail_host'] ?? null);
        Setting::put('mail_port', $data['mail_port'] ?? 465);
        Setting::put('mail_username', $data['mail_username'] ?? null);
        Setting::put('mail_encryption', $data['mail_encryption'] ?? 'ssl');
        Setting::put('mail_from_address', $data['mail_from_address'] ?? null);
        Setting::put('mail_from_name', $data['mail_from_name'] ?? null);

        // Only overwrite the stored password when a new one is typed in.
        if (filled($data['mail_password'] ?? null)) {
            Setting::put('mail_password', $data['mail_password']);
        }

        return back()->with('success', 'Email (SMTP) settings saved.');
    }

    /** Send a test email to confirm SMTP works. */
    public function testMail(Request $request)
    {
        $data = $request->validate(['test_email' => ['required', 'email']]);

        // Apply the just-saved DB settings to the live mailer for this request.
        app(\App\Services\MailConfigurator::class)->apply();

        try {
            \Illuminate\Support\Facades\Mail::raw(
                'This is a test email from your '.store_name().' store. If you received this, SMTP is working. 🎉',
                fn ($m) => $m->to($data['test_email'])->subject('SMTP test — '.store_name())
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Test failed: '.$e->getMessage());
        }

        return back()->with('success', 'Test email sent to '.$data['test_email'].'. Check the inbox (and spam).');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'store_name' => ['nullable', 'string', 'max:120'],
            'store_phone' => ['nullable', 'string', 'max:40'],
            'store_email' => ['nullable', 'email', 'max:160'],
            'shipping_inside' => ['nullable', 'numeric', 'min:0'],
            'shipping_outside' => ['nullable', 'numeric', 'min:0'],
            'shipping_flat' => ['nullable', 'numeric', 'min:0'],
            'free_shipping_threshold' => ['nullable', 'numeric', 'min:0'],
        ]);

        foreach ($data as $key => $value) {
            Setting::put($key, $value === '' ? null : $value);
        }

        // A checkbox, sent as 0 or 1 by the form's hidden twin. Only this form
        // carries it, so a request without the field leaves the switch alone
        // rather than reading its absence as "off".
        if ($request->has(\App\Support\DeliveryZone::SETTING)) {
            Setting::put(\App\Support\DeliveryZone::SETTING, $request->boolean(\App\Support\DeliveryZone::SETTING));
        }

        if ($request->has(DuplicateOrders::SETTING)) {
            Setting::put(DuplicateOrders::SETTING, $request->boolean(DuplicateOrders::SETTING));
        }

        return back()->with('success', 'Settings saved.');
    }
}
