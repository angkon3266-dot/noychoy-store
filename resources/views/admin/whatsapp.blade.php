@extends('layouts.admin')
@section('title', 'WhatsApp')
@section('heading', 'WhatsApp')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@php
    $badge = fn ($status) => match ($status) {
        'read', 'delivered', 'APPROVED' => 'bg-green-100 text-green-700',
        'sent', 'accepted', 'PENDING', 'IN_APPEAL' => 'bg-amber-100 text-amber-700',
        'failed', 'REJECTED', 'DISABLED', 'PAUSED' => 'bg-red-100 text-red-700',
        default => 'bg-ink-100 text-ink-700',
    };
    $masked = fn ($v) => filled($v) ? Str::mask($v, '•', 4, max(0, strlen($v) - 8)) : null;
@endphp

@section('content')
<div class="max-w-4xl space-y-6">
    <a href="{{ route('admin.settings.hub') }}" class="text-sm text-gold-700 hover:underline">← Settings</a>

    {{-- Connection --}}
    <form action="{{ route('admin.system-config.whatsapp.update') }}" method="POST" class="space-y-6">
        @csrf

        <div class="card p-6">
            <div class="flex items-center justify-between mb-1">
                <h2 class="font-semibold">WhatsApp Cloud API</h2>
                <span class="badge {{ $enabled ? 'bg-green-100 text-green-700' : ($configured ? 'bg-amber-100 text-amber-700' : 'bg-ink-100 text-ink-700') }}">
                    {{ $enabled ? 'Sending' : ($configured ? 'Connected, switched off' : 'Not set up') }}
                </span>
            </div>
            <p class="text-xs text-ink-700/60 mb-4">
                Sends order messages from your WhatsApp Business number through Meta. Meta charges each
                <strong>delivered</strong> message (an order update to a Bangladeshi number ≈ $0.0037, about Tk 0.45);
                customers' replies are free. Find the IDs in
                <a href="https://developers.facebook.com/apps/4370368206511231/whatsapp-business/wa-dev-console/" target="_blank" class="text-gold-700 underline">App Dashboard → WhatsApp → API Setup</a>.
            </p>

            <label class="flex items-center gap-2 text-sm mb-4">
                <input type="checkbox" name="enabled" value="1" @checked($s['enabled'] ?? false)> Send WhatsApp messages
            </label>

            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="label">Phone number ID</label>
                    <input name="phone_number_id" value="{{ old('phone_number_id', $s['phone_number_id'] ?? '') }}" class="input font-mono" inputmode="numeric" placeholder="1234567890123456">
                </div>
                <div>
                    <label class="label">WhatsApp Business Account ID</label>
                    <input name="waba_id" value="{{ old('waba_id', $s['waba_id'] ?? '') }}" class="input font-mono" inputmode="numeric" placeholder="1234567890123456">
                </div>
                <div class="sm:col-span-2">
                    <label class="label">Access token (permanent, from a system user)</label>
                    <input name="access_token" type="password" class="input font-mono" autocomplete="off"
                           placeholder="{{ $masked($s['access_token'] ?? null) ?? 'EAAG…' }}">
                    <p class="text-xs text-ink-700/50 mt-1">
                        Business Settings → Users → System users → Generate token, for this app, with
                        <code>whatsapp_business_messaging</code> and <code>whatsapp_business_management</code>, set to never expire.
                        The 24-hour token on the API Setup page works for a quick test only.
                        @if(filled($s['access_token'] ?? null)) Leave blank to keep the saved one.
                            <label class="inline-flex items-center gap-1 ml-2"><input type="checkbox" name="clear_access_token" value="1"> remove it</label>
                        @endif
                    </p>
                </div>
                <div>
                    <label class="label">App secret (checks the webhook is really Meta)</label>
                    <input name="app_secret" type="password" class="input font-mono" autocomplete="off"
                           placeholder="{{ $masked($s['app_secret'] ?? null) ?? (config('meta.oauth.app_secret') ? 'Using the Meta app secret from .env' : 'App Dashboard → Settings → Basic') }}">
                </div>
                <div>
                    <label class="label">Graph API version</label>
                    <input name="graph_version" value="{{ old('graph_version', $s['graph_version'] ?? '') }}" class="input font-mono" placeholder="{{ config('whatsapp.graph_version') }}">
                </div>
            </div>
        </div>

        {{-- Automatic messages --}}
        <div class="card p-6">
            <h2 class="font-semibold mb-1">Automatic order messages</h2>
            <p class="text-xs text-ink-700/60 mb-4">
                Each goes out once per order, in addition to any SMS. A template has to show
                <span class="badge bg-green-100 text-green-700">APPROVED</span> below before Meta will deliver it.
            </p>
            <div class="space-y-3">
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="send_order_received" value="1" class="mt-0.5" @checked($s['send_order_received'] ?? false)>
                    <span>Order received <span class="block text-xs text-ink-700/55">The moment an order is placed, on the site or in the admin.</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="send_order_shipped" value="1" class="mt-0.5" @checked($s['send_order_shipped'] ?? false)>
                    <span>Order shipped <span class="block text-xs text-ink-700/55">When an order is marked Shipped, with its Steadfast tracking code.</span></span>
                </label>
            </div>

            <h3 class="font-medium text-sm mt-6 mb-2">Templates</h3>
            <div class="space-y-4">
                @foreach($templates as $t)
                    @php $status = $statuses[$t['name']] ?? null; @endphp
                    <div class="rounded-lg border border-ink-100 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-medium">{{ $t['label'] }}</p>
                            @if($statuses === null)
                                <span class="badge bg-ink-100 text-ink-700">{{ $configured ? 'Could not ask Meta' : 'Not connected' }}</span>
                            @else
                                <span class="badge {{ $badge($status) }}">{{ $status ?? 'Not at Meta yet' }}</span>
                            @endif
                        </div>
                        <p class="text-xs text-ink-700/70 mt-2 whitespace-pre-line">{{ $t['body'] }}</p>
                        @if($t['buttons'])
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach($t['buttons'] as $button)
                                    <span class="badge bg-ink-100 text-ink-700">↗ {{ $button }}</span>
                                @endforeach
                            </div>
                        @endif
                        @if($t['previous'] && $statuses !== null && $status !== 'APPROVED' && blank($s['template_names'][$t['key']] ?? null))
                            @php $prevStatus = $statuses[$t['previous']] ?? null; @endphp
                            <p class="text-xs mt-2 {{ $prevStatus === 'APPROVED' ? 'text-ink-700/70' : 'text-red-700' }}">
                                @if($prevStatus === 'APPROVED')
                                    Until Meta approves this version, orders get the earlier one (<code>{{ $t['previous'] }}</code>, without the button). It switches over by itself.
                                @else
                                    The earlier version (<code>{{ $t['previous'] }}</code>) isn't approved either, so this message can't go out yet.
                                @endif
                            </p>
                        @endif
                        <div class="mt-3 max-w-sm">
                            <label class="label">Template name at Meta</label>
                            <input name="template_names[{{ $t['key'] }}]" value="{{ ($s['template_names'][$t['key']] ?? null) }}" class="input font-mono text-xs" placeholder="{{ $t['default_name'] }}">
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="text-[11px] text-ink-700/45 mt-2">Leave the name blank to use the shop's own template. Put a different name only if you made your own in WhatsApp Manager with the same placeholders.</p>
        </div>

        <div class="flex justify-end"><button class="btn-primary">Save WhatsApp settings</button></div>
    </form>

    {{-- Submit templates + test --}}
    <div class="grid sm:grid-cols-2 gap-6">
        <div class="card p-6">
            <h2 class="font-semibold mb-1">Send templates to Meta</h2>
            <p class="text-xs text-ink-700/60 mb-3">Submits the shop's templates above for approval (needs the Business Account ID). Safe to press again.</p>
            <form action="{{ route('admin.system-config.whatsapp.templates') }}" method="POST">
                @csrf
                <button class="btn-outline" @disabled(! $configured)>Submit templates</button>
            </form>
        </div>
        <div class="card p-6">
            <h2 class="font-semibold mb-1">Send a test message</h2>
            <p class="text-xs text-ink-700/60 mb-3">Sends your first <strong>approved</strong> template, filled with sample values (Rahima, order NC-10245 …). It is a real message, so Meta charges it like one (about Tk 0.45).</p>
            <form action="{{ route('admin.system-config.whatsapp.test') }}" method="POST" class="flex gap-2">
                @csrf
                <input name="phone" placeholder="01XXXXXXXXX" class="input" required>
                <button class="btn-outline whitespace-nowrap" @disabled(! $configured)>Send test</button>
            </form>
        </div>
    </div>

    {{-- Webhook --}}
    <div class="card p-6">
        <h2 class="font-semibold mb-1">Webhook — delivery receipts and replies</h2>
        <p class="text-xs text-ink-700/60 mb-3">
            In App Dashboard → WhatsApp → Configuration → Webhook, paste these two values, press
            <strong>Verify and save</strong>, then subscribe to the <code>messages</code> field.
        </p>
        <label class="label">Callback URL</label>
        <input value="{{ $webhookUrl }}" class="input bg-ink-50 font-mono text-xs mb-3" readonly onclick="this.select()">
        <label class="label">Verify token</label>
        <input value="{{ $s['verify_token'] ?? '' }}" class="input bg-ink-50 font-mono text-xs" readonly onclick="this.select()">
    </div>

    {{-- Log --}}
    <div class="card p-6">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold">Messages</h2>
            <p class="text-xs text-ink-700/60">This month: {{ $month['sent'] }} sent · {{ $month['failed'] }} failed · {{ $month['replies'] }} replies</p>
        </div>
        @if($messages->isEmpty())
            <p class="text-sm text-ink-700/60">Nothing sent or received yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-ink-700/60 border-b border-ink-100">
                            <th class="py-2 pr-3">When</th>
                            <th class="py-2 pr-3">Number</th>
                            <th class="py-2 pr-3">Message</th>
                            <th class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($messages as $m)
                            <tr class="border-b border-ink-100 align-top {{ $m->direction === 'in' ? 'bg-gold-100/30' : '' }}">
                                <td class="py-2 pr-3 whitespace-nowrap text-xs text-ink-700/70">{{ $m->created_at?->timezone(config('store.timezone') ?: config('app.timezone'))->format('d M, g:i a') }}</td>
                                <td class="py-2 pr-3 whitespace-nowrap">
                                    <a href="https://wa.me/{{ $m->phone }}" target="_blank" class="text-gold-700 hover:underline font-mono text-xs">{{ $m->phone }}</a>
                                    @if($m->contact_name)<span class="block text-xs text-ink-700/60">{{ $m->contact_name }}</span>@endif
                                    @if($m->order)<a href="{{ route('admin.orders.show', $m->order_id) }}" class="block text-xs text-gold-700 hover:underline">{{ $m->order->order_number }}</a>@endif
                                </td>
                                <td class="py-2 pr-3">
                                    <span class="text-xs text-ink-700/50">{{ $m->direction === 'in' ? 'Customer wrote' : str_replace('_', ' ', $m->kind) }}</span>
                                    <span class="block">{{ Str::limit((string) $m->body, 220) }}</span>
                                    @if($m->error)<span class="block text-xs text-red-700 mt-1">{{ $m->error }}</span>@endif
                                </td>
                                <td class="py-2 whitespace-nowrap">
                                    <span class="badge {{ $badge($m->status) }}">{{ $m->status }}</span>
                                    @if($m->billable === false)<span class="block text-[11px] text-ink-700/50 mt-1">free</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
