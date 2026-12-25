<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Catalogue → Returns (owner, 2026-12-25): every product, sortable by times
 * returned and return rate, for any window. Frozen at 4 pm in Dhaka.
 */
class ProductReturnsTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', 'UTC'));
        Setting::flushMemo();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function product(string $name, array $attrs = []): Product
    {
        return Product::create(array_merge([
            'name' => $name, 'slug' => 'p-'.(++$this->seq), 'price' => 1000,
            'manage_stock' => true, 'stock_quantity' => 5, 'status' => 'published',
        ], $attrs));
    }

    /** @param array<int, Product> $pieces */
    protected function order(string $status, array $pieces, ?string $courier = null, ?Carbon $at = null): Order
    {
        $n = 80000 + (++$this->seq);
        $order = Order::create([
            'order_number' => (string) $n, 'customer_name' => 'Buyer', 'customer_phone' => '017100'.$n,
            'shipping_address' => 'House 4', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
            'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $status, 'source' => 'web',
        ]);
        foreach ($pieces as $p) {
            $order->items()->create(['product_id' => $p->id, 'name' => $p->name, 'price' => 1000, 'quantity' => 1, 'subtotal' => 1000]);
        }
        if ($courier) {
            Shipment::create(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => 'C'.$n, 'cod_amount' => 1000, 'status' => $courier]);
        }
        DB::table('orders')->where('id', $order->id)->update(['created_at' => $at ?? now()->subDays(2)]);

        return $order;
    }

    protected function open(array $query = [], string $role = 'admin'): TestResponse
    {
        $user = User::firstOrCreate(['email' => $role.'@b.test'], ['name' => $role, 'password' => bcrypt('x'), 'role' => $role]);

        return $this->actingAs($user)->get(route('admin.products.returns', $query));
    }

    /** @return array<int, string> */
    protected function names(TestResponse $page): array
    {
        return $page->assertOk()->viewData('rows')->map(fn ($r) => $r['product']->name)->all();
    }

    protected function row(TestResponse $page, string $name): array
    {
        return $page->assertOk()->viewData('rows')->first(fn ($r) => $r['product']->name === $name);
    }

    public function test_it_counts_what_the_courier_brought_back_and_nothing_else(): void
    {
        $ring = $this->product('Ring');
        $studs = $this->product('Studs');

        $this->order('delivered', [$ring], 'delivered');
        $this->order('cancelled', [$ring], 'partial_delivered');
        $this->order('cancelled', [$ring, $studs], 'cancelled');
        $this->order('returned', [$ring]);
        $this->order('partially_delivered', [$ring, $ring], 'partial_delivered');   // two sizes, one piece
        $this->order('cancelled', [$ring]);                                         // never booked
        $this->order('cancelled', [$ring], 'in_review');                            // booked, then called off
        $this->order('shipped', [$ring], 'pending');                                // still out

        $page = $this->open();
        $row = $this->row($page, 'Ring');

        $this->assertSame([1, 4, 3, 2, 5], [$row['delivered'], $row['came_back'], $row['alone'], $row['cancelled'], $row['parcels']]);
        $this->assertEquals(80.0, $row['rate']);
        $this->assertFalse($row['few']);
        $this->assertSame(0, $this->row($page, 'Studs')['alone']);
        $this->assertSame(['delivered' => 1, 'came_back' => 4, 'cancelled' => 2, 'parcels' => 5], array_diff_key($page->viewData('shop'), ['rate' => 1]));
        $page->assertSee('80%')->assertSee('1 with other pieces')->assertSee('only 1 parcel');
    }

    public function test_only_the_current_consignment_decides(): void
    {
        $ring = $this->product('Ring');
        $order = $this->order('cancelled', [$ring], 'cancelled');
        $order->shipments()->update(['superseded_at' => now()]);
        Shipment::create(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => 'NEW', 'cod_amount' => 1000, 'status' => 'in_review']);

        $this->assertSame(0, $this->row($this->open(), 'Ring')['came_back']);
    }

    public function test_every_product_is_listed_and_a_deleted_one_only_if_it_was_ordered(): void
    {
        $this->product('Never sold');
        $this->product('Hidden', ['status' => 'draft']);
        $gone = $this->product('Gone but ordered');
        $this->order('returned', [$gone]);
        $gone->delete();
        $this->product('Gone')->delete();

        $page = $this->open();

        $this->assertSame(['Gone but ordered', 'Hidden', 'Never sold'], $this->names($page));
        $page->assertSee('Deleted')->assertSee('Draft');
    }

    public function test_it_sorts_by_times_returned_and_by_rate_with_thin_pieces_after(): void
    {
        $often = $this->product('Often');      // 3 of 13
        $badly = $this->product('Badly');      // 2 of 5
        $once = $this->product('Once');        // 1 of 1
        $this->product('Unsold');
        foreach (range(1, 10) as $i) {
            $this->order('delivered', [$often]);
        }
        foreach (range(1, 3) as $i) {
            $this->order('returned', [$often]);
            $this->order('delivered', [$badly]);
        }
        $this->order('returned', [$badly]);
        $this->order('returned', [$badly]);
        $this->order('returned', [$once]);

        $this->assertSame(['Often', 'Badly', 'Once', 'Unsold'], $this->names($this->open()));
        $this->assertSame(['Unsold', 'Once', 'Badly', 'Often'], $this->names($this->open(['sort' => 'came_back', 'dir' => 'asc'])));
        $this->assertSame(['Badly', 'Often', 'Once', 'Unsold'], $this->names($this->open(['sort' => 'rate'])));
        $this->assertSame(['Often', 'Badly', 'Once', 'Unsold'], $this->names($this->open(['sort' => 'rate', 'dir' => 'asc'])));
        $this->assertSame(['Often', 'Badly', 'Once', 'Unsold'], $this->names($this->open(['sort' => 'nonsense', 'dir' => 'x'])));
    }

    public function test_the_window_filters_by_the_day_the_order_was_placed(): void
    {
        $ring = $this->product('Ring');
        $this->order('returned', [$ring], null, now()->subDays(3));
        $this->order('returned', [$ring], null, now()->subDays(20));
        $this->order('returned', [$ring], null, now()->subDays(200));
        // 1 Nov, 2 am in Dhaka: still 31 October in UTC.
        $this->order('returned', [$ring], null, Carbon::parse('2026-10-31 20:00:00', 'UTC'));

        $count = fn (array $q) => $this->row($this->open($q), 'Ring')['came_back'];

        $this->assertSame(4, $count([]));                      // lifetime unless asked
        $this->assertSame(4, $count(['period' => 'all']));
        $this->assertSame(1, $count(['period' => '7d']));
        $this->assertSame(2, $count(['period' => '30d']));
        $this->assertSame(0, $count(['period' => 'today']));
        $this->assertSame(1, $count(['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-01']));
        $this->assertSame(0, $count(['period' => 'custom', 'from' => '2026-10-31', 'to' => '2026-10-31']));
    }

    public function test_the_window_and_the_sort_keep_each_other(): void
    {
        $this->product('Ring');
        $page = $this->open(['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30', 'sort' => 'rate', 'dir' => 'asc'])->assertOk();

        $page->assertSee(route('admin.products.returns', ['period' => '7d', 'sort' => 'rate', 'dir' => 'asc']));
        $page->assertSee(route('admin.products.returns', ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30', 'sort' => 'rate', 'dir' => 'desc']));
        $page->assertSee('<input type="hidden" name="sort" value="rate">', false);
    }

    public function test_who_may_open_it(): void
    {
        $this->open([], 'manager')->assertOk();
        $this->assertNotSame(200, $this->open([], 'staff')->status());
    }
}
