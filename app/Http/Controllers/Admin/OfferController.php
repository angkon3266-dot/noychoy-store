<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use Illuminate\Http\Request;

class OfferController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.offers.index', [
            'offers' => Offer::orderBy('sort')->orderByDesc('id')->get(),
            'types' => Offer::TYPES,
            'scopes' => Offer::SCOPES,
            'categories' => \App\Models\Category::orderBy('name')->get(['id', 'name']),
            'products' => \App\Models\Product::orderBy('name')->get(['id', 'name']),
            'editing' => $request->filled('edit') ? Offer::find($request->query('edit')) : null,
            'registerOffer' => [
                'percent' => \App\Models\Setting::get('register_offer_percent', config('loyalty.register_discount_percent', 3)),
                'text' => \App\Models\Setting::get('register_offer_text', 'Get an extra discount plus loyalty points on every order.'),
                'max_uses' => (int) \App\Models\Setting::get('register_offer_max_uses', 2),
                'window_days' => (int) \App\Models\Setting::get('register_offer_window_days', 7),
            ],
            'memberOverrides' => $this->memberOverrideRows(),
            'giftLadder' => [
                'enabled' => (bool) \App\Models\Setting::get('gift_ladder_enabled', false),
                // The rungs as the solver will read them; the form edits these rows.
                'tiers' => collect(\App\Support\GiftLadder::normalise(\App\Models\Setting::get('gift_ladder_tiers', config('ladder.tiers', []))))
                    ->map(fn ($t) => ['threshold' => $t['threshold'], 'type' => $t['type'], 'value' => $t['value']])->values(),
                'max_tiers' => \App\Support\GiftLadder::MAX_TIERS,
                'gifts_collection_id' => (int) \App\Models\Setting::get('gift_ladder_gifts_collection_id', 0),
                'collections' => \App\Models\Collection::active()->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'count' => app(\App\Services\CollectionService::class)->count($c)])
                    ->values(),
            ],
            'loyalty' => [
                'enabled' => (bool) \App\Models\Setting::get('loyalty_enabled', config('loyalty.enabled', true)),
                'per_1000' => round(((float) \App\Models\Setting::get('loyalty_earn_per_taka', config('loyalty.earn_per_taka', 0.1))) * 1000),
                'value_per_100' => round(((float) \App\Models\Setting::get('loyalty_redeem_value', config('loyalty.redeem_value', 0.05))) * 100, 2),
                'review' => (int) \App\Models\Setting::get('loyalty_review_points', config('loyalty.review_points', 200)),
                'signup' => (int) \App\Models\Setting::get('loyalty_signup_points', config('loyalty.signup_points', 0)),
                'photo_bonus' => (int) \App\Models\Setting::get('loyalty_review_photo_bonus', config('loyalty.review_photo_bonus', 100)),
                'referral' => (int) \App\Models\Setting::get('loyalty_referral_points', config('loyalty.referral_points', 300)),
            ],
            'spinWheel' => [
                'enabled' => (bool) \App\Models\Setting::get('spin_wheel_enabled', false),
                'live' => app(\App\Support\SpinWheel::class)->enabled(),
                'title' => app(\App\Support\SpinWheel::class)->title(),
                'subtitle' => app(\App\Support\SpinWheel::class)->subtitle(),
                'valid_hours' => app(\App\Support\SpinWheel::class)->validHours(),
                'valid_minutes' => app(\App\Support\SpinWheel::class)->validMinutes(),
                'min_cart' => app(\App\Support\SpinWheel::class)->minCart(),
                'once_per_phone' => \App\Support\SpinWheel::oncePerPhone(),
                'popup' => (bool) \App\Models\Setting::get('spin_wheel_popup', true),
                'popup_delay' => (int) \App\Models\Setting::get('spin_wheel_popup_delay', 20),
                'popup_pages' => (int) \App\Models\Setting::get('spin_wheel_popup_pages', 2),
                // Gift slices give a piece with no options to choose.
                'gift_products' => \App\Models\Product::where('status', 'published')->where('has_variants', false)
                    ->orderBy('name')->get(['id', 'name', 'price'])
                    ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name.' ('.money((float) $p->price).')'])->values(),
                'segments' => app(\App\Support\SpinWheel::class)->segments(),
                'max_segments' => \App\Support\SpinWheel::MAX_SEGMENTS,
                // Prizes won, and how many of them reached an order.
                'won' => \App\Models\Coupon::where('source', \App\Support\SpinWheel::SOURCE)->count(),
                'used' => \App\Models\Coupon::where('source', \App\Support\SpinWheel::SOURCE)->where('used_count', '>', 0)->count(),
            ],
            'exitOffer' => [
                'enabled' => (bool) \App\Models\Setting::get('exit_offer_enabled', false),
                'type' => app(\App\Support\ExitOffer::class)->type(),
                'value' => \App\Models\Setting::get('exit_offer_value'),
                'min_order' => \App\Models\Setting::get('exit_offer_min_order'),
                'minutes' => app(\App\Support\ExitOffer::class)->validMinutes(),
                'headline' => \App\Models\Setting::get('exit_offer_headline'),
                'body' => \App\Models\Setting::get('exit_offer_body'),
                'return_text' => \App\Models\Setting::get('checkout_return_text'),
                // Claimed, and how many of those reached an order.
                'claimed' => \App\Models\Coupon::where('source', \App\Support\ExitOffer::SOURCE)->count(),
                'used' => \App\Models\Coupon::where('source', \App\Support\ExitOffer::SOURCE)->where('used_count', '>', 0)->count(),
            ],
            'occasions' => [
                'enabled' => \App\Support\Occasions::enabled(),
                'sms' => \App\Support\Occasions::smsEnabled(),
                'reminder_days' => \App\Support\Occasions::reminderDays(),
                'offer_percent' => \App\Support\Occasions::offerPercent(),
                'offer_days' => \App\Support\Occasions::offerDays(),
                'on_file' => \App\Models\Customer::query()
                    ->where(fn ($q) => $q->whereNotNull('birthday_day')->orWhereNotNull('anniversary_day'))->count(),
            ],
        ]);
    }

    /** Save the birthday / anniversary automation settings. */
    public function saveOccasions(Request $request)
    {
        $data = $request->validate([
            'reminder_days' => ['required', 'integer', 'min:1', 'max:60'],
            'offer_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'offer_days' => ['required', 'integer', 'min:1', 'max:60'],
        ]);

        \App\Models\Setting::put('occasion_enabled', $request->boolean('enabled'));
        \App\Models\Setting::put('occasion_sms', $request->boolean('sms'));
        \App\Models\Setting::put('occasion_reminder_days', (int) $data['reminder_days']);
        \App\Models\Setting::put('occasion_offer_percent', (float) ($data['offer_percent'] ?? 0));
        \App\Models\Setting::put('occasion_offer_days', (int) $data['offer_days']);

        return back()->with('success', 'Birthday & anniversary settings saved.')->with('offers_card', 'occasions');
    }

    /** Save the loyalty/points configuration. */
    public function saveLoyalty(Request $request)
    {
        $data = $request->validate([
            'per_1000' => ['required', 'numeric', 'min:0', 'max:100000'],
            'value_per_100' => ['required', 'numeric', 'min:0', 'max:100000'],
            'review' => ['required', 'integer', 'min:0', 'max:100000'],
            'signup' => ['required', 'integer', 'min:0', 'max:100000'],
            'photo_bonus' => ['required', 'integer', 'min:0', 'max:100000'],
            'referral' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        \App\Models\Setting::put('loyalty_enabled', $request->boolean('enabled'));
        \App\Models\Setting::put('loyalty_referral_points', (int) ($data['referral'] ?? 0));
        \App\Models\Setting::put('loyalty_earn_per_taka', (float) $data['per_1000'] / 1000);
        \App\Models\Setting::put('loyalty_redeem_value', (float) $data['value_per_100'] / 100);
        \App\Models\Setting::put('loyalty_review_points', (int) $data['review']);
        \App\Models\Setting::put('loyalty_signup_points', (int) $data['signup']);
        \App\Models\Setting::put('loyalty_review_photo_bonus', (int) $data['photo_bonus']);

        return back()->with('success', 'Loyalty settings saved.')->with('offers_card', 'loyalty');
    }

    /**
     * Save the reward ladder ("add more, save more").
     *
     * Switching it on needs at least one usable rung, and a free-gift rung
     * needs a gifts collection with at least one product in it — a ladder
     * advertising a gift nobody can claim is worse than no ladder.
     */
    public function saveGiftLadder(Request $request)
    {
        $data = $request->validate([
            'tiers' => ['nullable', 'array', 'max:'.\App\Support\GiftLadder::MAX_TIERS],
            'tiers.*.threshold' => ['required', 'integer', 'min:1', 'max:50'],
            'tiers.*.type' => ['required', 'in:'.implode(',', \App\Support\GiftLadder::TYPES)],
            'tiers.*.value' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'gifts_collection_id' => ['nullable', 'integer', 'exists:collections,id'],
        ]);

        $enabled = $request->boolean('enabled');
        $giftsId = (int) ($data['gifts_collection_id'] ?? 0);
        $tiers = \App\Support\GiftLadder::normalise($data['tiers'] ?? []);
        $hasGiftRung = collect($tiers)->contains(fn ($t) => $t['type'] === 'free_gift');

        if ($enabled && $tiers === []) {
            return back()->with('error', 'Add at least one rung (a ৳ or % value is required for money rewards) before switching the ladder on.')->with('offers_card', 'ladder');
        }

        if ($enabled && $hasGiftRung) {
            $gifts = $giftsId ? \App\Models\Collection::active()->find($giftsId) : null;
            if (! $gifts || app(\App\Services\CollectionService::class)->count($gifts) < 1) {
                return back()->with('error', 'The free-gift rung needs a gifts collection with at least one product. Pick one, or remove that rung.')->with('offers_card', 'ladder');
            }
        }

        \App\Models\Setting::put('gift_ladder_enabled', $enabled);
        \App\Models\Setting::put('gift_ladder_tiers', array_map(
            fn ($t) => ['threshold' => $t['threshold'], 'type' => $t['type'], 'value' => $t['value']],
            $tiers,
        ));
        \App\Models\Setting::put('gift_ladder_gifts_collection_id', $giftsId);

        return back()->with('success', $enabled ? 'Reward ladder saved and live.' : 'Reward ladder saved (off).')->with('offers_card', 'ladder');
    }

    /** Save the checkout spin wheel: its slices, and the rules around a spin. */
    /** The checkout's last-chance offer and the return line under Place order. */
    public function saveExitOffer(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', \App\Support\ExitOffer::TYPES)],
            'value' => ['nullable', 'required_unless:type,free_delivery', 'numeric', 'min:1', 'max:100000'],
            'min_order' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'headline' => ['nullable', 'string', 'max:60'],
            'body' => ['nullable', 'string', 'max:200'],
            'return_text' => ['nullable', 'string', 'max:60'],
        ], [
            'value.required_unless' => 'A ৳ or % offer needs its amount.',
        ]);
        if ($data['type'] === 'percent' && (float) $data['value'] > 90) {
            return back()->withInput()->with('error', 'A percentage offer can be at most 90%.')->with('offers_card', 'exit-offer');
        }

        $enabled = $request->boolean('enabled');
        \App\Models\Setting::put('exit_offer_enabled', $enabled);
        \App\Models\Setting::put('exit_offer_type', $data['type']);
        \App\Models\Setting::put('exit_offer_value', $data['type'] === 'free_delivery' ? null : (float) $data['value']);
        \App\Models\Setting::put('exit_offer_min_order', filled($data['min_order'] ?? null) ? (float) $data['min_order'] : null);
        \App\Models\Setting::put('exit_offer_minutes', (int) $data['minutes']);
        \App\Models\Setting::put('exit_offer_headline', $data['headline'] ?? null);
        \App\Models\Setting::put('exit_offer_body', $data['body'] ?? null);
        \App\Models\Setting::put('checkout_return_text', $data['return_text'] ?? null);

        return back()->with('success', $enabled ? 'Last-chance offer saved and live on checkout.' : 'Last-chance offer saved (off).')->with('offers_card', 'exit-offer');
    }

    public function saveSpinWheel(Request $request)
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:60'],
            'subtitle' => ['nullable', 'string', 'max:160'],
            'valid_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'valid_minutes' => ['nullable', 'integer', 'min:5', 'max:43200'],
            'min_cart' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'segments' => ['nullable', 'array', 'max:'.\App\Support\SpinWheel::MAX_SEGMENTS],
            'segments.*.label' => ['nullable', 'string', 'max:24'],
            'segments.*.type' => ['required', 'in:'.implode(',', \App\Support\SpinWheel::TYPES)],
            'segments.*.value' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'segments.*.weight' => ['required', 'integer', 'min:0', 'max:1000'],
            'segments.*.color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'segments.*.min_order' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'segments.*.product_id' => ['nullable', 'required_if:segments.*.type,free_gift', 'integer', 'exists:products,id'],
            'popup_delay' => ['nullable', 'integer', 'min:3', 'max:600'],
            'popup_pages' => ['nullable', 'integer', 'min:1', 'max:20'],
        ], [
            'segments.*.weight.required' => 'Every slice needs a chance (0 means it never comes up).',
            'segments.*.product_id.required_if' => 'Pick the piece a free-gift slice gives.',
        ]);

        $enabled = $request->boolean('enabled');
        $segments = \App\Support\SpinWheel::normalise($data['segments'] ?? []);

        if ($enabled && count($segments) < \App\Support\SpinWheel::MIN_SEGMENTS) {
            return back()->withInput()->with('error', 'The wheel needs at least two slices (a % or ৳ slice needs its value) before it can go live.')->with('offers_card', 'spin-wheel');
        }
        if ($enabled && ! collect($segments)->contains(fn ($s) => $s['type'] !== 'none' && $s['weight'] > 0)) {
            return back()->withInput()->with('error', 'At least one prize slice needs a chance above 0.')->with('offers_card', 'spin-wheel');
        }

        \App\Models\Setting::put('spin_wheel_enabled', $enabled);
        \App\Models\Setting::put('spin_wheel_segments', $segments);
        \App\Models\Setting::put('spin_wheel_title', $data['title'] ?? null);
        \App\Models\Setting::put('spin_wheel_subtitle', $data['subtitle'] ?? null);
        \App\Models\Setting::put('spin_wheel_valid_hours', (int) $data['valid_hours']);
        \App\Models\Setting::put('spin_wheel_valid_minutes', (int) ($data['valid_minutes'] ?? 20));
        \App\Models\Setting::put('spin_wheel_min_cart', (float) ($data['min_cart'] ?? 0));
        \App\Models\Setting::put('spin_wheel_once_per_phone', $request->boolean('once_per_phone'));
        \App\Models\Setting::put('spin_wheel_popup', $request->boolean('popup'));
        \App\Models\Setting::put('spin_wheel_popup_delay', (int) ($data['popup_delay'] ?? 20));
        \App\Models\Setting::put('spin_wheel_popup_pages', (int) ($data['popup_pages'] ?? 2));

        return back()->with('success', $enabled ? 'Spin wheel saved and live on checkout.' : 'Spin wheel saved (off).')->with('offers_card', 'spin-wheel');
    }

    /** Save the "register for an extra discount" offer (shown to guests, applied to members). */
    public function saveRegisterOffer(Request $request)
    {
        $data = $request->validate([
            'register_offer_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'register_offer_text' => ['nullable', 'string', 'max:200'],
            'register_offer_max_uses' => ['nullable', 'integer', 'min:0', 'max:100'],
            'register_offer_window_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        \App\Models\Setting::put('register_offer_percent', (float) ($data['register_offer_percent'] ?? 0));
        \App\Models\Setting::put('register_offer_text', $data['register_offer_text'] ?? null);
        \App\Models\Setting::put('register_offer_max_uses', (int) ($data['register_offer_max_uses'] ?? 0));
        \App\Models\Setting::put('register_offer_window_days', (int) ($data['register_offer_window_days'] ?? 7));

        // Per-category / per-product member-discount overrides (from the JSON builder).
        $rows = json_decode((string) $request->input('member_overrides_json', '[]'), true);
        $overrides = ['products' => [], 'categories' => []];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            $pct = max(0, min(90, (float) ($row['percent'] ?? 0)));
            if ($id <= 0) {
                continue;
            }
            if (($row['type'] ?? '') === 'product') {
                $overrides['products'][$id] = $pct;
            } elseif (($row['type'] ?? '') === 'category') {
                $overrides['categories'][$id] = $pct;
            }
        }
        \App\Models\Setting::put('member_discount_overrides', $overrides);

        return back()->with('success', 'Registration offer saved.')->with('offers_card', 'register');
    }

    /** Stored member-discount overrides → flat rows for the admin builder. */
    protected function memberOverrideRows(): array
    {
        $o = \App\Models\Setting::get('member_discount_overrides', []);
        $rows = [];
        foreach (($o['categories'] ?? []) as $id => $pct) {
            $rows[] = ['type' => 'category', 'id' => (int) $id, 'percent' => (float) $pct];
        }
        foreach (($o['products'] ?? []) as $id => $pct) {
            $rows[] = ['type' => 'product', 'id' => (int) $id, 'percent' => (float) $pct];
        }

        return $rows;
    }

    public function store(Request $request)
    {
        Offer::create($this->validateData($request));

        return redirect()->route('admin.offers.index')->with('success', 'Offer created.');
    }

    public function update(Request $request, Offer $offer)
    {
        $offer->update($this->validateData($request));

        return redirect()->route('admin.offers.index')->with('success', 'Offer updated.');
    }

    public function destroy(Offer $offer)
    {
        $offer->delete();

        return back()->with('success', 'Offer deleted.');
    }

    protected function validateData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'in:'.implode(',', array_keys(Offer::TYPES))],
            'applies_to' => ['required', 'in:'.implode(',', array_keys(Offer::SCOPES))],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'percent' => ['nullable', 'numeric', 'min:0.1', 'max:90', 'required_if:type,order_percent'],
            'min_subtotal' => ['nullable', 'numeric', 'min:0'],
            'min_qty' => ['nullable', 'integer', 'min:1'],
            'badge_label' => ['nullable', 'string', 'max:30'],
            'offer_image' => ['nullable', 'file', 'image', 'max:5120'],
            'offer_image_url' => ['nullable', 'string', 'max:500'],
            'ends_at' => ['nullable', 'date'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ]);

        // Deal-card picture: an upload, a pick from the media library, or
        // cleared. Absent (and not cleared) means "leave whatever is there".
        if ($image = resolve_media($request, 'offer_image', 'offers')) {
            $data['image'] = $image;
        } elseif ($request->boolean('offer_image_cleared')) {
            $data['image'] = null;
        }
        unset($data['offer_image'], $data['offer_image_url']);

        // The deadline the shopper counts down to. Typed in Bangladesh time —
        // the field says so — and converted here, because Eloquent stores a
        // Carbon in whatever zone it is handed: 11:59 PM Dhaka would otherwise
        // be written as 11:59 PM UTC and the offer would run six hours late.
        $data['ends_at'] = filled($data['ends_at'] ?? null)
            ? \Illuminate\Support\Carbon::parse($data['ends_at'], config('store.timezone', 'Asia/Dhaka'))
                ->setTimezone(config('app.timezone', 'UTC'))
            : null;

        $data['members_only'] = $request->boolean('members_only');
        $data['show_on_pdp'] = $request->boolean('show_on_pdp');
        $data['is_active'] = $request->boolean('is_active');
        $data['sort'] = $data['sort'] ?? 0;
        if ($data['type'] === 'free_shipping') {
            $data['percent'] = null;
        }
        // Only keep the relevant scope list.
        $data['category_ids'] = $data['applies_to'] === 'categories' ? array_values($data['category_ids'] ?? []) : null;
        $data['product_ids'] = $data['applies_to'] === 'products' ? array_values($data['product_ids'] ?? []) : null;

        return $data;
    }
}
