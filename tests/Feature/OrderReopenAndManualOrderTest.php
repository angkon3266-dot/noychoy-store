<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Four ways an order's stock and money stopped adding up (site review,
 * 2026-12-27):
 *
 *  - "Delete permanently" worked on an order that was not in the Trash, so its
 *    stock, points and wallet credit were never given back.
 *  - A cancelled order made live again kept the refund it got on cancelling
 *    (the customer had her credit back AND the discounted order), and took its
 *    stock unchecked, below zero when the piece had been sold meanwhile.
 *  - An order typed in the admin with the same piece on two lines sold the last
 *    one twice, and a product with options went in without one.
 *  - Amending an order could take stock that was not there, and the discount
 *    box could wipe out wallet credit the customer had already paid with.
 */
class OrderReopenAndManualOrderTest extends TestCase
{
    use RefreshDatabase;

    protected const PHONE = '01712345678';

    protected function setUp(): void
    {
        parent::setUp();
        // The order-placed effects (SMS, invoice, Meta) would reach real services.
        Queue::fake();
        // BlockedPhone memoises per process; a number another test blocked
        // must not refuse these orders.
        \App\Models\BlockedPhone::forgetMemo();
    }

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'owner@reopen.test'], ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => 'admin']);
    }

    protected function product(int $stock = 5, array $attrs = []): Product
    {
        static $n = 0;
        $n++;

        return Product::create($attrs + [
            'name' => 'Ring '.$n, 'slug' => 'reopen-ring-'.$n, 'status' => 'published',
            'price' => 1000, 'manage_stock' => true, 'stock_quantity' => $stock, 'in_stock' => $stock > 0,
        ]);
    }

    /**
     * A live order holding $qty of the product: the stock passed in is what is
     * left on the shelf after it, as if checkout had already taken its pieces.
     */
    protected function order(Product $product, int $qty = 1, array $attrs = []): Order
    {
        static $n = 50000;
        $n++;

        $order = Order::create($attrs + [
            'order_number' => (string) $n, 'customer_name' => 'Buyer', 'customer_phone' => self::PHONE,
            'shipping_address' => 'House 4, Road 2', 'area' => 'Dhanmondi', 'district' => 'Dhaka',
            'subtotal' => 1000 * $qty, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000 * $qty,
            'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => 'processing',
        ]);

        $order->items()->create([
            'product_id' => $product->id, 'name' => $product->name,
            'price' => 1000, 'quantity' => $qty, 'subtotal' => 1000 * $qty,
        ]);

        return $order;
    }

    /** An order part-paid with ৳400 from the number's wallet, which is left empty. */
    protected function orderPaidFromWallet(Product $product): Order
    {
        $wallets = app(WalletService::class);
        $wallets->adjust(self::PHONE, 400);

        $order = $this->order($product, 1, ['discount' => 400, 'wallet_amount' => 400, 'total' => 600]);
        $wallets->spend($wallets->walletFor(self::PHONE), 400, $order);

        return $order;
    }

    protected function move(Order $order, string $status): bool
    {
        return app(TransitionOrderStatus::class)->handle($order->fresh(), $status, null, 'Test');
    }

    protected function setStatus(Order $order, string $status)
    {
        return $this->actingAs($this->admin())->post(route('admin.orders.status', $order), ['status' => $status]);
    }

    /** Somebody else bought what was on the shelf. Written past the model: the test's copy is stale. */
    protected function sellOut(Product $product): void
    {
        Product::whereKey($product->id)->update(['stock_quantity' => 0, 'in_stock' => false]);
    }

    protected function balance(): float
    {
        return app(WalletService::class)->balanceFor(self::PHONE);
    }

    // ── 1. Delete permanently ────────────────────────────────────────────────

    public function test_delete_permanently_is_refused_for_an_order_that_is_not_in_the_trash(): void
    {
        $product = $this->product(4);
        $order = $this->orderPaidFromWallet($product);

        $this->actingAs($this->admin())->delete(route('admin.orders.force-delete', $order))
            ->assertSessionHas('error', 'Move the order to the Trash first.');

        $this->assertNotNull(Order::find($order->id), 'the live order is still there');
        $this->assertSame(1, $order->items()->count());
        $this->assertSame(4, $product->fresh()->stock_quantity);
        $this->assertEquals(0, $this->balance());
    }

    public function test_an_order_in_the_trash_is_still_deleted_for_good_after_giving_everything_back(): void
    {
        $product = $this->product(4);
        $order = $this->orderPaidFromWallet($product);

        $this->actingAs($this->admin())->delete(route('admin.orders.destroy', $order));
        $this->assertSame(5, $product->fresh()->stock_quantity, 'the Trash returned the piece');
        $this->assertEquals(400, $this->balance(), 'and the wallet credit');

        $this->actingAs($this->admin())->delete(route('admin.orders.force-delete', $order))
            ->assertSessionHas('success');

        $this->assertNull(Order::withTrashed()->find($order->id));
    }

    // ── 2. Reopening a cancelled order ───────────────────────────────────────

    public function test_reopening_a_cancelled_order_spends_its_wallet_credit_again(): void
    {
        $product = $this->product(4);
        $order = $this->orderPaidFromWallet($product);

        $this->move($order, 'cancelled');
        $this->assertEquals(400, $this->balance());

        $this->setStatus($order, 'processing')->assertSessionHas('success');

        $order = $order->fresh();
        $this->assertSame('processing', $order->status);
        $this->assertEquals(0, $this->balance(), 'she has the discounted order again, so not the credit as well');
        $this->assertNull($order->wallet_refunded_at, 'ready to be refunded once more');
        $this->assertSame(4, $product->fresh()->stock_quantity);

        // Cancelled a second time, it comes back a second time, and only once.
        $this->move($order, 'cancelled');
        $this->move($order, 'cancelled');
        $this->assertEquals(400, $this->balance());
        $this->assertSame(
            ['credit', 'spend', 'refund', 'spend', 'refund'],
            \App\Models\WalletTransaction::orderBy('id')->pluck('type')->all(),
        );
    }

    public function test_reopening_is_refused_when_the_refunded_credit_was_spent_elsewhere(): void
    {
        $product = $this->product(4);
        $order = $this->orderPaidFromWallet($product);
        $this->move($order, 'cancelled');

        // The credit went on another order since.
        app(WalletService::class)->adjust(self::PHONE, -400);

        $this->setStatus($order, 'confirmed')
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'was not reopened')
                && str_contains($m, 'wallet') && str_contains($m, money(400)));

        $order = $order->fresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertNotNull($order->wallet_refunded_at);
        $this->assertTrue((bool) $order->stock_restored);
        $this->assertSame(5, $product->fresh()->stock_quantity, 'the piece stays on the shelf');
        $this->assertEquals(0, $this->balance());
        $this->assertSame(0, $order->history()->where('status', 'confirmed')->count());
    }

    public function test_reopening_is_refused_when_the_piece_was_sold_meanwhile_and_stock_never_goes_negative(): void
    {
        $product = $this->product(0);
        $order = $this->order($product);
        $this->move($order, 'cancelled');
        $this->assertSame(1, $product->fresh()->stock_quantity);

        // Somebody else bought it.
        $this->sellOut($product);

        $this->setStatus($order, 'processing')
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Not enough stock to reopen')
                && str_contains($m, $product->name));

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertTrue((bool) $order->fresh()->stock_restored);
    }

    public function test_an_order_cannot_come_out_of_the_trash_onto_stock_that_was_sold(): void
    {
        $product = $this->product(0);
        $order = $this->order($product);

        $this->actingAs($this->admin())->delete(route('admin.orders.destroy', $order));
        $this->assertSoftDeleted($order);
        $this->assertSame(1, $product->fresh()->stock_quantity);

        $this->sellOut($product);

        $this->post(route('admin.orders.restore', $order))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'was not restored') && str_contains($m, $product->name));

        $this->assertSoftDeleted($order);
        $this->assertSame(0, $product->fresh()->stock_quantity);

        // Back on the shelf, it comes out of the Trash and takes its piece.
        Product::whereKey($product->id)->update(['stock_quantity' => 1, 'in_stock' => true]);
        $this->post(route('admin.orders.restore', $order))->assertSessionHas('success');
        $this->assertNotSoftDeleted($order);
        $this->assertSame(0, $product->fresh()->stock_quantity);
    }

    public function test_reopening_takes_the_refunded_points_again_or_is_refused_without_them(): void
    {
        $customer = Customer::create(['name' => 'Buyer', 'phone' => self::PHONE, 'points' => 0]);
        $order = $this->order($this->product(4), 1, [
            'customer_id' => $customer->id, 'points_redeemed' => 50, 'points_discount' => 50,
            'discount' => 50, 'total' => 950,
        ]);

        $this->move($order, 'cancelled');
        $this->assertSame(50, (int) $customer->fresh()->points);

        $this->setStatus($order, 'processing')->assertSessionHas('success');
        $this->assertSame(0, (int) $customer->fresh()->points);
        $this->assertSame(50, (int) $order->fresh()->points_redeemed);

        $this->move($order, 'cancelled');
        $this->assertSame(50, (int) $customer->fresh()->points, 'refunded again, once');

        // She spends them on something else, then the order is reopened.
        $customer->fresh()->update(['points' => 10]);

        $this->setStatus($order, 'processing')
            ->assertSessionHas('error', fn ($m) => str_contains($m, '40 points short'));
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(10, (int) $customer->fresh()->points);
    }

    public function test_a_courier_delivery_on_a_cancelled_order_goes_through_and_says_what_it_could_not_take_back(): void
    {
        Log::spy();

        $product = $this->product(0);
        $order = $this->orderPaidFromWallet($product);
        $this->move($order, 'cancelled');

        // The shop sold the restocked piece and the customer spent the credit —
        // and then the rider delivered the parcel after all.
        $this->sellOut($product);
        app(WalletService::class)->adjust(self::PHONE, -400);

        $moved = app(TransitionOrderStatus::class)->applyCourierStatus($order->fresh(), 'delivered');

        $this->assertTrue($moved);
        $order = $order->fresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame(0, $product->fresh()->stock_quantity, 'the count stops at zero');
        $this->assertFalse((bool) $order->stock_restored);
        $this->assertEquals(0, $this->balance());

        $note = $order->history()->where('note', 'like', '%not everything could be taken back%')->value('note');
        $this->assertNotNull($note);
        $this->assertStringContainsString($product->name, $note);
        $this->assertStringContainsString('wallet credit', $note);
        $this->assertStringContainsString(money(400), $note);

        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains((string) $m, 'reopened with shortfalls'))->once();
    }

    public function test_a_courier_delivery_on_a_cancelled_order_takes_everything_back_when_it_is_there(): void
    {
        $product = $this->product(0);
        $order = $this->orderPaidFromWallet($product);
        $this->move($order, 'cancelled');

        app(TransitionOrderStatus::class)->applyCourierStatus($order->fresh(), 'delivered');

        $order = $order->fresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertNull($order->wallet_refunded_at);
        $this->assertSame(0, $order->history()->where('note', 'like', '%could not%')->count());
    }

    /** Steadfast keys, and a Steadfast that accepts each booking in turn. */
    protected function steadfast(int ...$consignments): void
    {
        Setting::put('integrations', [
            'steadfast_base_url' => 'https://portal.steadfast.com.bd/api/v1',
            'steadfast_api_key' => 'k', 'steadfast_secret_key' => 's',
        ]);

        $sequence = Http::sequence();
        foreach ($consignments as $cid) {
            $sequence->push([
                'status' => 200, 'message' => 'Consignment has been created successfully.',
                'consignment' => ['consignment_id' => $cid, 'tracking_code' => 'TRK'.$cid, 'status' => 'in_review'],
            ], 200);
        }

        Http::fake(['*/create_order' => $sequence, '*' => Http::response([], 200)]);
    }

    protected function bookings(): int
    {
        return Http::recorded()->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/create_order'))->count();
    }

    public function test_booking_a_cancelled_order_again_is_refused_before_the_courier_is_asked(): void
    {
        $this->steadfast(55501, 55502);
        $product = $this->product(0);
        $order = $this->order($product);

        $this->actingAs($this->admin())->post(route('admin.orders.steadfast', $order));
        $this->move($order, 'cancelled');
        $this->sellOut($product);

        $this->actingAs($this->admin())
            ->post(route('admin.orders.steadfast.rebook', $order), ['replaces' => $order->shipment()->first()->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Not enough stock to reopen')
                && str_contains($m, 'Nothing was booked'));

        $this->assertSame(1, $this->bookings(), 'no second consignment was created');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, $product->fresh()->stock_quantity);
    }

    public function test_booking_a_cancelled_order_again_takes_its_wallet_credit_back(): void
    {
        $this->steadfast(55501, 55502);
        $product = $this->product(0);
        $order = $this->orderPaidFromWallet($product);

        $this->actingAs($this->admin())->post(route('admin.orders.steadfast', $order));
        $this->move($order, 'cancelled');
        $this->assertEquals(400, $this->balance());

        $this->actingAs($this->admin())
            ->post(route('admin.orders.steadfast.rebook', $order), ['replaces' => $order->shipment()->first()->id])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'has been taken again'));

        $this->assertSame(2, $this->bookings());
        $this->assertSame('booked', $order->fresh()->status);
        $this->assertEquals(0, $this->balance());
        $this->assertSame(0, $product->fresh()->stock_quantity);
    }

    // ── 3. Orders typed in the admin ─────────────────────────────────────────

    protected function manualOrder(array $lines)
    {
        return $this->actingAs($this->admin())
            ->from(route('admin.orders.create'))
            ->post(route('admin.orders.store-manual'), [
                'name' => 'Phone Buyer', 'phone' => '01812345678',
                'address' => 'Road 9, Banani', 'is_inside_dhaka' => '1',
                'shipping_cost' => 70, 'discount' => 0, 'status' => 'confirmed',
                'lines' => $lines,
            ]);
    }

    public function test_the_same_piece_on_two_lines_cannot_sell_the_last_one_twice(): void
    {
        $product = $this->product(1);

        $this->manualOrder([
            ['product_id' => $product->id, 'qty' => 1, 'price' => null],
            ['product_id' => $product->id, 'qty' => 1, 'price' => 900],
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'Only 1 of "'.$product->name.'" left')
            && str_contains($m, '2 across its lines'));

        $this->assertSame(0, Order::count());
        $this->assertSame(1, $product->fresh()->stock_quantity);
    }

    public function test_the_same_piece_on_two_lines_is_taken_once_per_line_when_there_is_enough(): void
    {
        $product = $this->product(2);

        $this->manualOrder([
            ['product_id' => $product->id, 'qty' => 1, 'price' => null],
            ['product_id' => $product->id, 'qty' => 1, 'price' => 900],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $order = Order::sole();
        $this->assertSame(2, $order->items()->count(), 'each line keeps its own price');
        $this->assertEquals(1900, (float) $order->subtotal);
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertFalse((bool) $product->fresh()->in_stock);
    }

    public function test_the_same_option_on_two_lines_is_counted_together(): void
    {
        $product = $this->product(1, ['has_variants' => true]);
        $variant = ProductVariant::create([
            'product_id' => $product->id, 'sku' => 'RING-7', 'attributes' => ['Size' => '7'],
            'stock_quantity' => 1, 'is_active' => true,
        ]);

        $this->manualOrder([
            ['product_id' => $product->id, 'variant_id' => $variant->id, 'qty' => 1],
            ['product_id' => $product->id, 'variant_id' => $variant->id, 'qty' => 1],
        ])->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(1, $variant->fresh()->stock_quantity);
    }

    public function test_a_product_with_options_is_refused_without_one(): void
    {
        $product = $this->product(3, ['has_variants' => true]);
        ProductVariant::create([
            'product_id' => $product->id, 'sku' => 'RING-8', 'attributes' => ['Size' => '8'],
            'stock_quantity' => 3, 'is_active' => true,
        ]);

        $this->manualOrder([['product_id' => $product->id, 'qty' => 1, 'price' => null]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, $product->name) && str_contains($m, 'has options'));

        $this->assertSame(0, Order::count());
        $this->assertSame(3, $product->fresh()->stock_quantity);
    }

    // ── 4. Amending an order ─────────────────────────────────────────────────

    protected function amend(Order $order, array $payload)
    {
        $item = $order->items()->first();

        return $this->actingAs($this->admin())->post(route('admin.orders.amend', $order), $payload + [
            'items' => [['id' => $item->id, 'price' => 1000, 'quantity' => (int) $item->quantity]],
            'shipping_cost' => (float) $order->shipping_cost,
            'discount' => (float) $order->discount,
        ]);
    }

    public function test_raising_a_quantity_past_the_stock_is_refused(): void
    {
        $product = $this->product(1);
        $order = $this->order($product);
        $item = $order->items()->first();

        $this->amend($order, ['items' => [['id' => $item->id, 'price' => 1000, 'quantity' => 3]]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Not enough stock for "'.$product->name.'"')
                && str_contains($m, 'needs 2 more') && str_contains($m, 'only 1 is left'));

        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertSame(1, (int) $item->fresh()->quantity);
        $this->assertEquals(1000, (float) $order->fresh()->total);

        // What the shelf does hold can still be added.
        $this->amend($order, ['items' => [['id' => $item->id, 'price' => 1000, 'quantity' => 2]]])
            ->assertSessionHas('success');
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertSame(2, (int) $item->fresh()->quantity);
    }

    public function test_adding_a_piece_that_is_not_in_stock_is_refused_and_nothing_else_is_saved(): void
    {
        $product = $this->product(4);
        $other = $this->product(1);
        $order = $this->order($product);
        $item = $order->items()->first();

        $this->amend($order, [
            'items' => [['id' => $item->id, 'price' => 1000, 'quantity' => 2]],
            'new_lines' => [['product_id' => $other->id, 'qty' => 2]],
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'Not enough stock for "'.$other->name.'"'));

        $this->assertSame(1, $order->items()->count());
        $this->assertSame(1, (int) $item->fresh()->quantity, 'the quantity change on the other line was undone too');
        $this->assertSame(4, $product->fresh()->stock_quantity);
        $this->assertSame(1, $other->fresh()->stock_quantity);
    }

    public function test_the_discount_cannot_be_lowered_below_the_wallet_credit_already_spent(): void
    {
        $order = $this->orderPaidFromWallet($this->product(4));

        $this->amend($order, ['discount' => 0])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'The discount cannot go below '.money(400)));

        $order = $order->fresh();
        $this->assertEquals(400, (float) $order->discount);
        $this->assertEquals(600, (float) $order->total);

        // More discount on top of the credit is still hers to give.
        $this->amend($order, ['discount' => 500])->assertSessionHas('success');
        $this->assertEquals(500, (float) $order->fresh()->discount);
        $this->assertEquals(500, (float) $order->fresh()->total);
    }

    public function test_the_discount_floor_counts_points_and_holds_while_the_order_is_cancelled(): void
    {
        $customer = Customer::create(['name' => 'Buyer', 'phone' => self::PHONE, 'points' => 0]);
        $order = $this->order($this->product(4), 1, [
            'customer_id' => $customer->id, 'points_redeemed' => 50, 'points_discount' => 50,
            'discount' => 150, 'total' => 850,
        ]);

        $this->amend($order, ['discount' => 20])
            ->assertSessionHas('error', fn ($m) => str_contains($m, money(50)));
        $this->amend($order, ['discount' => 50])->assertSessionHas('success');

        // Cancelled, the points are back with her — but reopening takes them
        // again, so the discount they paid for has to still be there.
        $this->move($order, 'cancelled');
        $this->amend($order->fresh(), ['discount' => 0])->assertSessionHas('error');
        $this->assertEquals(50, (float) $order->fresh()->discount);
    }

    public function test_the_discount_can_be_corrected_on_a_live_order_whose_credit_could_not_be_taken_back(): void
    {
        $product = $this->product(0);
        $order = $this->orderPaidFromWallet($product);
        $this->move($order, 'cancelled');
        app(WalletService::class)->adjust(self::PHONE, -400);
        app(TransitionOrderStatus::class)->handle($order->fresh(), 'shipped', null, 'Courier', force: true);

        // Live again, discounted by credit the customer has since spent.
        $order = $order->fresh();
        $this->assertNotNull($order->wallet_refunded_at);

        $this->amend($order, ['discount' => 0])->assertSessionHas('success');
        $this->assertEquals(1000, (float) $order->fresh()->total);
    }
}
