@extends('layouts.admin')
@section('title', 'Settings')
@section('heading', 'Settings')

@section('content')
@if(session('success'))<div class="mb-4 rounded-md bg-green-50 border border-green-200 text-green-800 px-4 py-2.5 text-sm">{{ session('success') }}</div>@endif
@if(session('error'))<div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 text-sm">{{ session('error') }}</div>@endif
@if($errors->any())<div class="mb-4 rounded-md bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 text-sm">{{ $errors->first() }}</div>@endif

<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 card p-6">
        <h2 class="font-semibold mb-4">Store settings</h2>
        <form action="{{ route('admin.settings.update') }}" method="POST" class="space-y-4">
            @csrf
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="label">Store name</label><input name="store_name" value="{{ $general['store_name'] }}" class="input"></div>
                <div><label class="label">Store phone</label><input name="store_phone" value="{{ $general['store_phone'] }}" class="input"></div>
            </div>
            <div><label class="label">Store email</label><input name="store_email" type="email" value="{{ $general['store_email'] }}" class="input"></div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="label">Shipping inside Dhaka (৳)</label><input name="shipping_inside" type="number" value="{{ $general['shipping_inside'] }}" class="input"></div>
                <div><label class="label">Shipping outside Dhaka (৳)</label><input name="shipping_outside" type="number" value="{{ $general['shipping_outside'] }}" class="input"></div>
            </div>
            <div class="rounded-md border border-ink-100 p-4 space-y-3">
                {{-- The hidden twin sends 0 when the box is unticked. --}}
                <input type="hidden" name="shipping_zone_picker" value="0">
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="shipping_zone_picker" value="1" class="mt-0.5" @checked($general['shipping_zone_picker'])>
                    <span>
                        <strong>Show the delivery zone at checkout</strong>
                        <span class="block text-xs text-ink-700/60 mt-0.5">On: the customer picks Inside / Outside Dhaka and pays that rate. Off: the picker is hidden and the delivery charge below is simply added to every order.</span>
                    </span>
                </label>
                <div>
                    <label class="label">Delivery charge when the zone is hidden (৳)</label>
                    <input name="shipping_flat" type="number" min="0" step="1" value="{{ $general['shipping_flat'] }}" class="input" placeholder="Blank = the inside-Dhaka rate">
                </div>
            </div>
            <div>
                <label class="label">Free delivery over (৳)</label>
                <input name="free_shipping_threshold" type="number" min="0" step="1" value="{{ $general['free_shipping_threshold'] }}" class="input" placeholder="Leave blank to charge delivery on every order">
                <p class="text-xs text-ink-700/50 mt-1">
                    Carts at or above this subtotal ship free. <strong>Leave it blank to switch the promise off</strong> — this is a margin decision, so nothing is assumed for you.
                    Whatever you set here is what the checkout charges <em>and</em> what the announcement bar advertises: write
                    <code class="px-1 rounded bg-ink-100">{free_delivery}</code> in an
                    <a href="{{ route('admin.appearance') }}" class="text-gold-700 underline">Appearance → Announcement top bar</a>
                    message and it prints the live amount — or disappears entirely while the promise is off, so the bar can never advertise something the checkout will not honour.
                </p>
            </div>
            <div class="rounded-md border border-ink-100 p-4">
                {{-- The hidden twin sends 0 when the box is unticked. --}}
                <input type="hidden" name="prevent_duplicate_orders" value="0">
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="prevent_duplicate_orders" value="1" class="mt-0.5" @checked($general['prevent_duplicate_orders'])>
                    <span>
                        <strong>Stop duplicate orders</strong>
                        <span class="block text-xs text-ink-700/50 mt-1">
                            Pressing <strong>Buy now</strong> twice — a double tap, or Back from the checkout and Buy now again — still sends <em>one</em> piece to the checkout, not two.
                            Pressing <strong>Place order</strong> twice makes one order, and the same pieces ordered again on the same phone number within {{ \App\Support\DuplicateOrders::WINDOW_MINUTES }} minutes are not taken a second time: the customer is told the order is already placed.
                            <strong>Add to cart</strong> still adds a piece on every press.
                        </span>
                    </span>
                </label>
            </div>
            <button class="btn-primary">Save settings</button>
        </form>
    </div>

    <div class="card p-6 h-fit">
        <h2 class="font-semibold mb-4">Integrations</h2>
        <ul class="space-y-3 text-sm">
            <li class="flex items-center justify-between">
                <span>Steadfast Courier</span>
                <span class="badge {{ $integrations['steadfast_configured'] ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700' }}">{{ $integrations['steadfast_configured'] ? 'Configured' : 'Not set' }}</span>
            </li>
            <li class="flex items-center justify-between">
                <span>KhudeBarta SMS</span>
                <span class="badge {{ $integrations['sms_enabled'] ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700' }}">{{ $integrations['sms_enabled'] ? 'Enabled' : 'Disabled' }}</span>
            </li>
        </ul>
        <p class="text-xs text-ink-700/50 mt-4">API keys for Steadfast &amp; SMS are configured in the server <code>.env</code> file for security.</p>
    </div>
</div>

{{-- Email (SMTP) — sends order confirmations & invoices --}}
<div class="card p-6 mt-6 max-w-3xl">
    <div class="flex items-center justify-between mb-1">
        <h2 class="font-semibold">Email (SMTP)</h2>
        <span class="badge {{ $mail['enabled'] && $mail['host'] ? 'bg-green-100 text-green-700' : 'bg-ink-100 text-ink-700' }}">{{ $mail['enabled'] && $mail['host'] ? 'Active' : 'Off' }}</span>
    </div>
    <p class="text-xs text-ink-700/60 mb-4">Used to email customers their <strong>order confirmation &amp; invoice</strong> when they provide an email. Create a mailbox in cPanel (e.g. <code>orders@noychoy.com</code>) and enter its SMTP details below.</p>

    <form action="{{ route('admin.settings.mail') }}" method="POST" class="space-y-4">
        @csrf
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="mail_enabled" value="1" @checked($mail['enabled'])> Enable sending email via SMTP</label>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="label">SMTP host</label><input name="mail_host" value="{{ $mail['host'] }}" class="input" placeholder="mail.noychoy.com"></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">Port</label><input name="mail_port" type="number" value="{{ $mail['port'] }}" class="input" placeholder="465"></div>
                <div><label class="label">Encryption</label>
                    <select name="mail_encryption" class="input">
                        <option value="ssl" @selected($mail['encryption']=='ssl')>SSL (465)</option>
                        <option value="tls" @selected($mail['encryption']=='tls')>TLS (587)</option>
                        <option value="none" @selected($mail['encryption']=='none')>None</option>
                    </select>
                </div>
            </div>
            <div><label class="label">Username (full email)</label><input name="mail_username" value="{{ $mail['username'] }}" class="input" placeholder="orders@noychoy.com"></div>
            <div><label class="label">Password</label><input name="mail_password" type="password" class="input" placeholder="{{ $mail['has_password'] ? '•••••••• (unchanged)' : 'mailbox password' }}"><p class="text-xs text-ink-700/40 mt-1">Leave blank to keep the saved password.</p></div>
            <div><label class="label">From address</label><input name="mail_from_address" type="email" value="{{ $mail['from_address'] }}" class="input" placeholder="orders@noychoy.com"></div>
            <div><label class="label">From name</label><input name="mail_from_name" value="{{ $mail['from_name'] }}" class="input" placeholder="NoyChoy"></div>
        </div>
        <button class="btn-primary">Save email settings</button>
    </form>

    <form action="{{ route('admin.settings.mail.test') }}" method="POST" class="mt-4 flex flex-wrap items-end gap-2 border-t border-ink-100 pt-4">
        @csrf
        <div class="flex-1 min-w-[220px]"><label class="label">Send a test email to</label><input name="test_email" type="email" class="input" placeholder="you@gmail.com" required></div>
        <button class="btn-outline">Send test</button>
    </form>
</div>
@endsection
