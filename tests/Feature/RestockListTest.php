<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\RestockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseOrderPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Owner, 2026-12-23: "create a PO from existing product list even if it doesn't
 * have any Alibaba link" and "add product to restock list from dashboard which
 * are low in stock; later I should be able to add product from that list".
 */
class RestockListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function user(string $role = 'admin'): User
    {
        return User::firstOrCreate(['email' => $role.'@test.local'], ['name' => $role, 'password' => bcrypt('x'), 'role' => $role]);
    }

    protected function product(string $name, int $stock = 10, array $extra = []): Product
    {
        return Product::create($extra + [
            'name' => $name, 'slug' => Str::slug($name), 'status' => 'published', 'price' => 1000,
            'manage_stock' => true, 'stock_quantity' => $stock, 'in_stock' => $stock > 0,
        ]);
    }

    protected function payload(Supplier $s, array $lines, array $extra = []): array
    {
        return $extra + [
            'supplier_id' => $s->id, 'status' => 'pending', 'currency' => 'USD',
            'items' => array_map(fn ($l) => $l + [
                'unit_cost' => 1, 'attribute_names_json' => '[]', 'variants_json' => json_encode([['attrs' => (object) [], 'qty' => 5]]),
            ], $lines),
        ];
    }

    public function test_a_product_with_no_supplier_link_goes_onto_a_po(): void
    {
        $p = $this->product('Pearl Ring', 1, ['sku' => 'PR-1', 'cost_price' => 244]);
        $s = Supplier::create(['name' => 'Yiwu']);

        $row = $this->actingAs($this->user())
            ->getJson(route('admin.purchase-orders.products', ['q' => 'pr-1', 'currency' => 'USD', 'rate' => 122]))
            ->assertOk()->assertJsonCount(1, 'results')->json('results.0.item');
        $this->assertSame([$p->id, 'Pearl Ring', 'PR-1', ''], [$row['product_id'], $row['product_name'], $row['sku'], $row['product_link']]);
        $this->assertEquals(2, $row['unit_cost']);   // ৳244 at 122

        $this->postJson(route('admin.purchase-orders.store'), $this->payload($s, [
            ['product_id' => $p->id, 'product_name' => 'Pearl Ring', 'product_link' => '', 'image_url' => ''],
        ]))->assertOk();

        $line = PurchaseOrder::firstOrFail()->items()->firstOrFail();
        $this->assertSame([$p->id, 5, null], [$line->product_id, $line->qty, $line->product_link]);
        $this->get(route('admin.purchase-orders.edit', $line->purchase_order_id))->assertOk()->assertSee('Add from your products');
        $this->get(route('admin.purchase-orders.pdf', $line->purchase_order_id))->assertOk();
    }

    public function test_the_last_paid_price_and_link_come_from_an_earlier_po(): void
    {
        $p = $this->product('Gold Hoops', 1, ['cost_price' => 900]);
        $s = Supplier::create(['name' => 'Yiwu']);
        $po = PurchaseOrder::create(['supplier_id' => $s->id, 'currency' => 'USD', 'exchange_rate' => 100, 'status' => 'received']);
        $po->items()->create(['product_name' => 'gold hoops', 'qty' => 5, 'unit_cost' => 3.5, 'product_link' => 'https://alibaba.com/x']);

        $this->actingAs($this->user());
        $item = $this->getJson(route('admin.purchase-orders.products', ['name' => 'GOLD HOOPS']))->json('results.0.item');
        $this->assertEquals(3.5, $item['unit_cost']);
        $this->assertSame('https://alibaba.com/x', $item['product_link']);

        // Another currency: the dollar price does not apply; the taka cost does.
        $this->assertEquals(900, $this->getJson(route('admin.purchase-orders.products', ['currency' => 'BDT']))->json('results.0.item.unit_cost'));
    }

    public function test_variants_come_along_one_row_each(): void
    {
        $p = $this->product('Band', 4, ['has_variants' => true]);
        foreach ([['Size' => '6'], ['Size' => '7']] as $attrs) {
            $p->variants()->create(['attributes' => $attrs, 'stock_quantity' => 2, 'is_active' => true]);
        }
        $p->variants()->create(['attributes' => ['Size' => '8'], 'stock_quantity' => 0, 'is_active' => false]);

        $item = $this->actingAs($this->user())->getJson(route('admin.purchase-orders.products'))->json('results.0.item');

        $this->assertSame(['Size'], $item['attribute_names']);
        $this->assertSame([['attrs' => ['Size' => '6'], 'qty' => 1], ['attrs' => ['Size' => '7'], 'qty' => 1]], $item['variants']);
    }

    public function test_the_picker_lists_low_stock_and_the_restock_list(): void
    {
        $low = $this->product('Low', 1);
        $this->product('Plenty', 50);
        $kept = $this->product('Kept', 40);
        RestockItem::add([$kept->id]);

        $this->actingAs($this->user());
        $this->getJson(route('admin.purchase-orders.products', ['list' => 'low']))->assertJsonPath('results.*.id', [$low->id]);
        $this->getJson(route('admin.purchase-orders.products', ['list' => 'restock']))->assertJsonPath('results.*.id', [$kept->id]);
        $this->getJson(route('admin.purchase-orders.products', ['q' => '%']))->assertJsonCount(0, 'results');
    }

    public function test_the_dashboard_adds_a_low_product_once(): void
    {
        $p = $this->product('Nearly Gone', 1);

        $this->actingAs($this->user())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Add Nearly Gone to the restock list');
        $this->postJson(route('admin.restock.store'), ['product_id' => $p->id])->assertOk()->assertJson(['ok' => true, 'waiting' => 1]);
        $this->postJson(route('admin.restock.store'), ['product_id' => $p->id])->assertOk()->assertJson(['waiting' => 1]);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Add Nearly Gone to the restock list')->assertSee('On the restock list');
        $this->get(route('admin.restock.index'))->assertOk()->assertSee('Nearly Gone')->assertSee('To order');
    }

    public function test_the_low_stock_card_shows_eight_and_holds_the_rest_behind_show_all(): void
    {
        foreach (range(1, 10) as $i) {
            $this->product("Piece $i", 1);
        }

        $this->actingAs($this->user())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Show all 10')->assertSee('Add Piece 10 to the restock list');
    }

    public function test_a_listed_product_follows_its_purchase_order(): void
    {
        $a = $this->product('A', 1);
        $b = $this->product('B', 1);
        RestockItem::add([$a->id, $b->id]);
        $s = Supplier::create(['name' => 'Yiwu']);
        $line = fn (Product $p) => ['product_id' => $p->id, 'product_name' => $p->name];
        $waiting = fn () => RestockItem::waiting()->orderBy('product_id')->pluck('product_id')->all();

        $this->actingAs($this->user())
            ->postJson(route('admin.purchase-orders.store'), $this->payload($s, [$line($a), $line($b)]))->assertOk();
        $po = PurchaseOrder::firstOrFail();
        $this->assertSame([], $waiting());
        $this->get(route('admin.restock.index'))->assertSee('On order')->assertSee($po->po_number);

        // Taken off the order: back to be ordered.
        $this->putJson(route('admin.purchase-orders.update', $po), $this->payload($s, [$line($a)]))->assertOk();
        $this->assertSame([$b->id], $waiting());

        // Cancelled: back too. Reopened: covered again.
        $this->post(route('admin.purchase-orders.status', $po), ['status' => 'cancelled']);
        $this->assertSame([$a->id, $b->id], $waiting());
        $this->post(route('admin.purchase-orders.status', $po), ['status' => 'ordered']);
        $this->assertSame([$b->id], $waiting());

        // Received: done with. B was never ordered, so it stays.
        $this->post(route('admin.purchase-orders.status', $po), ['status' => 'received']);
        $this->assertSame([$b->id], RestockItem::pluck('product_id')->all());

        // Listed again after it arrived: re-saving the old order leaves it alone.
        RestockItem::add([$a->id]);
        $this->putJson(route('admin.purchase-orders.update', $po), $this->payload($s, [$line($a)], ['status' => 'received']))->assertOk();
        $this->assertSame([$a->id, $b->id], $waiting());
    }

    public function test_deleting_the_order_puts_its_products_back(): void
    {
        $p = $this->product('A', 1);
        RestockItem::add([$p->id]);
        $s = Supplier::create(['name' => 'Yiwu']);
        $this->actingAs($this->user())
            ->postJson(route('admin.purchase-orders.store'), $this->payload($s, [['product_id' => $p->id, 'product_name' => 'A']]))->assertOk();
        $this->assertSame(0, RestockItem::waiting()->count());

        $this->delete(route('admin.purchase-orders.destroy', PurchaseOrder::firstOrFail()));
        $this->assertSame(1, RestockItem::waiting()->count());
    }

    public function test_the_product_list_adds_in_bulk_and_starts_a_po(): void
    {
        $a = $this->product('Alpha Ring', 1);
        $b = $this->product('Beta Ring', 1);
        RestockItem::add([$a->id]);

        $this->actingAs($this->user('manager'))
            ->post(route('admin.products.bulk'), ['action' => 'restock', 'ids' => [$a->id, $b->id]])
            ->assertSessionHas('success', '1 product(s) added to the restock list. 1 already on it.');

        $to = $this->post(route('admin.products.bulk'), ['action' => 'purchase_order', 'ids' => [$b->id, $a->id]])->assertRedirect()->headers->get('Location');
        $items = $this->get($to)->assertOk()->viewData('initialItems');
        $this->assertSame(['Beta Ring', 'Alpha Ring'], array_column($items, 'product_name'));

        $items = $this->get(route('admin.purchase-orders.create', ['products' => [$a->id, 999999]]))->assertOk()->viewData('initialItems');
        $this->assertSame([$a->id], array_column($items, 'product_id'));
    }

    public function test_an_unknown_product_id_does_not_fail_the_save(): void
    {
        $s = Supplier::create(['name' => 'Yiwu']);
        $this->actingAs($this->user())
            ->postJson(route('admin.purchase-orders.store'), $this->payload($s, [['product_id' => 987654, 'product_name' => 'Gone']]))->assertOk();
        $this->assertNull(PurchaseOrder::firstOrFail()->items()->firstOrFail()->product_id);
    }

    public function test_staff_cannot_use_it(): void
    {
        $p = $this->product('Nearly Gone', 1);
        $this->actingAs($this->user('staff'));
        $this->get(route('admin.restock.index'))->assertForbidden();
        $this->postJson(route('admin.restock.store'), ['product_id' => $p->id])->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('to the restock list');
    }

    public function test_our_own_photo_is_read_from_the_disk_for_the_pdf(): void
    {
        Storage::fake('public');
        Http::fake();
        $img = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($img);
        Storage::disk('public')->put('products/ring.jpg', ob_get_clean());
        $s = Supplier::create(['name' => 'Yiwu']);
        $po = PurchaseOrder::create(['supplier_id' => $s->id]);
        $po->items()->create(['product_name' => 'Ring', 'qty' => 1, 'image_url' => Storage::disk('public')->url('products/ring.jpg')]);

        $this->assertNotEmpty(app(PurchaseOrderPdf::class)->make($po)->output());
        Http::assertNothingSent();
    }
}
