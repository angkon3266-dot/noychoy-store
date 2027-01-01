<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\ShipToAddress;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ship-to addresses saved under a name and picked on a purchase order (owner,
 * 2027-01-01), and the purchase order form fitting a phone.
 */
class ShipToAddressTest extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role = 'admin'): User
    {
        return User::firstOrCreate(
            ['email' => $role.'@test.local'],
            ['name' => $role, 'password' => bcrypt('x'), 'role' => $role],
        );
    }

    public function test_an_address_is_saved_under_a_name_changed_and_deleted(): void
    {
        $this->actingAs($this->user('manager'));

        $this->postJson(route('admin.purchase-orders.addresses.store'), ['name' => 'FRK Cargo', 'address' => "28 Baiyun Road\nGuangzhou"])
            ->assertOk()
            ->assertJsonPath('addresses.0.name', 'FRK Cargo')
            ->assertJsonPath('addresses.0.address', "28 Baiyun Road\nGuangzhou");

        $address = ShipToAddress::sole();
        // Its own name is not "taken" when only the address changes.
        $this->putJson(route('admin.purchase-orders.addresses.update', $address), ['name' => 'FRK Cargo', 'address' => 'New warehouse'])
            ->assertOk()->assertJson(['id' => $address->id]);
        $this->assertSame('New warehouse', $address->refresh()->address);

        $this->deleteJson(route('admin.purchase-orders.addresses.destroy', $address))
            ->assertOk()->assertJson(['addresses' => []]);
        $this->assertSame(0, ShipToAddress::count());
    }

    public function test_a_name_is_needed_and_belongs_to_one_address(): void
    {
        ShipToAddress::create(['name' => 'FRK Cargo', 'address' => 'Guangzhou']);
        $this->actingAs($this->user());

        $this->postJson(route('admin.purchase-orders.addresses.store'), ['name' => 'FRK Cargo', 'address' => 'Yiwu'])->assertJsonValidationErrors('name');
        $this->postJson(route('admin.purchase-orders.addresses.store'), ['name' => '', 'address' => 'Yiwu'])->assertJsonValidationErrors('name');
        $this->postJson(route('admin.purchase-orders.addresses.store'), ['name' => 'Yiwu', 'address' => ''])->assertJsonValidationErrors('address');
        $this->assertSame(1, ShipToAddress::count());
    }

    public function test_staff_cannot_touch_saved_addresses(): void
    {
        $this->actingAs($this->user('staff'))
            ->postJson(route('admin.purchase-orders.addresses.store'), ['name' => 'X', 'address' => 'Y'])
            ->assertForbidden();
        $this->assertSame(0, ShipToAddress::count());
    }

    public function test_the_form_offers_saved_addresses_and_an_order_keeps_its_own_copy(): void
    {
        $address = ShipToAddress::create(['name' => 'FRK Cargo', 'address' => 'Guangzhou']);
        $po = PurchaseOrder::create([
            'supplier_id' => Supplier::create(['name' => 'Yiwu Jewels'])->id, 'status' => 'pending', 'ship_to' => 'Guangzhou',
        ]);
        $this->actingAs($this->user());

        foreach ([route('admin.purchase-orders.create'), route('admin.purchase-orders.edit', $po)] as $url) {
            $this->get($url)->assertOk()->assertSee('FRK Cargo')->assertSee('Choose a saved address')
                // One floating bar with Save in it, not two on top of each other.
                ->assertSee('data-no-float-save', false)->assertSee('class="po-bar fixed"', false);
        }

        $address->update(['address' => 'Somewhere else']);
        $address->delete();
        $this->assertSame('Guangzhou', $po->refresh()->ship_to);
    }
}
