<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Storefront\TextSizes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Online store → Text size (owner, 27 Dec 2026): the size of the shop's words,
 * for the whole site, page by page and for the buttons and titles, on phones
 * and computers apart, with an option that fits text to the phone's width.
 */
class TextSizesTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'text@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    protected function save(array $data)
    {
        return $this->actingAs($this->admin())->post(route('admin.appearance.text-size.update'), $data);
    }

    public function test_nothing_is_printed_until_a_size_changes(): void
    {
        $this->assertSame('', TextSizes::css());
        $this->get('/shop')->assertOk()->assertDontSee('nc-text-sizes', false);
    }

    public function test_the_page_opens_and_saves_sizes(): void
    {
        $this->actingAs($this->admin())->get(route('admin.appearance.text-size'))
            ->assertOk()->assertSee('Buy now, Add to cart and Place order buttons')->assertSee('Product page');

        $this->save([
            'site' => ['phone' => 105, 'desktop' => 100],
            'fit' => 'normal',
            'pages' => ['product' => ['phone' => 110, 'desktop' => 100, 'font' => 'classic']],
            'elements' => ['buy' => ['phone' => 120, 'desktop' => 110]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $s = TextSizes::settings();
        $this->assertSame(105, $s['site']['phone']);
        $this->assertSame('normal', $s['fit']);
        $this->assertSame(['phone' => 110, 'desktop' => 100, 'font' => 'classic'], $s['pages']['product']);
        $this->assertSame(['phone' => 120, 'desktop' => 110], $s['elements']['buy']);
        // What was not sent stays as designed.
        $this->assertSame(['phone' => 100, 'desktop' => 100], $s['elements']['product_title']);
    }

    public function test_the_rules_multiply_site_page_and_item(): void
    {
        Setting::put(TextSizes::KEY, [
            'site' => ['phone' => 105, 'desktop' => 100],
            'pages' => ['product' => ['phone' => 110, 'desktop' => 100]],
            'elements' => ['buy' => ['phone' => 120, 'desktop' => 110]],
        ]);
        $css = TextSizes::css();

        $this->assertStringContainsString(':root{--nc-dev:1;--nc-p:var(--nc-dev);--nc-fs:var(--nc-p)}', $css);
        $this->assertStringContainsString('@media (max-width:767px){:root{--nc-dev:1.05}}', $css);
        // The page multiplies the site, on a phone only here.
        $this->assertStringContainsString('@media (max-width:767px){[data-fs-page="product"]{--nc-p:calc(var(--nc-dev,1)*1.1)}}', $css);
        // The button multiplies the page.
        $this->assertStringContainsString('.nc-btn{--nc-fs:calc(var(--nc-p,1)*1.1)}', $css);
        $this->assertStringContainsString('@media (max-width:767px){.nc-btn{--nc-fs:calc(var(--nc-p,1)*1.2)}}', $css);
        // Untouched pages and items print nothing.
        $this->assertStringNotContainsString('data-fs-page="home"', $css);
        $this->assertStringNotContainsString('product-title', $css);

        $this->get('/shop')->assertOk()->assertSee('id="nc-text-sizes"', false);
    }

    public function test_fitting_to_the_phone_steps_down_on_narrow_and_up_on_wide(): void
    {
        Setting::put(TextSizes::KEY, ['fit' => 'normal']);
        $css = TextSizes::css();

        $this->assertStringContainsString('@media (max-width:339px){:root{--nc-dev:0.88}}', $css);
        $this->assertStringContainsString('@media (min-width:340px) and (max-width:374px){:root{--nc-dev:0.94}}', $css);
        $this->assertStringContainsString('@media (min-width:410px) and (max-width:767px){:root{--nc-dev:1.06}}', $css);
        // A computer is left as designed.
        $this->assertStringContainsString(':root{--nc-dev:1;', $css);
    }

    public function test_sizes_out_of_range_are_refused_and_bad_stored_values_are_tamed(): void
    {
        $this->save(['site' => ['phone' => 400, 'desktop' => 100]])->assertSessionHasErrors('site.phone');

        Setting::put(TextSizes::KEY, ['site' => ['phone' => 9999, 'desktop' => 'big'], 'fit' => 'huge', 'pages' => ['home' => ['font' => 'comic']]]);
        $s = TextSizes::settings();
        $this->assertSame(TextSizes::MAX, $s['site']['phone']);
        $this->assertSame(100, $s['site']['desktop']);
        $this->assertSame('off', $s['fit']);
        $this->assertSame('default', $s['pages']['home']['font']);
    }

    public function test_each_page_can_have_its_own_font(): void
    {
        // As it was before this page existed: the homepage classic, the rest modern.
        $this->assertFalse(TextSizes::modernFonts()['home']);
        $this->assertTrue(TextSizes::modernFonts()['product']);

        Setting::put(TextSizes::KEY, ['pages' => ['home' => ['font' => 'modern'], 'product' => ['font' => 'classic']]]);
        $this->assertTrue(TextSizes::modernFonts()['home']);
        $this->assertFalse(TextSizes::modernFonts()['product']);
        $this->assertTrue(TextSizes::modernFonts()['shop']);
    }

    public function test_reset_puts_everything_back(): void
    {
        Setting::put(TextSizes::KEY, ['site' => ['phone' => 120, 'desktop' => 120], 'fit' => 'strong']);
        $this->save(['reset' => 1])->assertRedirect();

        $this->assertSame('', TextSizes::css());
    }

    public function test_every_group_of_pages_is_one_the_layout_knows(): void
    {
        foreach (TextSizes::COMPONENT_PAGES as $component => $group) {
            $this->assertArrayHasKey($group, TextSizes::PAGES, $component);
            $this->assertSame($group, TextSizes::page($component));
        }
        $this->assertSame('other', TextSizes::page('Legal'));
    }
}
