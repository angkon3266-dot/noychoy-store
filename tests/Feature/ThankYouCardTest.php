<?php

namespace Tests\Feature;

use App\Http\Controllers\Shop\ReviewController;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\ThankYouCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The folded thank-you card (owner, 2026-11-29). Cards are packing-slip
 * inserts, so they print for orders being packed and nothing else.
 */
class ThankYouCardTest extends TestCase
{
    use RefreshDatabase;

    protected function order(string $status, string $number, string $name, int $products = 1): Order
    {
        $order = Order::create([
            'order_number' => $number, 'customer_name' => $name, 'customer_phone' => '01712345678',
            'shipping_address' => 'X', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0,
            'member_discount' => 0, 'total' => 1000, 'payment_method' => 'cod',
            'payment_status' => 'unpaid', 'status' => $status, 'source' => 'web',
        ]);

        for ($i = 1; $i <= $products; $i++) {
            $p = Product::create(['name' => "Piece {$number}-{$i}", 'slug' => "piece-{$number}-{$i}", 'status' => 'published', 'price' => 500]);
            $order->items()->create(['product_id' => $p->id, 'name' => $p->name, 'price' => 500, 'quantity' => 1, 'subtotal' => 500]);
        }

        return $order;
    }

    protected function admin(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'a@b.test', 'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
    }

    public function test_only_orders_being_packed_get_a_card(): void
    {
        $this->order('processing', '30001', 'Packing Now');
        $this->order('delivered', '30002', 'Already Delivered');
        $this->order('cancelled', '30003', 'Cancelled Order');

        $this->actingAs($this->admin())->get('/admin/orders/cards')
            ->assertOk()
            ->assertSee('Dear Packing,')
            ->assertDontSee('Already')
            ->assertDontSee('Cancelled Order');
    }

    public function test_explicitly_selected_non_processing_orders_are_skipped_with_a_note(): void
    {
        $packing = $this->order('processing', '30004', 'Packing Now');
        $delivered = $this->order('delivered', '30005', 'Already Delivered');

        $this->actingAs($this->admin())
            ->get('/admin/orders/cards?ids='.$packing->id.','.$delivered->id)
            ->assertOk()
            ->assertSee('No. 30004')
            ->assertDontSee('No. 30005')
            ->assertSee('1 selected order skipped', false);
    }

    public function test_the_card_greets_by_first_name_without_honorifics(): void
    {
        $o = fn ($name) => new Order(['customer_name' => $name]);

        $this->assertSame('Nusrat', ThankYouCard::firstName($o('Nusrat Jahan')));
        $this->assertSame('Rakib', ThankYouCard::firstName($o('Md. Rakib Hasan')));
        $this->assertSame('Ayesha', ThankYouCard::firstName($o('mst ayesha akter')));
        $this->assertSame('Tania', ThankYouCard::firstName($o('TANIA')));
        $this->assertSame('নুসরাত', ThankYouCard::firstName($o('নুসরাত জাহান')));
        $this->assertSame('', ThankYouCard::firstName($o('')));
    }

    public function test_the_quote_is_random_per_order_but_stable(): void
    {
        Setting::put('card_quotes', ["এক\nOne", "দুই\nTwo", "তিন\nThree"]);
        $order = $this->order('processing', '30010', 'Nusrat');

        $first = ThankYouCard::quoteFor($order);
        $this->assertContains($first, ThankYouCard::quotes());
        $this->assertSame($first, ThankYouCard::quoteFor($order->fresh()));

        // The order's own message (a gift note, or one the owner wrote) wins.
        $order->update(['card_message' => 'Happy birthday, Mina.']);
        $this->assertSame('Happy birthday, Mina.', ThankYouCard::quoteFor($order));

        $this->assertSame(
            [['text' => 'এক', 'bn' => true], ['text' => 'One', 'bn' => false]],
            ThankYouCard::lines("এক\nOne"),
        );
    }

    public function test_one_code_opens_the_whole_orders_review_page(): void
    {
        $order = $this->order('processing', '30020', 'A', 3);
        $qr = ThankYouCard::qr($order);

        $this->assertSame(ReviewController::shortLink('30020'), $qr['url']);
        $this->assertStringStartsWith('<svg', $qr['svg']);

        // Where it lands: every piece of the order, each reviewed on its own.
        $order->update(['status' => 'delivered']);
        $page = $this->get($qr['url'])->assertRedirect()->headers->get('Location');
        $this->get($page)->assertOk()
            ->assertInertia(fn ($p) => $p->component('ReviewInvite')->has('items', 3));
    }

    public function test_the_default_quotes_are_motivational_and_one_language_each(): void
    {
        $this->assertGreaterThanOrEqual(26, count(ThankYouCard::DEFAULT_QUOTES));

        foreach (ThankYouCard::DEFAULT_QUOTES as $quote) {
            $this->assertStringNotContainsString("\n", $quote);
            // Bangla or English, never both.
            $this->assertTrue(! ThankYouCard::isBangla($quote) || ! preg_match('/[A-Za-z]/', $quote), $quote);
        }
    }

    public function test_care_prints_as_points_and_the_credit_in_bangla(): void
    {
        $this->assertCount(3, ThankYouCard::carePoints());   // the default

        Setting::put('card_care', "Keep away from water\nWipe it gently\n");
        $this->assertSame(['Keep away from water', 'Wipe it gently'], ThankYouCard::carePoints());
        // A paragraph saved before the points layout still prints as points.
        Setting::put('card_care', 'Keep it dry. Store it in the pouch.');
        $this->assertSame(['Keep it dry', 'Store it in the pouch'], ThankYouCard::carePoints());

        $order = $this->order('processing', '30050', 'Nusrat');
        $note = ThankYouCard::rewardNote($order);
        $this->assertSame('আপনার জন্য ৳৩০ উপহার', $note['title']);
        $this->assertStringContainsString('01712•••678', $note['text']);

        Setting::put('order_reward_amount', 0);
        $this->assertNull(ThankYouCard::rewardNote($order));
    }

    public function test_a_delivered_order_earns_the_thank_you_credit_once(): void
    {
        $order = $this->order('processing', '30060', 'Nusrat');
        $wallet = app(\App\Services\WalletService::class);
        $move = fn (string $status) => app(\App\Actions\TransitionOrderStatus::class)->handle($order->fresh(), $status, null, 'Admin');

        $move('delivered');
        $this->assertSame(30.0, $wallet->balanceFor('01712345678'));

        // Flip-flopping the status never pays twice.
        $move('shipped');
        $move('delivered');
        $this->assertSame(30.0, $wallet->balanceFor('01712345678'));

        // A delivered order that comes back takes its credit back.
        $move('returned');
        $this->assertSame(0.0, $wallet->balanceFor('01712345678'));
    }

    public function test_a_cancelled_order_earns_nothing(): void
    {
        $order = $this->order('processing', '30070', 'Nusrat');
        app(\App\Actions\TransitionOrderStatus::class)->handle($order, 'cancelled', null, 'Admin');

        $this->assertSame(0.0, app(\App\Services\WalletService::class)->balanceFor('01712345678'));
    }

    public function test_a_scanned_product_code_opens_the_review_page_on_that_piece(): void
    {
        $order = $this->order('delivered', '30030', 'Nusrat', 2);
        $product = $order->items[1]->product_id;

        $redirect = $this->get(ReviewController::shortLink('30030').'/'.$product)->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('focus='.$product, $redirect);

        $this->get($redirect)->assertOk()
            ->assertInertia(fn ($page) => $page->component('ReviewInvite')->where('focus', $product));

        // A forged token still goes nowhere.
        $this->get('/r/30030/0000000000000000/'.$product)->assertRedirect(route('track'));
    }

    public function test_the_owner_edits_the_card_words(): void
    {
        $this->actingAs($this->admin())->post(route('admin.orders.card-templates.save'), [
            'quotes' => ["ভালো থাকুন।\nStay lovely.", '', '  '],
            'care' => "Keep it dry\nStore it in the pouch",
            'website' => 'noychoy.com',
            'facebook' => 'fb.com/noychoy',
            'signoff' => '— With love, NoyChoy',
            'reward' => 50,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(["ভালো থাকুন।\nStay lovely."], ThankYouCard::quotes());
        $this->assertSame(50.0, app(\App\Services\WalletService::class)->rewardAmount());
        $this->order('processing', '30040', 'Nusrat');

        $this->get('/admin/orders/cards')->assertOk()
            ->assertSee('Stay lovely.')
            ->assertSee('<li>Keep it dry</li>', false)
            ->assertSee('<li>Store it in the pouch</li>', false)
            ->assertSee('আপনার জন্য ৳৫০ উপহার')
            ->assertSee('fb.com/noychoy')
            ->assertSee('— With love, NoyChoy');

        $this->get(route('admin.orders.card-templates'))->assertOk()->assertSee('Quotes');
    }

    public function test_the_storefront_font_css_leaves_out_the_card_typefaces(): void
    {
        $css = (string) brand_font_css();

        if ($css === '') {
            $this->markTestSkipped('No built font manifest here.');
        }
        $this->assertStringNotContainsString('Great Vibes', $css);
        $this->assertStringNotContainsString('Tiro Bangla', $css);
    }
}
