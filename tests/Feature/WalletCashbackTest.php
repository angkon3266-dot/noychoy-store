<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Wallet cashback (owner, 2026-12-13): "For each 1000 taka customer spend,
 * they will get 50 Taka in their wallet. communicate this in the thank you
 * page with their current wallet value".
 */
class WalletCashbackTest extends TestCase
{
    use RefreshDatabase;

    protected const PHONE = '01712345678';

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\BlockedPhone::forgetMemo();
        Queue::fake();
    }

    protected function order(float $price, array $override = []): Order
    {
        static $n = 0;
        $n++;
        $p = Product::create([
            'name' => 'Cashback Ring '.$n, 'slug' => 'cashback-ring-'.$n, 'status' => 'published',
            'price' => $price, 'manage_stock' => true, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1])->assertRedirect();
        $this->post('/checkout', array_merge([
            'name' => 'Cash Back', 'phone' => self::PHONE, 'address' => '123 Road, Dhaka', 'is_inside_dhaka' => 1,
        ], $override))->assertRedirect();

        return Order::latest('id')->first();
    }

    protected function expected(Order $order): float
    {
        return floor(((float) $order->total - (float) $order->shipping_cost) / 1000) * 50;
    }

    protected function to(Order $order, string $status): void
    {
        app(TransitionOrderStatus::class)->handle($order->fresh(), $status);
    }

    public function test_delivery_pays_50_for_every_full_1000_and_a_return_takes_it_back(): void
    {
        $order = $this->order(2500);
        $earn = $this->expected($order);
        $this->assertGreaterThanOrEqual(100, $earn);

        // Nothing until it is delivered.
        $this->assertEquals(0, app(WalletService::class)->balanceFor(self::PHONE));

        $this->to($order, 'delivered');
        $this->assertEquals($earn, app(WalletService::class)->balanceFor(self::PHONE));
        $this->assertSame('cashback', WalletTransaction::sole()->type);

        // A repeat of the status pays nothing more.
        $this->to($order, 'delivered');
        $this->assertSame(1, WalletTransaction::count());

        $this->to($order, 'returned');
        $this->assertEquals(0, app(WalletService::class)->balanceFor(self::PHONE));
        $this->assertSame('cashback_reversed', WalletTransaction::latest('id')->first()->type);
    }

    public function test_cashback_already_spent_is_only_taken_back_as_far_as_the_balance_goes(): void
    {
        $order = $this->order(2500);
        $earn = $this->expected($order);
        $this->to($order, 'delivered');
        app(WalletService::class)->adjust(self::PHONE, -($earn - 30));

        $this->to($order, 'cancelled');
        $this->assertEquals(0, app(WalletService::class)->balanceFor(self::PHONE));
        $this->assertEquals(-30, (float) WalletTransaction::latest('id')->first()->amount);
    }

    public function test_under_1000_or_paid_with_wallet_credit_earns_nothing(): void
    {
        $small = $this->order(900);
        $this->to($small, 'delivered');
        $this->assertSame(0, WalletTransaction::where('type', 'cashback')->count());

        // ৳1,000 of products, ৳500 of it from the wallet: ৳500 paid, no cashback.
        app(WalletService::class)->adjust(self::PHONE, 500);
        $paidByWallet = $this->order(1000, ['use_wallet' => 1]);
        $this->assertEquals(500, (float) $paidByWallet->wallet_amount);
        $this->assertEquals(0, app(WalletService::class)->cashbackFor($paidByWallet));
    }

    public function test_the_thank_you_page_says_what_the_order_earns_and_the_wallet_balance(): void
    {
        app(WalletService::class)->adjust(self::PHONE, 200);
        $order = $this->order(2500, ['use_wallet' => 0]);
        $earn = $this->expected($order);

        $this->get(route('order.confirmation', $order->order_number))
            ->assertInertia(fn (Assert $page) => $page->component('Confirmation')
                ->where('wallet.earnText', money($earn))
                ->where('wallet.added', false)
                ->where('wallet.balanceText', '৳200')
                ->where('wallet.rateText', '৳50 for every ৳1,000'));

        // Revisited after delivery: it says the cashback is in.
        $this->to($order, 'delivered');
        $this->get(route('order.confirmation', $order->order_number))
            ->assertInertia(fn (Assert $page) => $page
                ->where('wallet.added', true)
                ->where('wallet.balanceText', money(200 + $earn)));
    }

    public function test_the_checkout_gets_the_rate_to_show_what_the_order_earns(): void
    {
        $p = Product::create([
            'name' => 'Checkout Ring', 'slug' => 'checkout-ring', 'status' => 'published',
            'price' => 1200, 'manage_stock' => true, 'stock_quantity' => 5, 'in_stock' => true,
        ]);
        $this->post('/cart/add/'.$p->slug, ['qty' => 1]);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page->component('Checkout')
            ->where('cashback.per', 1000)->where('cashback.amount', 50));

        Setting::put('wallet_cashback_per', '0');
        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page->where('cashback', null));
    }

    public function test_the_owner_sets_the_rate_and_zero_turns_it_off(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'a@b.test', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.customers.wallets'))
            ->assertOk()->assertSee('Cashback')->assertSee('back for every');

        $this->post(route('admin.customers.wallets.cashback'), ['cashback_per' => 500, 'cashback_amount' => 20])
            ->assertSessionHas('success');
        $this->assertSame([500.0, 20.0], app(WalletService::class)->cashbackRate());

        $this->post(route('admin.customers.wallets.cashback'), ['cashback_per' => 1000, 'cashback_amount' => 0]);
        $this->assertNull(app(WalletService::class)->cashbackRate());
        auth()->logout();

        // Off and nothing in the wallet: no card on the thank-you page.
        $order = $this->order(2500);
        $this->get(route('order.confirmation', $order->order_number))
            ->assertInertia(fn (Assert $page) => $page->where('wallet', null));
        $this->to($order, 'delivered');
        $this->assertSame(0, WalletTransaction::count());
    }
}
