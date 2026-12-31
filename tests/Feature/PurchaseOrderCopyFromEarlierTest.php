<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Add from earlier PO" (2026-12-07): while writing a purchase order the owner
 * can browse earlier POs and copy their line items in. The form talks to two
 * JSON endpoints: a searchable list of earlier POs and one PO's items.
 */
class PurchaseOrderCopyFromEarlierTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'owner@test.local'],
            ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => 'admin'],
        );
    }

    protected function po(Supplier $supplier, string $number, array $items, array $extra = []): PurchaseOrder
    {
        $po = PurchaseOrder::create(array_merge(['supplier_id' => $supplier->id, 'status' => 'received', 'po_number' => $number, 'currency' => 'USD'], $extra));
        foreach ($items as $item) {
            $po->items()->create($item);
        }

        return $po;
    }

    public function test_the_form_offers_the_picker(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.purchase-orders.create'))
            ->assertOk()
            ->assertSee('Add from earlier PO')
            ->assertSee('purchase-orders-earlier', false);
    }

    public function test_earlier_lists_pos_newest_first_and_leaves_out_the_current_and_empty_ones(): void
    {
        $s = Supplier::create(['name' => 'Yiwu Jewels']);
        $old = $this->po($s, 'PO-OLD', [['product_name' => 'Pearl studs', 'qty' => 10, 'unit_cost' => 1]], ['ordered_at' => '2026-09-01']);
        $new = $this->po($s, 'PO-NEW', [['product_name' => 'Gold hoops', 'qty' => 5, 'unit_cost' => 2]], ['ordered_at' => '2026-11-01']);
        $this->po($s, 'PO-EMPTY', [], ['ordered_at' => '2026-11-15']);
        $current = $this->po($s, 'PO-CURRENT', [['product_name' => 'Anklet', 'qty' => 1, 'unit_cost' => 1]], ['ordered_at' => '2026-12-01']);

        $this->actingAs($this->admin())
            ->getJson(route('admin.purchase-orders.earlier', ['except' => $current->id]))
            ->assertOk()
            ->assertJsonPath('results.*.po_number', ['PO-NEW', 'PO-OLD'])
            ->assertJsonPath('results.0.supplier', 'Yiwu Jewels')
            ->assertJsonPath('results.0.items_count', 1)
            ->assertJsonPath('results.0.items_url', route('admin.purchase-orders.items', $new));
    }

    public function test_earlier_searches_po_number_supplier_and_product(): void
    {
        $a = Supplier::create(['name' => 'Yiwu Jewels']);
        $b = Supplier::create(['name' => 'Guangzhou Silver']);
        $this->po($a, 'PO-202610-AAAA', [['product_name' => 'Pearl studs', 'sku' => 'PS-1', 'qty' => 10, 'unit_cost' => 1]]);
        $this->po($b, 'PO-202611-BBBB', [['product_name' => 'Gold hoops', 'qty' => 5, 'unit_cost' => 2]]);

        $admin = $this->admin();
        $this->actingAs($admin)->getJson(route('admin.purchase-orders.earlier', ['q' => 'BBBB']))
            ->assertJsonPath('results.*.po_number', ['PO-202611-BBBB']);
        $this->actingAs($admin)->getJson(route('admin.purchase-orders.earlier', ['q' => 'yiwu']))
            ->assertJsonPath('results.*.po_number', ['PO-202610-AAAA']);
        $this->actingAs($admin)->getJson(route('admin.purchase-orders.earlier', ['q' => 'hoops']))
            ->assertJsonPath('results.*.po_number', ['PO-202611-BBBB']);
        $this->actingAs($admin)->getJson(route('admin.purchase-orders.earlier', ['q' => 'PS-1']))
            ->assertJsonPath('results.*.po_number', ['PO-202610-AAAA']);
        $this->actingAs($admin)->getJson(route('admin.purchase-orders.earlier', ['supplier' => $b->id]))
            ->assertJsonPath('results.*.po_number', ['PO-202611-BBBB']);
        $this->actingAs($admin)->getJson(route('admin.purchase-orders.earlier', ['q' => '%']))
            ->assertJsonCount(0, 'results');
    }

    public function test_items_come_back_as_fresh_copies_ready_for_the_form(): void
    {
        $s = Supplier::create(['name' => 'Yiwu Jewels']);
        $po = $this->po($s, 'PO-X', [
            [
                'product_name' => 'Pearl drop earrings', 'sku' => 'PDE', 'qty' => 60, 'unit_cost' => 2.5, 'target_price' => 2.2,
                'received_qty' => 58, 'product_link' => 'https://example.test/p', 'image_url' => 'https://example.test/i.jpg',
                'attribute_names' => ['Color'],
                'variants' => [['attrs' => ['Color' => 'Gold'], 'qty' => 40], ['attrs' => ['Color' => 'Silver'], 'qty' => 20]],
            ],
            // Saved without variant rows: comes back as one plain row holding its qty.
            ['product_name' => 'Gift box', 'qty' => 25, 'unit_cost' => 0.4, 'received_qty' => 25],
        ], ['currency' => 'CNY']);

        $this->actingAs($this->admin())
            ->getJson(route('admin.purchase-orders.items', $po))
            ->assertOk()
            ->assertJsonPath('currency', 'CNY')
            ->assertJsonPath('items.0.product_name', 'Pearl drop earrings')
            ->assertJsonPath('items.0.unit_cost', 2.5)
            ->assertJsonPath('items.0.received_qty', 0)
            ->assertJsonPath('items.0.variants.1', ['attrs' => ['Color' => 'Silver'], 'qty' => 20])
            ->assertJsonPath('items.1.received_qty', 0)
            ->assertJsonPath('items.1.variants', [['attrs' => [], 'qty' => 25]]);
    }

    public function test_copied_items_save_into_the_new_po_unchanged(): void
    {
        $s = Supplier::create(['name' => 'Yiwu Jewels']);
        $old = $this->po($s, 'PO-X', [[
            'product_name' => 'Pearl drop earrings', 'qty' => 60, 'unit_cost' => 2.5, 'received_qty' => 60,
            'attribute_names' => ['Color'],
            'variants' => [['attrs' => ['Color' => 'Gold'], 'qty' => 40], ['attrs' => ['Color' => 'Silver'], 'qty' => 20]],
        ]]);

        $admin = $this->admin();
        $copied = $this->actingAs($admin)->getJson(route('admin.purchase-orders.items', $old))->json('items.0');

        // What the form posts for a copied row.
        $this->actingAs($admin)->postJson(route('admin.purchase-orders.store'), [
            'supplier_id' => $s->id, 'status' => 'pending', 'currency' => 'USD',
            'items' => [[
                'product_name' => $copied['product_name'],
                'unit_cost' => $copied['unit_cost'],
                'attribute_names_json' => json_encode($copied['attribute_names']),
                'variants_json' => json_encode($copied['variants']),
            ]],
        ])->assertOk();

        $new = PurchaseOrder::whereKeyNot($old->id)->sole();
        $item = $new->items()->sole();
        $this->assertSame(60, $item->qty);
        $this->assertSame(0, $item->received_qty);
        $this->assertSame(['Color'], $item->attribute_names);
        $this->assertSame(150.0, (float) $new->total_cost);
    }

    public function test_the_endpoints_are_admin_only(): void
    {
        $s = Supplier::create(['name' => 'Yiwu Jewels']);
        $po = $this->po($s, 'PO-X', [['product_name' => 'Pearl studs', 'qty' => 1, 'unit_cost' => 1]]);

        $this->getJson(route('admin.purchase-orders.earlier'))->assertRedirect();
        $this->getJson(route('admin.purchase-orders.items', $po))->assertRedirect();
    }

    /**
     * Alibaba shows the server a captcha, so the form offers a bookmark that
     * copies the product from the owner's own browser (2026-12-07). Its code
     * is percent-encoded so a bookmark keeps its % and # intact.
     */
    public function test_the_form_offers_the_alibaba_bookmark(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.purchase-orders.create'))
            ->assertOk()
            ->assertSee('Copy to NoyChoy PO')
            ->getContent();

        $this->assertMatchesRegularExpression('/href="javascript:%28function/', $html);
        preg_match('/href="(javascript:[^"]+)"/', $html, $m);
        $code = rawurldecode(html_entity_decode(substr($m[1], 11), ENT_QUOTES));
        $this->assertStringContainsString('NOYCHOY-PO:', $code);
        $this->assertStringContainsString('productLadderPrices', $code);
        $this->assertStringNotContainsString("\n", $code);
    }
}
