<?php

namespace Tests\Feature;

use App\Models\MetaSyncLog;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\LandingTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Owner, 2026-12-23: "the time in the dashboard still showing 6 hours diff".
 * The pages had been moved to Dhaka time the day before; what the
 * controllers built themselves had not.
 */
class ShopClockTest extends TestCase
{
    use RefreshDatabase;

    /** 1:30 am on the 24th in Dhaka, still the 23rd in UTC. */
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 19:30:00');
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    protected function log(string $name, string $utc): void
    {
        $log = MetaSyncLog::create(['product_name' => $name, 'action' => 'update', 'status' => 'success']);
        $log->forceFill(['created_at' => $utc])->saveQuietly();
    }

    public function test_a_purchase_order_saves_on_the_shops_clock_and_date(): void
    {
        $supplier = Supplier::create(['name' => 'Naishide']);

        $this->actingAs($this->admin())
            ->postJson(route('admin.purchase-orders.store'), [
                'supplier_id' => $supplier->id, 'status' => 'pending',
                'items' => [['name' => 'Ring', 'quantity' => 1, 'unit_cost' => 100]],
            ])
            ->assertOk()
            ->assertJson(['saved_at' => '1:30 am', 'ordered_at' => '2026-12-24']);

        $po = PurchaseOrder::sole();
        $this->post(route('admin.purchase-orders.status', $po), ['status' => 'received']);
        $this->assertSame('2026-12-24', $po->fresh()->arrived_at->toDateString());
    }

    public function test_a_day_filter_means_the_shops_day(): void
    {
        $this->log('Late on the 22nd', '2026-12-22 17:59:00');
        $this->log('Early on the 23rd', '2026-12-22 18:01:00');
        $this->log('Late on the 23rd', '2026-12-23 17:59:00');
        $this->log('Early on the 24th', '2026-12-23 18:01:00');

        $names = MetaSyncLog::query()->dateFrom('2026-12-23')->dateTo('2026-12-23')->orderBy('id')->pluck('product_name')->all();
        $this->assertSame(['Early on the 23rd', 'Late on the 23rd'], $names);

        // A mangled address filters nothing rather than failing the page.
        $this->assertSame(4, MetaSyncLog::query()->dateFrom('nonsense')->count());
        $this->assertNull(store_day('2026-02-31'));
    }

    public function test_the_log_export_prints_the_shops_time(): void
    {
        $this->log('Ring', '2026-12-23 16:09:05');

        $csv = $this->actingAs($this->admin())->get(route('admin.meta.logs.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-12-23 22:09:05', $csv);
    }

    public function test_a_landing_countdown_ends_when_the_shop_said(): void
    {
        $block = ['type' => 'countdown', 'countdown' => ['title' => 'Ends', 'ends_at' => '2026-12-25T23:59']];
        $html = Blade::render('<x-home-block :block="$block" />', ['block' => $block]);

        $this->assertStringContainsString('countdownBox('.Carbon::parse('2026-12-25 17:59:00')->getTimestamp().')', $html);

        $starter = collect(LandingTemplates::get('product_sales')['blocks'])->firstWhere('type', 'countdown');
        $this->assertSame('2026-12-27T01:00', $starter['countdown']['ends_at']);
    }

    /** The views have the same guard in DeepDive20261222Test; this one is for the code behind them. */
    public function test_no_code_prints_or_compares_the_utc_clock(): void
    {
        $allowed = [
            'PruneLogs.php',            // names a server log archive
            'CatalogController.php',    // a daily shuffle seed, never shown
            'GiftProfile.php',          // a session note, never shown
            'QueueFallback.php',        // which cron minute is due
            'Visit.php',                // writes the stored UTC time
        ];
        $raw = [];
        foreach (File::allFiles(app_path()) as $file) {
            if (in_array($file->getFilename(), $allowed, true)) {
                continue;
            }
            foreach (file($file->getPathname()) as $i => $line) {
                if (preg_match('/(?<!store_time\()\bnow\(\)->(?:\w+\([^()]*\)->)*(?:format|toDateString|toDateTimeString|startOf(?:Day|Week|Month|Year)|endOf\w+)\(/', $line)
                    && ! preg_match('/timezone|setTimezone/i', $line)
                    || preg_match('/whereDate\(\s*[\'"][\w.]*_at[\'"]/', $line)
                    || preg_match('/(?<!store_time\()\$[\w>?\-]+->(?!ordered_at|expected_at|arrived_at)\w+_at\??->(?:format|toDateTimeString)\(/', $line)) {
                    $raw[] = $file->getRelativePathname().':'.($i + 1).' '.trim($line);
                }
            }
        }

        $this->assertSame([], $raw, 'Use store_time(), store_input_time() or store_day(): these are UTC.');
    }
}
