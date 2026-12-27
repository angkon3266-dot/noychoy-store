<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AccountController extends Controller implements \Illuminate\Routing\Controllers\HasMiddleware
{
    /**
     * A changed password signs every other browser out of the account pages.
     *
     * The session remembers which password it was opened with (the guard
     * stores it at login) and this checks it on each request. Without it,
     * resetting a password — or Google taking an account back from whoever
     * registered its email — left that person's open session reading orders
     * and addresses for as long as they kept it alive (site review,
     * 2026-12-27). Runs after auth:customer, so it reads the customer guard.
     */
    public static function middleware(): array
    {
        return [\Illuminate\Session\Middleware\AuthenticateSession::class];
    }

    protected function customer()
    {
        return auth('customer')->user();
    }

    public function index(\App\Services\LoyaltyService $loyalty)
    {
        $customer = $this->customer();
        // visibleOrders(), here and on every page below: orders placed as a
        // guest on this number stay out until the account has proven the
        // number is its own (Customer::visibleOrders()).
        $orders = $customer->visibleOrders()->with('shipment')->latest()->take(5)->get();
        $waiting = $customer->visibleOrders()->where('is_held', true)->where('status', \App\Models\Order::HELD);

        // The stored rollups count every order on the number. An account that
        // may not see the guest ones is given totals of what it can see, or
        // "3 orders · ৳9,000" above an empty list tells it what was hidden.
        if ($customer->seesGuestOrders()) {
            [$orderCount, $orderSpend] = [(int) $customer->total_orders, (float) $customer->total_spent];
        } else {
            $sales = $customer->visibleOrders()->whereNotIn('status', \App\Models\Order::NOT_SALES);
            [$orderCount, $orderSpend] = [(clone $sales)->count(), (float) (clone $sales)->sum('total')];
        }

        $memberPercent = member_pricing()->basePercent();
        $memberSaved = (float) $customer->visibleOrders()->sum('member_discount');
        $memberUsage = member_pricing()->enabled() ? member_pricing()->usageStatus($customer) : null;
        $points = (int) $customer->points;
        $tier = $loyalty->enabled() ? $loyalty->tierFor($customer) : null;

        return \Inertia\Inertia::render('Account/Dashboard', [
            'pageTitle' => 'My Account',
            'customer' => [
                'name' => $customer->name,
                // Plus any order of hers held for approval (OrderScreening):
                // it is in her list below, and the rollups leave it out until
                // it is approved — "0 orders" above one order gave it away.
                'totalOrders' => $orderCount + (clone $waiting)->count(),
                'totalSpentText' => money($orderSpend + (float) (clone $waiting)->sum('total')),
            ],
            'stats' => [
                'loved' => $customer->loves()->count(),
                'reviews' => $customer->reviews()->count(),
            ],
            'member' => ($memberPercent > 0 || $memberSaved > 0) ? [
                'percent' => rtrim(rtrim(number_format($memberPercent, 1), '0'), '.'),
                'savedText' => money($memberSaved),
            ] : null,
            'liveOffers' => $customer->liveOffers()->get()->map(fn ($o) => [
                'title' => $o->title,
                'reward' => $o->rewardText(),
                'scope' => $o->applies_to !== 'all' ? $o->scopeLabel() : null,
                'message' => $o->message,
                'until' => store_time($o->expires_at)?->format('d M'),
                'code' => $o->code,
            ])->values(),
            'loyalty' => $loyalty->enabled() ? [
                'points' => $points,
                'pointsValueText' => money($loyalty->pointsValue($points)),
                'value100Text' => money($loyalty->pointsValue(100)),
                'per1000' => (int) round($loyalty->earnPerTaka() * 1000),
                'reviewPoints' => $loyalty->reviewPoints(),
                'reviewPhotoBonus' => $loyalty->reviewPhotoBonus(),
                'referralPoints' => $loyalty->referralPoints(),
                'tier' => [
                    'emoji' => ['silver' => '🥈', 'gold' => '🥇', 'platinum' => '💎'][$tier['current']['key']] ?? '⭐',
                    'label' => $tier['current']['label'],
                    'perk' => $tier['current']['perk'],
                    'lifetime' => number_format($tier['lifetime']),
                    'next' => $tier['next'] ? [
                        'label' => $tier['next']['label'],
                        'perk' => $tier['next']['perk'],
                        'toNext' => number_format($tier['to_next']),
                        // The same distance in orders — at this tier's earn rate.
                        'toNextSpendText' => ($rate = $loyalty->earnPerTaka() * $loyalty->tierMultiplier($customer)) > 0
                            ? money(ceil($tier['to_next'] / $rate)) : null,
                        'progress' => $tier['progress'],
                    ] : null,
                ],
                'memberUsage' => ($memberUsage && $memberUsage['percent'] > 0) ? [
                    'percent' => rtrim(rtrim(number_format($memberUsage['percent'], 2), '0'), '.'),
                    'capped' => (bool) $memberUsage['capped'],
                    'remaining' => $memberUsage['remaining'] ?? null,
                    'max' => $memberUsage['max'] ?? null,
                    'resets' => store_time($memberUsage['resets_at'])?->format('d M'),
                ] : null,
                'milestones' => collect($loyalty->weeklyMilestones($customer))->map(fn ($m) => [
                    'done' => (bool) $m['done'],
                    'icon' => $m['icon'],
                    'label' => $m['label'],
                    'points' => $m['points'],
                ])->values(),
            ] : null,
            'defaultAddress' => $customer->defaultAddress ? [
                'name' => $customer->defaultAddress->name,
                'phone' => $customer->defaultAddress->phone,
                'line' => collect([$customer->defaultAddress->address, $customer->defaultAddress->area, $customer->defaultAddress->district])->filter()->implode(', '),
            ] : null,
            'orders' => $orders->map(fn ($o) => [
                'number' => $o->order_number,
                'url' => route('account.order', $o->order_number),
                'reorderUrl' => route('account.reorder', $o->order_number),
                'date' => store_time($o->created_at)->format('d M Y'),
                'totalText' => money($o->total),
                'status' => $o->status,
            ])->values(),
        ])->withViewData(['pageTitle' => 'My Account']);
    }

    public function orders()
    {
        $customer = $this->customer();
        $orders = $customer->visibleOrders()->with('shipment')->latest()->paginate(15);

        return \Inertia\Inertia::render('Account/Orders', [
            'pageTitle' => 'My Orders',
            'orders' => [
                'data' => collect($orders->items())->map(fn ($o) => $this->orderRow($o))->values(),
                'links' => $orders->linkCollection(),
            ],
            // True while the number is not proven: the page then says where
            // an order placed without signing in has gone. Said to every such
            // account alike, so it tells nobody that one is waiting.
            'guestOrdersHidden' => ! $customer->seesGuestOrders(),
        ])->withViewData(['pageTitle' => 'My Orders']);
    }

    /** One row of the orders table (list page + dashboard share the shape). */
    protected function orderRow($o): array
    {
        return [
            'number' => $o->order_number,
            'url' => route('account.order', $o->order_number),
            'date' => store_time($o->created_at)->format('d M Y'),
            'totalText' => money($o->total),
            'status' => $o->status,
        ];
    }

    public function notifications(\App\Services\NotificationService $notifications)
    {
        $customer = $this->customer();
        $items = $notifications->visibleFor($customer)->orderByDesc('sent_at')->paginate(20);
        $notifications->markRead($customer);

        return \Inertia\Inertia::render('Account/Notifications', [
            'pageTitle' => 'Notifications',
            'items' => [
                'data' => collect($items->items())->map(fn ($n) => [
                    'icon' => $n->iconOrDefault(),
                    'title' => $n->title,
                    'body' => $n->body,
                    'time' => $n->sent_at?->diffForHumans(),
                    'url' => $n->url ? route('account.notifications.go', $n) : null,
                    'cta' => $n->cta_label,
                ])->values(),
                'links' => $items->linkCollection(),
            ],
        ])->withViewData(['pageTitle' => 'Notifications']);
    }

    public function markNotificationsRead(\App\Services\NotificationService $notifications)
    {
        $notifications->markRead($this->customer());

        return response()->json(['ok' => true]);
    }

    /** Save (or refresh) a browser web-push subscription for this member. */
    public function subscribePush(Request $request)
    {
        $data = $request->validate([
            // The server posts to this address later, so it must be a real
            // push service and nothing else (WebPushService::allowedEndpoint).
            'endpoint' => ['required', 'string', 'max:1000', \App\Services\WebPushService::endpointRule()],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        \App\Models\PushSubscription::updateOrCreate(
            ['endpoint_hash' => \App\Models\PushSubscription::hashFor($data['endpoint'])],
            [
                'customer_id' => $this->customer()->id,
                'endpoint' => $data['endpoint'],
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'ua' => substr((string) $request->userAgent(), 0, 255),
                'last_used_at' => now(),
            ],
        );

        \App\Services\WebPushService::keepNewestFor($this->customer()->id);

        return response()->json(['ok' => true]);
    }

    /** Remove a web-push subscription (member turned notifications off). */
    public function unsubscribePush(Request $request)
    {
        $endpoint = (string) $request->input('endpoint');
        if ($endpoint !== '') {
            \App\Models\PushSubscription::where('endpoint_hash', \App\Models\PushSubscription::hashFor($endpoint))->delete();
        }

        return response()->json(['ok' => true]);
    }

    /** Count a notification click, then forward to its destination (campaign analytics). */
    public function trackNotification(\App\Models\CustomerNotification $notification)
    {
        // Only count a click from someone the notification was actually sent to.
        // Without this any signed-in customer could inflate any campaign's click
        // count by walking the ids, which quietly corrupts campaign analytics.
        $visible = app(\App\Services\NotificationService::class)
            ->visibleFor($this->customer())
            ->whereKey($notification->getKey())
            ->exists();

        abort_unless($visible, 404);

        $notification->increment('clicks');

        $to = $notification->url ?: route('account.notifications');

        // Admin-authored URLs, but this endpoint sits on our domain, so an
        // off-site hop would let the link borrow our credibility. Keep external
        // redirects to hosts we actually control.
        if (str_starts_with($to, 'http')) {
            return $this->isOwnHost($to)
                ? redirect()->away($to)
                : redirect()->route('account.notifications')
                    ->with('error', 'That link points off-site and was not followed.');
        }

        return redirect()->to($to);
    }

    /** Is this absolute URL on the storefront's own host? */
    protected function isOwnHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $own = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $host !== '' && $own !== '' && $host === $own;
    }

    public function order(string $orderNumber, \App\Services\SteadfastService $steadfast)
    {
        $order = $this->customer()->visibleOrders()
            ->where('order_number', $orderNumber)
            ->with(['items', 'shipment'])   // no history: this page renders neither notes nor the status trail
            ->firstOrFail();

        $tracking = $this->trackingFor($order, $steadfast);

        return \Inertia\Inertia::render('Account/OrderDetail', [
            'pageTitle' => $order->order_number,
            'order' => [
                'number' => $order->order_number,
                'status' => $order->status,
                'date' => store_time($order->created_at)->format('d M Y, g:i a'),
                'items' => $order->items->map(fn ($i) => [
                    'name' => $i->name,
                    'qty' => $i->quantity,
                    'subtotalText' => money($i->subtotal),
                ])->values(),
                'subtotalText' => money($order->subtotal),
                'discountText' => $order->discount > 0 ? money($order->discount) : null,
                'shippingText' => money($order->shipping_cost),
                'totalText' => money($order->total),
                'address' => [
                    'name' => $order->customer_name,
                    'phone' => $order->customer_phone,
                    'line' => $order->shipping_address
                        .($order->area ? ', '.$order->area : '')
                        .($order->district ? ', '.$order->district : ''),
                ],
            ],
            'tracking' => $tracking,
            'reorderUrl' => route('account.reorder', $order->order_number),
        ])->withViewData(['pageTitle' => $order->order_number]);
    }

    /** Build the live courier-tracking view-model for an order (or null). */
    public static function trackingFor($order, \App\Services\SteadfastService $steadfast): ?array
    {
        $cid = $order->shipment?->consignment_id;
        if (! $cid) {
            return null;
        }
        $raw = $steadfast->deliveryStatus($cid);
        [$label, $step, $tone] = \App\Services\SteadfastService::describeStatus($raw);
        $toneClass = [
            'green' => 'bg-green-100 text-green-700',
            'amber' => 'bg-amber-100 text-amber-700',
            'red' => 'bg-red-100 text-red-700',
            'gold' => 'bg-gold-100 text-gold-800',
        ][$tone] ?? 'bg-gold-100 text-gold-800';

        return [
            'label' => $label,
            'step' => $step,
            'tone_class' => $toneClass,
            'tracking_code' => $order->shipment->tracking_code,
        ];
    }

    // ── Profile & security ───────────────────────────────────────────────────
    public function profile()
    {
        $customer = $this->customer();

        return \Inertia\Inertia::render('Account/Profile', [
            'pageTitle' => 'Profile & security',
            'profile' => [
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'gender' => $customer->gender,
                'locale' => $customer->locale,
                'birthday_day' => $customer->birthday_day,
                'birthday_month' => $customer->birthday_month,
                'anniversary_day' => $customer->anniversary_day,
                'anniversary_month' => $customer->anniversary_month,
                'hasPassword' => (bool) $customer->password,
            ],
            'genders' => \App\Models\Customer::GENDERS,
            'languages' => \App\Models\Customer::LANGUAGES,
            'occasions' => \App\Models\Customer::OCCASIONS,
            'reminderDays' => \App\Support\Occasions::reminderDays(),
        ])->withViewData(['pageTitle' => 'Profile & security']);
    }

    public function updateProfile(Request $request)
    {
        $customer = $this->customer();
        // Canonicalise first so "unique" compares like with like (see register()).
        $request->merge(['phone' => bd_phone($request->input('phone'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('customers', 'email')->ignore($customer->id)],
            'phone' => ['required', 'string', new \App\Rules\BdPhone, Rule::unique('customers', 'phone')->ignore($customer->id)],
            'gender' => ['nullable', 'in:male,female,other'],
            'locale' => ['nullable', 'in:en,bn'],
            'birthday_day' => ['nullable', 'integer', 'between:1,31'],
            'birthday_month' => ['nullable', 'integer', 'between:1,12'],
            'anniversary_day' => ['nullable', 'integer', 'between:1,31'],
            'anniversary_month' => ['nullable', 'integer', 'between:1,12'],
        ]);
        $data['gender'] = ($data['gender'] ?? null) ?: null;
        $data['locale'] = ($data['locale'] ?? null) ?: null;
        // A date is day AND month or nothing — half a date reminds nobody.
        foreach (array_keys(\App\Models\Customer::OCCASIONS) as $occasion) {
            $day = (int) ($data[$occasion.'_day'] ?? 0);
            $month = (int) ($data[$occasion.'_month'] ?? 0);
            $data[$occasion.'_day'] = $day > 0 && $month > 0 ? $day : null;
            $data[$occasion.'_month'] = $day > 0 && $month > 0 ? $month : null;
        }

        // A new number or email is typed, not proven: whatever was proven
        // about the old one does not carry over. Otherwise an account could
        // prove its own number, then switch to someone else's and read the
        // orders she places as a guest (site review, 2026-12-27).
        $customer->fill($data);
        if (\App\Models\Customer::tracksOrderOrigin()) {
            if ($customer->isDirty('phone')) {
                $customer->forceFill(['phone_verified_at' => null]);
            }
            if ($customer->isDirty('email')) {
                $customer->forceFill(['email_verified_at' => null]);
            }
        }
        $customer->save();

        if ($data['locale']) {
            \App\Support\Locale::remember($data['locale']);
        }

        return back()->with('success', 'Profile updated.');
    }

    /** Invite friends: the member's link, share buttons and what it has earned. */
    public function referrals(\App\Services\LoyaltyService $loyalty)
    {
        $customer = $this->customer();
        $url = \App\Support\Referral::inviteUrl($customer);
        $points = $loyalty->referralPoints();
        $text = 'I shop at '.store_name().' — join with my link and we both get '.$points.' points after your first delivered order: '.$url;

        return \Inertia\Inertia::render('Account/Referrals', [
            'pageTitle' => 'Invite friends',
            'invite' => [
                'code' => \App\Support\Referral::codeFor($customer),
                'url' => $url,
                'points' => $points,
                'stats' => \App\Support\Referral::stats($customer),
                'shareText' => $text,
                'whatsapp' => 'https://wa.me/?text='.rawurlencode($text),
                'enabled' => $loyalty->enabled() && $points > 0,
            ],
        ])->withViewData(['pageTitle' => 'Invite friends']);
    }

    public function updatePassword(Request $request)
    {
        $customer = $this->customer();
        $request->validate([
            'current_password' => [$customer->password ? 'required' : 'nullable', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($customer->password && ! Hash::check($request->input('current_password'), $customer->password)) {
            return back()->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        $customer->update(['password' => $request->input('password')]);

        return back()->with('success', 'Password changed.');
    }

    // ── Addresses ────────────────────────────────────────────────────────────
    public function addresses()
    {
        $customer = $this->customer();

        return \Inertia\Inertia::render('Account/Addresses', [
            'pageTitle' => 'My addresses',
            'addresses' => $customer->addresses()->latest()->get()->map(fn ($a) => [
                'id' => $a->id,
                'label' => $a->label,
                'name' => $a->name,
                'phone' => $a->phone,
                'address' => $a->address,
                'area' => $a->area,
                'city' => $a->city,
                'district' => $a->district,
                'is_inside_dhaka' => (bool) $a->is_inside_dhaka,
                'is_default' => (bool) $a->is_default,
                'line' => collect([$a->address, $a->area, $a->district])->filter()->implode(', '),
                'updateUrl' => route('account.addresses.update', $a),
                'deleteUrl' => route('account.addresses.delete', $a),
                'defaultUrl' => route('account.addresses.default', $a),
            ])->values(),
            'storeUrl' => route('account.addresses.store'),
            'defaults' => ['name' => $customer->name, 'phone' => $customer->phone],
        ])->withViewData(['pageTitle' => 'My addresses']);
    }

    public function storeAddress(Request $request)
    {
        $data = $this->validateAddress($request);
        $customer = $this->customer();

        // First address becomes the default automatically.
        $data['is_default'] = $request->boolean('is_default') || $customer->addresses()->count() === 0;
        if ($data['is_default']) {
            $customer->addresses()->update(['is_default' => false]);
        }

        $customer->addresses()->create($data);

        return back()->with('success', 'Address added.');
    }

    public function updateAddress(Request $request, Address $address)
    {
        $this->authorizeAddress($address);
        $data = $this->validateAddress($request);

        $data['is_default'] = $request->boolean('is_default');
        if ($data['is_default']) {
            $this->customer()->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
        }

        $address->update($data);

        return back()->with('success', 'Address updated.');
    }

    public function deleteAddress(Address $address)
    {
        $this->authorizeAddress($address);
        $wasDefault = $address->is_default;
        $address->delete();

        // Promote another address to default if we removed the default.
        if ($wasDefault) {
            $this->customer()->addresses()->latest()->first()?->update(['is_default' => true]);
        }

        return back()->with('success', 'Address removed.');
    }

    public function setDefaultAddress(Address $address)
    {
        $this->authorizeAddress($address);
        $this->customer()->addresses()->update(['is_default' => false]);
        $address->update(['is_default' => true]);

        return back()->with('success', 'Default address updated.');
    }

    protected function validateAddress(Request $request): array
    {
        return $request->validate([
            'label' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:400'],
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'is_inside_dhaka' => ['nullable', 'boolean'],
        ]);
    }

    protected function authorizeAddress(Address $address): void
    {
        abort_unless((int) $address->customer_id === (int) $this->customer()->id, 403);
    }

    // ── Reviews & loved ──────────────────────────────────────────────────────
    public function reviews()
    {
        $reviews = $this->customer()->reviews()->with('product')->latest()->paginate(15);

        return \Inertia\Inertia::render('Account/Reviews', [
            'pageTitle' => 'My reviews',
            'reviews' => [
                'data' => collect($reviews->items())->map(fn ($r) => [
                    'product' => $r->product ? [
                        'name' => $r->product->name,
                        'url' => route('product.show', $r->product),
                    ] : null,
                    'status' => $r->status ?? 'approved',
                    'rating' => (int) $r->rating,
                    'title' => $r->title,
                    'body' => $r->body,
                    'date' => store_time($r->created_at)->format('d M Y'),
                ])->values(),
                'links' => $reviews->linkCollection(),
            ],
        ])->withViewData(['pageTitle' => 'My reviews']);
    }

    public function loved()
    {
        $products = $this->customer()->lovedProducts()->with('images', 'approvedReviews', 'category')->paginate(12);

        return \Inertia\Inertia::render('Account/Loved', [
            'pageTitle' => 'Loved items',
            'products' => [
                'data' => \App\Support\Storefront\ProductCardData::collection(collect($products->items())),
                'links' => $products->linkCollection(),
            ],
        ])->withViewData(['pageTitle' => 'Loved items']);
    }

    // ── Reorder ──────────────────────────────────────────────────────────────
    public function reorder(string $orderNumber, CartService $cart)
    {
        $order = $this->customer()->visibleOrders()->where('order_number', $orderNumber)->with('items')->firstOrFail();

        $added = 0;
        $skipped = 0;
        foreach ($order->items as $item) {
            $product = Product::find($item->product_id);
            if (! $product || ! $product->isAvailable()) {
                $skipped++;
                continue;
            }
            // The size she bought must still exist, belong to this piece and be
            // on sale. A deleted variant used to come back as the bare product
            // with no size at all — and checkout only re-checks lines that
            // carry a variant, so that order went through without one.
            $variant = $item->variant_id
                ? ProductVariant::where('product_id', $product->id)->where('is_active', true)->find($item->variant_id)
                : null;
            if (($item->variant_id && ! $variant) || (! $variant && $product->has_variants)) {
                $skipped++;
                continue;
            }
            $cart->add($product, $variant, max(1, (int) $item->quantity));
            $added++;
        }

        if ($added === 0) {
            return redirect()->route('account.order', $orderNumber)
                ->with('error', 'None of these items are available to reorder right now.');
        }

        $msg = "Added {$added} item(s) to your cart.".($skipped ? " {$skipped} item(s) are no longer available." : '');

        return redirect()->route('cart')->with('success', $msg);
    }
}
