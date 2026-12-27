<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Storefront\SidePop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The pop-up on the edge of the shop (owner, 27 Dec 2026: "I want to have that
 * too with new arrivals or whatever I want"), and the other words and looks of
 * the restyled storefront the owner can change.
 */
class SidePopTest extends TestCase
{
    use RefreshDatabase;

    protected function piece(string $name, array $attrs = []): Product
    {
        $p = Product::create($attrs + [
            'name' => $name, 'slug' => Str::slug($name), 'status' => 'published',
            'price' => 1000, 'manage_stock' => false, 'in_stock' => true,
        ]);
        $p->images()->create(['path' => 'products/x.webp', 'is_primary' => true, 'position' => 0]);

        return $p;
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'side@b.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    protected function save(array $over = [])
    {
        return $this->actingAs($this->admin())->post(route('admin.appearance.side-pop.update'), $over + [
            'enabled' => 1, 'label' => 'New arrivals', 'title' => 'Just arrived', 'source' => 'new', 'limit' => 4,
            'button_text' => 'See all', 'button_link' => '/shop', 'side' => 'left', 'peek' => 1, 'auto_open' => 0,
        ]);
    }

    protected function names(): array
    {
        return collect($this->getJson(route('side-pop'))->assertOk()->json('items'))->pluck('name')->all();
    }

    public function test_it_opens_with_new_arrivals_that_can_be_bought(): void
    {
        $this->travel(-2)->days();
        $this->piece('Older');
        $this->travelBack();
        $this->piece('Newer');
        $this->piece('Sold out', ['in_stock' => false]);
        $this->piece('Hidden', ['status' => 'draft']);

        $this->assertSame(['Newer', 'Older'], $this->names());
        $this->get('/shop')->assertInertia(fn (Assert $p) => $p->where('chrome.sidePop.label', 'New arrivals')->where('chrome.sidePop.feed', route('side-pop')));
    }

    public function test_the_owner_picks_the_pieces_and_their_order(): void
    {
        [$a, $b] = [$this->piece('A'), $this->piece('B')];
        $this->piece('C');

        $this->save(['label' => 'Eid picks', 'source' => 'products', 'product_ids' => [$b->id, $a->id]])->assertSessionHasNoErrors();

        $this->assertSame(['B', 'A'], $this->names());
        $this->assertSame('Eid picks', SidePop::chrome()['label']);
    }

    public function test_a_message_alone_needs_no_pieces(): void
    {
        $this->save(['source' => 'none', 'message' => 'Shop closed on Friday.'])->assertSessionHasNoErrors();

        $this->assertNull(SidePop::chrome()['feed']);
        $this->assertSame('Shop closed on Friday.', SidePop::chrome()['message']);
    }

    public function test_switched_off_it_is_nowhere(): void
    {
        $this->save(['enabled' => 0]);

        $this->get('/shop')->assertInertia(fn (Assert $p) => $p->where('chrome.sidePop', null));
        $this->getJson(route('side-pop'))->assertNotFound();
    }

    public function test_a_choice_left_half_made_is_said(): void
    {
        $this->save(['source' => 'products', 'product_ids' => [], 'label' => '', 'button_link' => 'javascript:alert(1)'])
            ->assertSessionHasErrors(['product_ids', 'label', 'button_link']);
        $this->assertNull(Setting::get(SidePop::KEY));
    }

    public function test_the_admin_page_opens(): void
    {
        $this->piece('Newer');

        $this->actingAs($this->admin())->get(route('admin.appearance.side-pop'))->assertOk()->assertSee('Newer');
    }

    public function test_the_promises_and_the_font_are_the_owners(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $p) => $p
            ->where('chrome.trust', ['quality' => 'Imported Authentic quality', 'returns' => '3 days return and exchange', 'cod' => 'Cash on delivery'])
            ->where('chrome.modernFont', true));

        $this->actingAs($this->admin())->post('/admin/appearance', [
            'homepage_template' => 'signature', 'trust_quality' => 'Hallmarked silver', 'storefront_font' => 'classic',
        ])->assertSessionHasNoErrors();

        $this->get('/shop')->assertInertia(fn (Assert $p) => $p
            ->where('chrome.trust.quality', 'Hallmarked silver')->where('chrome.modernFont', false));
    }
}
