<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\WhatsAppMessage;
use App\Services\AdminAlerts;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Settings → WhatsApp: the Cloud API connection, which order messages go out
 * automatically, the shop's templates at Meta, and every message sent or
 * received.
 */
class WhatsAppController extends Controller
{
    public function index(WhatsAppService $whatsapp)
    {
        $settings = $whatsapp->settings();

        // The webhook's verify token is made once and kept, so the value
        // pasted into the App Dashboard stays valid.
        if (blank($settings['verify_token'] ?? null)) {
            $settings['verify_token'] = Str::random(32);
            Setting::put('whatsapp', $settings);
        }

        $messages = WhatsAppMessage::with('order:id,order_number')->latest('id')->limit(50)->get();

        // Opening the page reads the replies on it.
        WhatsAppMessage::unreadReplies()->update(['read_at' => now()]);
        AdminAlerts::flush();

        $templates = collect(config('whatsapp.templates'))->map(fn ($t, $key) => [
            'key' => $key,
            'label' => $t['label'],
            'name' => $whatsapp->templateName($key),
            'default_name' => $t['name'],
            'body' => $whatsapp->templateBody($key),
            'buttons' => collect($t['buttons'] ?? [])->pluck('text')->all(),
            'previous' => $t['previous']['name'] ?? null,
        ]);

        $since = store_time(now())->startOfMonth()->utc();

        return view('admin.whatsapp', [
            's' => $settings,
            'configured' => $whatsapp->isConfigured(),
            'enabled' => $whatsapp->isEnabled(),
            'templates' => $templates,
            'statuses' => $whatsapp->templateStatuses(),
            'messages' => $messages,
            'webhookUrl' => route('whatsapp.webhook'),
            'month' => [
                'sent' => WhatsAppMessage::where('direction', 'out')->where('created_at', '>=', $since)->where('status', '!=', 'failed')->count(),
                'failed' => WhatsAppMessage::where('direction', 'out')->where('created_at', '>=', $since)->where('status', 'failed')->count(),
                'replies' => WhatsAppMessage::where('direction', 'in')->where('created_at', '>=', $since)->count(),
            ],
        ]);
    }

    public function update(Request $request, WhatsAppService $whatsapp)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'phone_number_id' => ['nullable', 'regex:/^\d{5,25}$/'],
            'waba_id' => ['nullable', 'regex:/^\d{5,25}$/'],
            'access_token' => ['nullable', 'string', 'max:1000'],
            'app_secret' => ['nullable', 'string', 'max:100'],
            'graph_version' => ['nullable', 'regex:/^v?\d{2}\.\d$/'],
            'send_order_received' => ['nullable', 'boolean'],
            'send_order_shipped' => ['nullable', 'boolean'],
            'template_names' => ['nullable', 'array'],
            'template_names.*' => ['nullable', 'regex:/^[a-z0-9_]{1,120}$/'],
        ], [
            'phone_number_id.regex' => 'The phone number ID is the long number from WhatsApp Manager / API Setup, digits only — not the phone number itself.',
            'waba_id.regex' => 'The WhatsApp Business Account ID is digits only.',
            'graph_version.regex' => 'Write the version like v24.0.',
            'template_names.*.regex' => 'Template names are lower-case letters, digits and underscores.',
        ]);

        $s = $whatsapp->settings();
        foreach (['phone_number_id', 'waba_id', 'graph_version'] as $key) {
            $s[$key] = trim((string) ($data[$key] ?? '')) ?: null;
        }

        // Secrets are shown masked; a blank box keeps the saved one.
        foreach (['access_token', 'app_secret'] as $key) {
            if (filled($data[$key] ?? null)) {
                $s[$key] = trim($data[$key]);
            }
        }
        if ($request->boolean('clear_access_token')) {
            $s['access_token'] = null;
        }

        $s['enabled'] = $request->boolean('enabled');
        $s['send_order_received'] = $request->boolean('send_order_received');
        $s['send_order_shipped'] = $request->boolean('send_order_shipped');
        $s['template_names'] = collect($data['template_names'] ?? [])
            ->only(array_keys(config('whatsapp.templates')))
            ->filter(fn ($v) => filled($v))
            ->all();

        Setting::put('whatsapp', $s);

        return back()->with('success', 'WhatsApp settings saved.');
    }

    public function test(Request $request, WhatsAppService $whatsapp)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        $row = $whatsapp->sendTest($data['phone']);

        return back()->with(
            $row->status === 'failed' ? 'error' : 'success',
            $row->status === 'failed'
                ? 'Test message failed: '.$row->error
                : 'Meta accepted the test message ('.$row->template.'). It shows as Delivered below once the phone receives it (needs the webhook).',
        );
    }

    public function submitTemplates(WhatsAppService $whatsapp)
    {
        $results = $whatsapp->submitTemplates();

        return back()->with('success', 'Templates: '.implode(' · ', $results).' Approval usually takes minutes, sometimes a day.');
    }
}
