<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\RestockItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2 Jan 2027: the products on one purchase order can be split over two.
 * Also that day: typing in the price boxes made the numbers jump about.
 */
class PurchaseOrderSplitTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role = 'admin'): User
    {
        return User::firstOrCreate(['email' => $role.'@test.local'], ['name' => $role, 'password' => bcrypt('x'), 'role' => $role]);
    }

    protected function po(array $extra = []): PurchaseOrder
    {
        $po = PurchaseOrder::create($extra + [
            'po_number' => 'PO-12', 'supplier_id' => Supplier::create(['name' => 'Yiwu'])->id, 'status' => 'ordered',
            'currency' => 'USD', 'exchange_rate' => 122, 'processing_pct' => 10, 'courier_cost' => 20,
            'courier_name' => 'FedEx', 'courier_tracking' => 'SF123', 'ship_to' => 'FRK Cargo', 'notes' => '30% deposit',
            'ordered_at' => '2026-12-20', 'expected_at' => '2027-01-20',
        ]);
        $po->items()->create(['product_name' => 'Pearl ring', 'qty' => 10, 'unit_cost' => 2]);
        $po->items()->create([
            'product_name' => 'Gold hoops', 'qty' => 30, 'unit_cost' => 1.05, 'received_qty' => 4,
            'attribute_names' => ['Color'], 'variants' => [['attrs' => ['Color' => 'Gold'], 'qty' => 30]],
        ]);
        $po->items()->create(['product_name' => 'Chain', 'qty' => 5, 'unit_cost' => 4]);
        $po->recalculateTotal();

        return $po;
    }

    protected function split(PurchaseOrder $po, array $ids, string $role = 'admin', array $extra = [])
    {
        return $this->actingAs($this->user($role))->from(route('admin.purchase-orders.show', $po))
            ->post(route('admin.purchase-orders.split', $po), ['items' => $ids] + $extra);
    }

    public function test_ticked_lines_move_whole_to_a_new_po(): void
    {
        $po = $this->po();
        $hoops = $po->items()->where('product_name', 'Gold hoops')->sole();
        $before = (float) $po->total_cost;

        $response = $this->split($po, [$hoops->id]);

        $new = PurchaseOrder::whereKeyNot($po->id)->sole();
        $response->assertRedirect(route('admin.purchase-orders.show', $new))->assertSessionHas('success');
        $this->assertSame('PO-12-2', $new->po_number);
        $this->assertEqualsCanonicalizing(['Pearl ring', 'Chain'], $po->items()->pluck('product_name')->all());

        $moved = $new->items()->sole();
        $this->assertSame([$hoops->id, 30, 4], [$moved->id, $moved->qty, $moved->received_qty]);
        $this->assertSame('Gold', $moved->variants[0]['attrs']['Color']);

        foreach (['supplier_id', 'status', 'currency', 'exchange_rate', 'processing_pct', 'ship_to', 'notes'] as $same) {
            $this->assertSame($po->fresh()->$same, $new->$same, $same);
        }
        $this->assertSame('2026-12-20', $new->ordered_at->toDateString());

        // One parcel's courier cost is counted once, so the two add up to the first.
        $this->assertNull($new->courier_cost);
        $this->assertNull($new->courier_tracking);
        $this->assertSame('SF123', $po->fresh()->courier_tracking);
        $this->assertSame(34.65, (float) $new->total_cost);
        $this->assertSame($before, round((float) $po->fresh()->total_cost + (float) $new->total_cost, 2));
    }

    public function test_a_second_split_takes_the_next_number(): void
    {
        $po = $this->po();
        $ids = $po->items()->pluck('id');

        $this->split($po, [$ids[0]])->assertSessionHasNoErrors();
        $this->split($po, [$ids[1]])->assertSessionHasNoErrors();

        $this->assertSame(['PO-12', 'PO-12-2', 'PO-12-3'], PurchaseOrder::orderBy('id')->pluck('po_number')->all());
    }

    public function test_a_long_number_gets_a_fresh_one(): void
    {
        $po = $this->po(['po_number' => str_repeat('9', 40)]);

        $this->split($po, [$po->items()->value('id')]);

        $this->assertStringStartsWith('PO-', PurchaseOrder::latest('id')->first()->po_number);
    }

    public function test_it_refuses_nothing_everything_and_lines_that_are_not_there(): void
    {
        $po = $this->po();
        $ids = $po->items()->pluck('id')->all();

        $this->split($po, [])->assertSessionHasErrors('items');
        $this->split($po, $ids)->assertSessionHasErrors('items');
        $this->split($po, [$ids[0], 99999])->assertSessionHasErrors('items');

        $this->assertSame(1, PurchaseOrder::count());
        $this->assertSame(3, $po->items()->count());
    }

    /** Owner: "I can split 6 pcs in one PO and the rest 6 in another PO of the same product". */
    public function test_part_of_a_quantity_moves_and_the_rest_stays(): void
    {
        $po = $this->po();
        $ring = $po->items()->where('product_name', 'Pearl ring')->sole();
        $ring->update(['received_qty' => 7]);
        $before = (float) $po->total_cost;

        $this->split($po, [$ring->id], extra: ['qty' => [$ring->id => ['6']], 'version' => $po->linesVersion()])->assertSessionHasNoErrors();

        $new = PurchaseOrder::latest('id')->first();
        $this->assertSame(3, $po->items()->count());
        $this->assertSame([4, 4], [$ring->fresh()->qty, $ring->fresh()->received_qty]);
        $this->assertSame(['Pearl ring', 6, 3, '2.00'], [$new->items->sole()->product_name, $new->items->sole()->qty, $new->items->sole()->received_qty, $new->items->sole()->unit_cost]);
        $this->assertSame($before, round((float) $po->fresh()->total_cost + (float) $new->total_cost, 2));
    }

    public function test_each_variant_has_its_own_quantity(): void
    {
        $po = $this->po();
        $hoops = $po->items()->where('product_name', 'Gold hoops')->sole();
        $hoops->update(['received_qty' => 0, 'variants' => [
            ['attrs' => ['Color' => 'Gold'], 'qty' => 12], ['attrs' => ['Color' => 'Silver'], 'qty' => 10], ['attrs' => ['Color' => 'Rose'], 'qty' => 8],
        ]]);

        $this->split($po, [$hoops->id], extra: ['qty' => [$hoops->id => ['6', '10', '']]])->assertSessionHasNoErrors();

        $rows = fn ($item) => collect($item->variants)->mapWithKeys(fn ($v) => [$v['attrs']['Color'] => $v['qty']])->all();
        $moved = PurchaseOrder::latest('id')->first()->items->sole();
        $this->assertSame(['Gold' => 6, 'Silver' => 10], $rows($moved));
        $this->assertSame(['Gold' => 6, 'Rose' => 8], $rows($hoops->fresh()));
        $this->assertSame([16, 14], [$moved->qty, $hoops->fresh()->qty]);
    }

    public function test_it_refuses_too_many_none_all_and_a_stale_page(): void
    {
        $po = $this->po();
        $ids = $po->items()->pluck('id')->all();
        $stale = $po->linesVersion();

        $this->split($po, [$ids[0]], extra: ['qty' => [$ids[0] => ['11']]])->assertSessionHasErrors('items');
        $this->split($po, [$ids[0]], extra: ['qty' => [$ids[0] => ['-1']]])->assertSessionHasErrors();
        $this->split($po, [$ids[0]], extra: ['qty' => [$ids[0] => ['0']]])->assertSessionHasErrors('items');
        $this->split($po, $ids, extra: ['qty' => [$ids[0] => ['10'], $ids[1] => ['30'], $ids[2] => ['5']]])->assertSessionHasErrors('items');
        $this->assertSame(1, PurchaseOrder::count());

        $this->split($po, [$ids[0]], extra: ['qty' => [$ids[0] => ['4']], 'version' => $stale])->assertSessionHasNoErrors();
        $this->split($po, [$ids[0]], extra: ['qty' => [$ids[0] => ['4']], 'version' => $stale])->assertSessionHasErrors('items');
        $this->assertSame(2, PurchaseOrder::count());
    }

    public function test_the_restock_list_follows_the_moved_product(): void
    {
        $po = $this->po();
        $product = Product::create(['name' => 'Chain', 'slug' => 'chain', 'status' => 'published', 'price' => 500]);
        $line = $po->items()->where('product_name', 'Chain')->sole();
        $line->update(['product_id' => $product->id]);
        RestockItem::add([$product->id]);
        RestockItem::follow($po);

        $this->split($po, [$line->id]);

        $this->assertSame(PurchaseOrder::latest('id')->value('id'), RestockItem::sole()->purchase_order_id);
    }

    public function test_staff_cannot_split(): void
    {
        $po = $this->po();

        $this->assertNotSame(200, $this->split($po, [$po->items()->value('id')], 'staff')->status());
        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_the_button_shows_only_when_there_is_something_to_split(): void
    {
        $po = $this->po();
        $show = route('admin.purchase-orders.show', $po);

        $this->actingAs($this->user())->get($show)->assertOk()->assertSee('Split into 2 POs');

        // One line of several pieces can still be split; one single piece cannot.
        $po->items()->limit(2)->get()->each->delete();
        $this->get($show)->assertOk()->assertSee('Split into 2 POs');
        $po->items()->update(['qty' => 1]);
        $this->get($show)->assertOk()->assertDontSee('Split into 2 POs');
    }

    public function test_the_form_saves_then_opens_the_split_box(): void
    {
        $po = $this->po();

        $this->actingAs($this->user())->put(route('admin.purchase-orders.update', $po), [
            'supplier_id' => $po->supplier_id, 'status' => 'ordered', 'po_number' => 'PO-12', 'then' => 'split',
            'items' => [['product_name' => 'Pearl ring', 'unit_cost' => '2.05', 'variants_json' => '[{"attrs":{},"qty":"10"}]']],
        ])->assertRedirect(route('admin.purchase-orders.show', [$po, 'split' => 1]));

        $this->assertSame(['2.05', 10], [$po->items()->sole()->unit_cost, $po->items()->sole()->qty]);
    }

    /** x-model.number rewrites a box while it is typed in: 12.5, cut the 5, type 7, and it read 712. */
    public function test_no_number_box_on_the_form_rewrites_what_is_typed(): void
    {
        $this->actingAs($this->user())->get(route('admin.purchase-orders.edit', $this->po()))
            ->assertOk()->assertSee('x-model="item.unit_cost"', false)->assertDontSee('x-model.number=', false);
    }
}
