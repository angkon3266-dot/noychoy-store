<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Support\Storefront\CustomerProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The checkout's "1100+ customers, 21% came back, 18% in Gulshan" (owner, 2026-12-24). */
class CustomerProofTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function customer(int $orders, ?string $createdAt = null): Customer
    {
        $c = Customer::create(['name' => 'Buyer', 'phone' => '017'.str_pad((string) ++$this->n, 8, '0', STR_PAD_LEFT), 'total_orders' => $orders]);
        $c->forceFill(['created_at' => $createdAt ?? '2026-10-01 10:00:00'])->saveQuietly();

        return $c;
    }

    private function order(Customer $c, string $address, bool $inside = true, string $status = 'delivered'): Order
    {
        return Order::create([
            'order_number' => 'T'.(++$this->n), 'customer_id' => $c->id, 'customer_name' => 'Buyer', 'customer_phone' => $c->phone,
            'shipping_address' => $address, 'is_inside_dhaka' => $inside,
            'subtotal' => 500, 'shipping_cost' => 80, 'total' => 580, 'status' => $status,
        ]);
    }

    public function test_says_nothing_until_there_are_enough_buyers(): void
    {
        for ($i = 0; $i < CustomerProof::MIN_BUYERS - 1; $i++) {
            $this->customer(1);
        }

        $this->assertNull(CustomerProof::build());
    }

    public function test_served_grows_from_the_owners_total_and_old_customers_count_as_repeat(): void
    {
        for ($i = 0; $i < 40; $i++) {
            $this->customer(1);
        }
        for ($i = 0; $i < 10; $i++) {
            $this->customer(2);
        }
        // From the old list: 10 have bought here since, 45 have not.
        for ($i = 0; $i < 55; $i++) {
            $this->customer($i < 10 ? 1 : 0, '2026-07-28 14:30:00');
        }
        // On file here, but every order was cancelled: not served.
        for ($i = 0; $i < 60; $i++) {
            $this->customer(0);
        }

        $proof = CustomerProof::build();

        $this->assertSame(1100, $proof['served']);           // the owner's total, old site included
        $this->assertSame(33, $proof['repeat']);             // 20 of 60 buyers

        // New buyers add to it, in steps of fifty; a cancelled one does not.
        for ($i = 0; $i < 49; $i++) {
            $this->customer(1, '2027-01-05 10:00:00');
        }
        $this->customer(0, '2027-01-05 10:00:00');
        $this->assertSame(1100, CustomerProof::build()['served']);
        $this->customer(1, '2027-01-05 10:00:00');
        $this->assertSame(1150, CustomerProof::build()['served']);
    }

    public function test_zones_count_each_buyer_once_where_her_latest_order_went(): void
    {
        $c = [];
        for ($i = 0; $i < 50; $i++) {
            $c[] = $this->customer(1);
        }
        $this->order($c[0], 'House 1, Mirpur 10');
        $this->order($c[0], 'Road 5, Gulshan 1');            // moved: Gulshan only
        $this->order($c[1], 'Block C, Bashundhara R/A');
        $this->order($c[2], 'Sector 7, Uttara');
        $this->order($c[3], 'Kandirpar, Cumilla', false);
        $this->order($c[4], 'Road 11, Banani', true, 'cancelled');
        $this->order($c[5], 'Road 11, Banani');
        $this->order($c[6], 'Middle Badda');
        $this->order($c[7], 'DOHS Baridhara');
        $this->order($c[8], 'Block A, Aftabnagar');

        $this->order($c[9], 'Shekhertek, Mohammadpur');
        $this->order($c[10], 'House 4, Road 2');             // Dhaka, area not named

        $zones = CustomerProof::build()['zones'];

        // 6, 1, 2 and 1 of 10 buyers.
        $this->assertSame([
            ['label' => 'Gulshan & Banani area', 'pct' => 60, 'premium' => true],
            ['label' => 'Uttara, Dhanmondi & Mirpur', 'pct' => 10, 'premium' => true],
            ['label' => 'Other Dhaka areas', 'pct' => 20, 'premium' => false],
            ['label' => 'Outside Dhaka', 'pct' => 10, 'premium' => false],
        ], $zones);

        // Thirds and the like still come to 100: 11 buyers now.
        $this->order($c[11], 'Road 27, Dhanmondi');
        $this->assertSame(100, array_sum(array_column(CustomerProof::build()['zones'], 'pct')));
    }
}
