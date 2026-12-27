@extends('layouts.admin')
@section('title', 'Integrations')
@section('heading', 'Integrations')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@section('content')
<div class="max-w-4xl space-y-6">
    <a href="{{ route('admin.system-config.index') }}" class="text-sm text-gold-700 hover:underline">← System Configuration</a>
    <form action="{{ route('admin.system-config.integrations.update') }}" method="POST" class="space-y-6">
        @csrf

        {{-- Steadfast --}}
        <div class="card p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold">Steadfast Courier</h2>
                <span class="badge {{ $steadfastOk ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700' }}">{{ $steadfastOk ? 'Connected' : 'Not configured' }}</span>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><label class="label">Base URL</label><input name="steadfast_base_url" value="{{ $int['steadfast_base_url'] ?? config('steadfast.base_url') }}" class="input"></div>
                <div><label class="label">API Key</label><input name="steadfast_api_key" value="{{ $int['steadfast_api_key'] ?? '' }}" class="input" autocomplete="off"></div>
                <div><label class="label">Secret Key</label><input name="steadfast_secret_key" value="{{ $int['steadfast_secret_key'] ?? '' }}" class="input" autocomplete="off"></div>
                <div><label class="label">Webhook secret (optional)</label><input name="steadfast_webhook_secret" value="{{ $int['steadfast_webhook_secret'] ?? '' }}" class="input" placeholder="A token to secure the webhook"></div>
            </div>
            <div class="mt-4 rounded-lg bg-gold-100/60 p-4 text-sm">
                <p class="font-medium"><x-admin.icon name="link" /> Live tracking webhook</p>
                <p class="text-ink-700/70 mt-1">Add this URL at <a href="https://steadfast.com.bd/user/webhook/add" target="_blank" class="text-gold-700 underline">steadfast.com.bd/user/webhook/add</a> so delivery status updates automatically on the tracking page:</p>
                <code class="mt-2 block break-all rounded bg-white border border-ink-100 px-3 py-2 text-xs">{{ $webhookUrl }}@if($int['steadfast_webhook_secret'] ?? false)?token={{ $int['steadfast_webhook_secret'] }}@endif</code>
            </div>
        </div>

        {{-- BDCourier — COD fraud check --}}
        <div class="card p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold">BDCourier — COD risk check</h2>
                <span class="badge {{ $bdCourierOk ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700' }}">{{ $bdCourierOk ? 'Connected' : 'Not configured' }}</span>
            </div>
            <p class="text-xs text-ink-700/60 mb-4">
                Looks a customer's phone number up across every major Bangladeshi courier to show how
                many parcels they have accepted versus refused. Each check uses your plan quota, and
                the result is then kept for {{ \App\Services\BdCourierService::FRESH_HOURS }} hours per
                number — so pressing <strong>Check courier history</strong> again inside that window
                costs nothing.
            </p>
            <label class="flex items-center gap-2 text-sm mb-3">
                <input type="checkbox" name="bdcourier_enabled" value="1" @checked($int['bdcourier_enabled'] ?? false)>
                Enable BDCourier lookups
            </label>
            <label class="flex items-start gap-2 text-sm mb-1">
                <input type="checkbox" name="bdcourier_auto_check" value="1" class="mt-0.5" @checked($int['bdcourier_auto_check'] ?? false)>
                <span>
                    Check a new order automatically
                    <span class="block text-xs text-ink-700/55 mt-0.5">
                        When an order comes in from a number that has never ordered here, look it up
                        straight away so the risk is on the order page before you open it. A
                        <strong>repeat buyer is skipped</strong> — their earlier history is shown
                        instead, so no credit is spent on someone you already have a record for.
                    </span>
                </span>
            </label>
            <p class="text-[11px] text-ink-700/45 mb-4">
                With this on, a first order from a new customer costs one credit. Nothing else changes:
                orders already on the list are still checked by hand.
            </p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><label class="label">Base URL</label><input name="bdcourier_base_url" value="{{ $int['bdcourier_base_url'] ?? 'https://api.bdcourier.com' }}" class="input"></div>
                <div class="sm:col-span-2"><label class="label">API Key</label><input name="bdcourier_api_key" value="{{ $int['bdcourier_api_key'] ?? '' }}" class="input" autocomplete="off" placeholder="Sent as: Authorization: Bearer …"></div>
                <div>
                    <label class="label">“Safe” at or above (%)</label>
                    <input name="bdcourier_safe_threshold" type="number" step="0.1" min="0" max="100"
                           value="{{ $int['bdcourier_safe_threshold'] ?? 80 }}" class="input">
                </div>
                <div>
                    <label class="label">“Warning” at or above (%)</label>
                    <input name="bdcourier_warning_threshold" type="number" step="0.1" min="0" max="100"
                           value="{{ $int['bdcourier_warning_threshold'] ?? 50 }}" class="input">
                    <p class="text-[11px] text-ink-700/50 mt-1">Below this counts as Risky.</p>
                </div>
            </div>
        </div>

        {{-- KhudeBarta SMS --}}
        <div class="card p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-semibold">KhudeBarta SMS</h2>
                <span class="badge {{ $smsOk ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700' }}">{{ $smsOk ? 'Enabled' : 'Disabled' }}</span>
            </div>
            <label class="flex items-center gap-2 text-sm mb-4"><input type="checkbox" name="sms_enabled" value="1" @checked($int['sms_enabled'] ?? false)> Enable SMS sending</label>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><label class="label">Base URL</label><input name="sms_base_url" value="{{ $int['sms_base_url'] ?? config('sms.base_url') }}" class="input" placeholder="http://118.67.213.114:3775">
                    <p class="text-xs text-ink-700/50 mt-1">Host &amp; port only — do <strong>not</strong> add <code>/sendtext</code> (it is appended automatically). ⚠️ KhudeBarta whitelists by IP: this server's outbound IP must be authorised in your KhudeBarta panel, otherwise sending returns “Org Client Not Found”.</p>
                </div>
                <div><label class="label">API Key</label><input name="sms_api_key" value="{{ $int['sms_api_key'] ?? '' }}" class="input" autocomplete="off"></div>
                <div><label class="label">Secret Key</label><input name="sms_secret_key" value="{{ $int['sms_secret_key'] ?? '' }}" class="input" autocomplete="off"></div>
                <div><label class="label">Sender ID (callerID) — required</label><input name="sms_caller_id" value="{{ $int['sms_caller_id'] ?? '' }}" class="input" placeholder="YourStore_Com">
                    <p class="text-xs text-ink-700/50 mt-1">KhudeBarta <strong>requires a sender ID</strong>. Use your masking name (e.g. <code>YourStore_Com</code>) or, for non-masking, the numeric sender ID KhudeBarta assigned you. It cannot be blank.</p>
                </div>
                @if($smsOk)<div class="flex items-end text-sm text-ink-700/60">Balance: <strong class="ml-1">{{ $smsBalance['statusInfo']['availablebalance'] ?? ($smsBalance['availablebalance'] ?? 'n/a') }}</strong></div>@endif
            </div>
        </div>

        {{-- Google login --}}
        <div class="card p-6">
            <div class="flex items-center justify-between mb-1">
                <h2 class="font-semibold">Google login</h2>
                <span class="badge {{ $googleOk ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-600' }}">{{ $googleOk ? 'Connected' : 'Not set up' }}</span>
            </div>
            <p class="text-xs text-ink-700/60 mb-4">Lets customers sign in with Google. Create an OAuth client at <a href="https://console.cloud.google.com/apis/credentials" target="_blank" class="text-gold-700 underline">Google Cloud Console</a> → Credentials → "OAuth client ID" (Web application), then paste the keys here.</p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="label">Client ID</label><input name="google_client_id" value="{{ $int['google_client_id'] ?? '' }}" class="input" placeholder="xxxxx.apps.googleusercontent.com"></div>
                <div><label class="label">Client secret</label><input name="google_client_secret" value="{{ $int['google_client_secret'] ?? '' }}" class="input" placeholder="GOCSPX-…"></div>
            </div>
            <div class="mt-3">
                <label class="label">Authorised redirect URI (paste this into Google Console)</label>
                <input value="{{ $googleRedirect }}" class="input bg-ink-50 font-mono text-xs" readonly onclick="this.select()">
            </div>
            <p class="text-xs text-ink-700/50 mt-2">After saving, the "Continue with Google" button appears automatically on the login &amp; register pages.</p>
        </div>

        {{-- SMS templates --}}
        <div class="card p-6">
            <h2 class="font-semibold mb-1">SMS templates</h2>
            <p class="text-xs text-ink-700/60 mb-4">Placeholders: <code>&#123;name&#125;</code> <code>&#123;store&#125;</code> <code>&#123;order&#125;</code> <code>&#123;qty&#125;</code> <code>&#123;total&#125;</code> <code>&#123;items&#125;</code> <code>&#123;tracking&#125;</code>. Order-placed sends automatically at checkout; delivered/cancelled can fire from the Steadfast webhook or when you change status.</p>
            <div class="space-y-4">
                @foreach($templateLabels as $key => $label)
                    <div>
                        <label class="label">{{ $label }}</label>
                        <textarea name="templates[{{ $key }}]" rows="2" class="input">{{ $templates[$key] }}</textarea>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- WhatsApp opening message --}}
        <div class="card p-6">
            <h2 class="font-semibold mb-1">WhatsApp message</h2>
            <p class="text-xs text-ink-700/60 mb-4">
                Pre-filled when you tap the WhatsApp button on an order — you can still edit it in WhatsApp before sending.
                Automatic WhatsApp messages (order received, shipped) are set up in
                <a href="{{ route('admin.system-config.whatsapp') }}" class="text-gold-700 underline">Settings → WhatsApp</a>.
                Placeholders: <code>&#123;name&#125;</code> <code>&#123;store&#125;</code> <code>&#123;order_number&#125;</code> <code>&#123;total&#125;</code>.
            </p>
            <textarea name="whatsapp_order_template" rows="2" class="input"
                      placeholder="Hello {name}, this is {store} regarding your order {order_number}.">{{ \App\Models\Setting::get('whatsapp_order_template') }}</textarea>

            <h2 class="font-semibold mb-1 mt-6">WhatsApp message — abandoned carts</h2>
            <p class="text-xs text-ink-700/60 mb-4">
                Pre-filled when you tap WhatsApp on an abandoned cart. <code>&#123;link&#125;</code> is the signed link that
                puts her exact cart back on her phone — leave it out and it is appended anyway, because without it the
                message has nothing to click.
                Placeholders: <code>&#123;name&#125;</code> <code>&#123;store&#125;</code> <code>&#123;items&#125;</code>
                <code>&#123;qty&#125;</code> <code>&#123;total&#125;</code> <code>&#123;link&#125;</code>.
            </p>
            <textarea name="whatsapp_abandoned_template" rows="3" class="input"
                      placeholder="{{ \App\Support\AbandonedCartOutreach::WHATSAPP_DEFAULT }}">{{ \App\Models\Setting::get('whatsapp_abandoned_template') }}</textarea>
        </div>

        <div class="flex justify-end"><button class="btn-primary">Save integrations</button></div>
    </form>

    {{-- Test SMS --}}
    <div class="card p-6">
        <h2 class="font-semibold mb-3">Send a test SMS</h2>
        <form action="{{ route('admin.system-config.integrations.test-sms') }}" method="POST" class="flex gap-2 max-w-md">
            @csrf
            <input name="phone" placeholder="01XXXXXXXXX" class="input" required>
            <button class="btn-outline whitespace-nowrap">Send test</button>
        </form>
    </div>

    {{-- Meta product catalog feed --}}
    <div class="card p-6">
        <h2 class="font-semibold mb-1">Meta product catalog feed</h2>
        <p class="text-xs text-ink-700/60 mb-3">In <strong>Meta Commerce Manager → Catalog → Data sources → Add items → Scheduled feed</strong>, paste this URL and set it to refresh daily. Use <code>custom_label_0</code> (your category) to build product sets for category ad campaigns.</p>
        <code class="block break-all rounded bg-white border border-ink-100 px-3 py-2 text-xs">{{ route('feed.meta') }}</code>
        <p class="text-xs text-ink-700/50 mt-2">Per-category feed: append <code>?category=slug</code> (e.g. <code>{{ route('feed.meta') }}?category=rings</code>).</p>
    </div>

    {{-- Google Shopping feed --}}
    <div class="card p-6">
        <h2 class="font-semibold mb-1">Google Shopping feed</h2>
        <p class="text-xs text-ink-700/60 mb-3">In <strong>Google Merchant Center → Data sources → Add product source → Add products from a file</strong>, paste this URL and set it to fetch daily. Pick the file option, not the API one — this feed needs no Google Cloud project or service account.</p>
        <code class="block break-all rounded bg-white border border-ink-100 px-3 py-2 text-xs">{{ route('feed.google') }}</code>
        <p class="text-xs text-ink-700/50 mt-2">Per-category feed: append <code>?category=slug</code>. The shipping figure comes from your inside-Dhaka delivery charge, so Merchant Center must be set to the same rate or Google flags the mismatch.</p>
    </div>
</div>
@endsection
