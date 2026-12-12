<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * WhatsApp Cloud API client: sends Meta-approved templates from the shop's
 * WhatsApp Business number, submits the shop's own templates for approval, and
 * applies Meta's webhook (delivery receipts, customer replies).
 *
 * Settings come from the admin (`whatsapp` setting): the phone number ID and
 * WhatsApp Business Account ID from WhatsApp Manager, and a permanent
 * system-user token with whatsapp_business_messaging and
 * whatsapp_business_management.
 *
 * Nothing here throws to its caller: a send that fails is a `failed` row in
 * whatsapp_messages and an error-level log line (production keeps nothing
 * below error).
 */
class WhatsAppService
{
    public function settings(): array
    {
        $s = Setting::get('whatsapp', []);

        return is_array($s) ? $s : [];
    }

    protected function cfg(string $key, $default = null)
    {
        $value = $this->settings()[$key] ?? null;

        return ($value !== null && $value !== '') ? $value : $default;
    }

    public function isConfigured(): bool
    {
        return filled($this->phoneNumberId()) && filled($this->token());
    }

    public function isEnabled(): bool
    {
        return filter_var($this->cfg('enabled', false), FILTER_VALIDATE_BOOL) && $this->isConfigured();
    }

    /** Whether the automatic message for this template key is switched on. */
    public function wants(string $key): bool
    {
        return $this->isEnabled() && filter_var($this->cfg('send_'.$key, false), FILTER_VALIDATE_BOOL);
    }

    protected function phoneNumberId(): ?string { return trim((string) $this->cfg('phone_number_id')) ?: null; }
    protected function wabaId(): ?string { return trim((string) $this->cfg('waba_id')) ?: null; }
    protected function token(): ?string { return trim((string) $this->cfg('access_token')) ?: null; }

    protected function graphVersion(): string
    {
        $v = trim((string) $this->cfg('graph_version', config('whatsapp.graph_version')));

        return str_starts_with($v, 'v') ? $v : 'v'.$v;
    }

    protected function endpoint(string $path): string
    {
        return rtrim(config('whatsapp.graph_url'), '/').'/'.$this->graphVersion().'/'.ltrim($path, '/');
    }

    protected function http()
    {
        return Http::withToken((string) $this->token())
            ->connectTimeout(config('whatsapp.connect_timeout', 5))
            ->timeout(config('whatsapp.timeout', 15))
            ->acceptJson();
    }

    /** The template's name at Meta: the owner's override, else the shop's own. */
    public function templateName(string $key): ?string
    {
        $override = $this->settings()['template_names'][$key] ?? null;

        return filled($override) ? trim($override) : config("whatsapp.templates.{$key}.name");
    }

    /** The body as submitted to Meta, with the store's name in it. */
    public function templateBody(string $key): string
    {
        return str_replace('{store}', store_name(), (string) config("whatsapp.templates.{$key}.body"));
    }

    // ── Sending ─────────────────────────────────────────────────────────────

    /**
     * Send one of the shop's order templates for this order.
     *
     * At most once per order and kind: a queue retry, or an order moved to
     * Shipped, back, and to Shipped again, must not message the customer (and
     * bill the shop) twice. A failed attempt doesn't count, so it can be
     * retried.
     */
    public function sendOrderTemplate(string $key, Order $order): ?WhatsAppMessage
    {
        if (! config("whatsapp.templates.{$key}")) {
            return null;
        }

        $already = WhatsAppMessage::where('order_id', $order->id)
            ->where('kind', $key)->where('status', '!=', 'failed')->exists();
        if ($already) {
            return null;
        }

        $order->loadMissing('items', 'shipment');

        $values = [
            'name' => Str::of((string) $order->customer_name)->trim()->before(' ')->value() ?: 'there',
            'order' => (string) $order->order_number,
            'qty' => (string) $order->total_quantity,
            'total' => number_format((float) $order->total, 0),
            'tracking' => $order->shipment?->tracking_code ?: 'shared by the courier soon',
        ];

        $params = array_map(
            fn ($p) => $values[$p] ?? '-',
            config("whatsapp.templates.{$key}.params", []),
        );

        return $this->sendTemplate((string) $order->customer_phone, $key, $params, $order->id);
    }

    /**
     * Send a template by the shop's key (order_received, …) with its body
     * parameters, in config order.
     */
    public function sendTemplate(string $phone, string $key, array $params, ?int $orderId = null, ?string $kind = null): WhatsAppMessage
    {
        $params = array_map([static::class, 'cleanParam'], $params);
        $body = $this->templateBody($key);
        foreach ($params as $i => $value) {
            $body = str_replace('{{'.($i + 1).'}}', $value, $body);
        }

        $components = $params ? [[
            'type' => 'body',
            'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => $v], $params),
        ]] : [];

        return $this->send($phone, $kind ?? $key, (string) $this->templateName($key), config('whatsapp.language', 'en'), $components, $body, $orderId);
    }

    /**
     * The test button: the first of the shop's templates Meta has approved,
     * filled with its sample values. Meta's hello_world sample only goes out
     * from its public test numbers (#131058), so it can't test a real one.
     * This is a real, billed utility message.
     */
    public function sendTest(string $phone): WhatsAppMessage
    {
        $statuses = $this->templateStatuses();

        $key = collect(array_keys(config('whatsapp.templates')))
            ->first(fn ($k) => $statuses === null || ($statuses[$this->templateName($k)] ?? null) === 'APPROVED');

        if ($key === null) {
            $row = new WhatsAppMessage([
                'direction' => 'out',
                'phone' => wa_phone($phone) ?: substr(preg_replace('/\D/', '', $phone) ?? '', 0, 20),
                'kind' => 'test',
                'body' => 'Test message',
            ]);

            return $this->finish($row, 'failed', 'None of the shop\'s templates is approved yet. Wait for an APPROVED badge, then test again.');
        }

        return $this->sendTemplate($phone, $key, config("whatsapp.templates.{$key}.example", []), null, 'test');
    }

    protected function send(string $phone, string $kind, string $template, string $language, array $components, string $body, ?int $orderId): WhatsAppMessage
    {
        $to = wa_phone($phone);

        $row = new WhatsAppMessage([
            'direction' => 'out',
            'phone' => $to !== '' ? $to : substr(preg_replace('/\D/', '', $phone) ?? '', 0, 20),
            'order_id' => $orderId,
            'kind' => $kind,
            'template' => $template,
            'body' => $body,
        ]);

        if (! $this->isConfigured()) {
            return $this->finish($row, 'failed', 'WhatsApp is not set up (phone number ID or access token missing).');
        }
        if (! preg_match('/^\d{10,15}$/', $to)) {
            return $this->finish($row, 'failed', 'Not a phone number WhatsApp can reach.');
        }

        try {
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'template',
                'template' => array_filter([
                    'name' => $template,
                    'language' => ['code' => $language],
                    'components' => $components ?: null,
                ]),
            ];

            $response = $this->http()->post($this->endpoint($this->phoneNumberId().'/messages'), $payload);
            $data = $response->json() ?? ['raw' => Str::limit($response->body(), 500)];
            $row->response = $data;

            $wamid = $data['messages'][0]['id'] ?? null;
            if ($response->successful() && $wamid) {
                $row->wamid = $wamid;

                return $this->finish($row, 'accepted');
            }

            $error = static::describeError($data, $response->status());
            Log::error('WhatsApp send rejected', [
                'to' => SmsService::maskRecipients($to),
                'kind' => $kind,
                'error' => $error,
            ]);

            return $this->finish($row, 'failed', $error);
        } catch (\Throwable $e) {
            Log::error('WhatsApp send failed', [
                'to' => SmsService::maskRecipients($to),
                'kind' => $kind,
                'error' => $e::class.': '.Str::limit($e->getMessage(), 200),
            ]);

            return $this->finish($row, 'failed', Str::limit($e::class.': '.$e->getMessage(), 300));
        }
    }

    protected function finish(WhatsAppMessage $row, string $status, ?string $error = null): WhatsAppMessage
    {
        $row->status = $status;
        $row->error = $error ? Str::limit($error, 295) : null;

        try {
            $row->save();
        } catch (\Throwable $e) {
            Log::error('WhatsApp log write failed', ['error' => $e::class.' ('.$e->getCode().')']);
        }

        return $row;
    }

    /** Meta refuses parameters with newlines, tabs or 4+ spaces in a row, and empty ones. */
    public static function cleanParam($value): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $v === '' ? '-' : Str::limit($v, 900, '…');
    }

    /** A Graph error in words the owner can act on. */
    public static function describeError(array $data, int $http = 0): string
    {
        $err = $data['error'] ?? null;
        if (! is_array($err)) {
            return 'Meta answered HTTP '.$http.'.';
        }

        $code = (int) ($err['code'] ?? 0);
        $detail = $err['error_data']['details'] ?? $err['error_user_msg'] ?? null;
        $text = trim(($err['message'] ?? 'Error').($detail ? ' — '.$detail : '')).($code ? " (#{$code})" : '');

        $hint = match (true) {
            $code === 190 => ' The access token is invalid or expired: generate a permanent system-user token.',
            $code === 132001 => ' That template does not exist in this language, or is not approved yet.',
            $code === 131030 => ' While the number is a test number, Meta only sends to the numbers added as recipients in the App Dashboard.',
            in_array($code, [131042, 131031], true) => ' Meta stopped sending for this account: check payment method and account status in WhatsApp Manager.',
            $code === 133010 => ' The phone number is not registered with the Cloud API yet.',
            $code === 131058 => ' Meta\'s Hello World sample only goes out from its test numbers.',
            default => '',
        };

        return $text.$hint;
    }

    // ── Templates at Meta ───────────────────────────────────────────────────

    /**
     * Ask Meta to approve the shop's templates. Returns [key => message] for
     * the admin. A template that already exists is reported, not an error.
     */
    public function submitTemplates(): array
    {
        if (! $this->isConfigured() || ! $this->wabaId()) {
            return ['_' => 'Fill in the WhatsApp Business Account ID, phone number ID and access token first.'];
        }

        $out = [];
        foreach (config('whatsapp.templates') as $key => $t) {
            $name = config("whatsapp.templates.{$key}.name");

            try {
                $response = $this->http()->post($this->endpoint($this->wabaId().'/message_templates'), [
                    'name' => $name,
                    'language' => config('whatsapp.language', 'en'),
                    'category' => $t['category'],
                    'components' => [[
                        'type' => 'BODY',
                        'text' => $this->templateBody($key),
                        'example' => ['body_text' => [array_map([static::class, 'cleanParam'], $t['example'])]],
                    ]],
                ]);
                $data = $response->json() ?? [];

                if ($response->successful()) {
                    $out[$key] = "{$name}: submitted — Meta says ".strtolower((string) ($data['status'] ?? 'pending')).'.';
                } elseif (str_contains(strtolower((string) ($data['error']['error_user_msg'] ?? $data['error']['message'] ?? '')), 'already')
                    || (int) ($data['error']['error_subcode'] ?? 0) === 2388024) {
                    $out[$key] = "{$name}: already at Meta.";
                } else {
                    $error = static::describeError($data, $response->status());
                    Log::error('WhatsApp template submit rejected', ['template' => $name, 'error' => $error]);
                    $out[$key] = "{$name}: refused — {$error}";
                }
            } catch (\Throwable $e) {
                Log::error('WhatsApp template submit failed', ['template' => $name, 'error' => $e::class]);
                $out[$key] = "{$name}: could not reach Meta.";
            }
        }

        return $out;
    }

    /**
     * Status of every template on the account: [name => APPROVED|PENDING|
     * REJECTED|…], or null when Meta can't be asked.
     */
    public function templateStatuses(): ?array
    {
        if (! $this->isConfigured() || ! $this->wabaId()) {
            return null;
        }

        try {
            $response = $this->http()->get($this->endpoint($this->wabaId().'/message_templates'), [
                'fields' => 'name,status,language,category',
                'limit' => 200,
            ]);
            if (! $response->successful()) {
                return null;
            }

            return collect($response->json('data', []))
                ->mapWithKeys(fn ($t) => [$t['name'] => $t['status'] ?? '?'])
                ->all();
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Webhook ─────────────────────────────────────────────────────────────

    /** Apply one webhook delivery from Meta (object: whatsapp_business_account). */
    public function handleWebhook(array $payload): void
    {
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }
                $value = (array) ($change['value'] ?? []);

                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $this->applyStatus((array) $status);
                }

                $names = collect($value['contacts'] ?? [])
                    ->mapWithKeys(fn ($c) => [(string) ($c['wa_id'] ?? '') => $c['profile']['name'] ?? null]);

                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $this->storeIncoming((array) $message, $names->get((string) ($message['from'] ?? '')));
                }
            }
        }
    }

    protected function applyStatus(array $s): void
    {
        $wamid = (string) ($s['id'] ?? '');
        $status = (string) ($s['status'] ?? '');
        if ($wamid === '' || $status === '') {
            return;
        }

        $row = WhatsAppMessage::where('wamid', $wamid)->first();
        if (! $row) {
            return; // sent from WhatsApp Manager or another tool, not by the shop
        }

        $updates = [];
        if (isset($s['pricing'])) {
            $updates['pricing_category'] = $s['pricing']['category'] ?? null;
            $updates['billable'] = (bool) ($s['pricing']['billable'] ?? false);
        }

        if ($status === 'failed') {
            $e = $s['errors'][0] ?? [];
            $updates['status'] = 'failed';
            $updates['error'] = Str::limit(trim(($e['title'] ?? $e['message'] ?? 'Failed')
                .(isset($e['error_data']['details']) ? ' — '.$e['error_data']['details'] : '')
                .(isset($e['code']) ? ' (#'.$e['code'].')' : '')), 295);
        } elseif ((WhatsAppMessage::STATUS_RANK[$status] ?? 0) > (WhatsAppMessage::STATUS_RANK[$row->status] ?? 0)) {
            $updates['status'] = $status;
        }

        if ($updates) {
            $row->update($updates);
        }
    }

    protected function storeIncoming(array $m, ?string $name): void
    {
        $wamid = (string) ($m['id'] ?? '');
        if ($wamid === '' || WhatsAppMessage::where('wamid', $wamid)->exists()) {
            return; // Meta redelivers webhooks; keep one row per message
        }

        $from = preg_replace('/\D/', '', (string) ($m['from'] ?? '')) ?? '';
        $type = (string) ($m['type'] ?? 'text');

        $body = match ($type) {
            'text' => $m['text']['body'] ?? '',
            'button' => $m['button']['text'] ?? '',
            'interactive' => $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '[interactive]',
            'image', 'video', 'document' => '['.$type.']'.(isset($m[$type]['caption']) ? ' '.$m[$type]['caption'] : ''),
            default => '['.$type.']',
        };

        $local = bd_phone($from);
        $orderId = $local !== ''
            ? Order::where('customer_phone', $local)->latest('id')->value('id')
            : null;

        WhatsAppMessage::create([
            'direction' => 'in',
            'phone' => substr($from, 0, 20),
            'contact_name' => $name ? Str::limit($name, 115) : null,
            'order_id' => $orderId,
            'kind' => 'reply',
            'body' => Str::limit((string) $body, 4000),
            'wamid' => $wamid,
            'status' => 'received',
        ]);

        AdminAlerts::flush();
    }
}
