<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SessionRecording;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Session recordings (2026-11-30): a shopper's tab uploads rrweb events to
 * /rec/{uuid}/{seq}; the admin replays them under Orders → Session recordings.
 */
class SessionRecordingTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Linux; Android 14; SM-A146B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    private const UUID = '0f8b6c1e-2a3d-4e5f-8a9b-0c1d2e3f4a5b';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    private function events(int $t0, array $extra = []): array
    {
        return array_merge([
            ['type' => 4, 'timestamp' => $t0, 'data' => ['href' => 'https://noychoy.test/', 'width' => 390, 'height' => 844]],
            ['type' => 2, 'timestamp' => $t0 + 5, 'data' => ['node' => ['type' => 0, 'childNodes' => [], 'id' => 1]]],
        ], $extra);
    }

    private function upload(int $seq, array $events, bool $gzip = true, string $path = '/')
    {
        $json = json_encode($events);

        return $this->asSeenBrowser()
            ->withHeader('User-Agent', self::CHROME)
            ->call('POST', '/rec/'.self::UUID.'/'.$seq.'?p='.urlencode($path), [], $this->prepareCookiesForRequest(), [], [
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                'HTTP_USER_AGENT' => self::CHROME, // call() skips withHeader()
            ], $gzip ? gzencode($json) : $json);
    }

    public function test_a_browser_that_has_not_reported_in_is_told_to_wait(): void
    {
        $this->withCookie('visitor_token', 'not-yet-seen-token-0000000000000000000000')
            ->withHeader('User-Agent', self::CHROME)
            ->call('POST', '/rec/'.self::UUID.'/0', [], $this->prepareCookiesForRequest(), [], ['CONTENT_TYPE' => 'application/json'], json_encode($this->events(1000)))
            ->assertStatus(409);

        $this->assertSame(0, SessionRecording::count());
    }

    public function test_chunks_are_stored_and_summarised_into_one_recording(): void
    {
        $t0 = 1_764_480_000_000;
        $this->upload(0, $this->events($t0))->assertNoContent();

        // Second chunk: navigates to a product, the cart, the checkout, then
        // the thank-you page, with a rage-tap burst on the way.
        $this->upload(1, [
            ['type' => 5, 'timestamp' => $t0 + 10_000, 'data' => ['tag' => 'nav', 'payload' => ['path' => '/product/pearl-ring']]],
            ['type' => 3, 'timestamp' => $t0 + 12_000, 'data' => ['source' => 2, 'type' => 2, 'id' => 9, 'x' => 100, 'y' => 200]],
            ['type' => 3, 'timestamp' => $t0 + 12_200, 'data' => ['source' => 2, 'type' => 2, 'id' => 9, 'x' => 104, 'y' => 198]],
            ['type' => 3, 'timestamp' => $t0 + 12_400, 'data' => ['source' => 2, 'type' => 2, 'id' => 9, 'x' => 101, 'y' => 205]],
            ['type' => 5, 'timestamp' => $t0 + 20_000, 'data' => ['tag' => 'nav', 'payload' => ['path' => '/cart']]],
            ['type' => 5, 'timestamp' => $t0 + 30_000, 'data' => ['tag' => 'nav', 'payload' => ['path' => '/checkout']]],
            ['type' => 5, 'timestamp' => $t0 + 95_000, 'data' => ['tag' => 'nav', 'payload' => ['path' => '/order/NC-10450/confirmation']]],
        ], gzip: false, path: '/order/NC-10450/confirmation')->assertNoContent();

        $rec = SessionRecording::sole();
        $this->assertSame(substr('seen-browser-token-0000000000000000000000', 0, 40), $rec->visitor_token);
        $this->assertSame(2, $rec->chunks);
        $this->assertSame(95, $rec->duration_seconds);
        $this->assertSame(['/', '/product/pearl-ring', '/cart', '/checkout', '/order/NC-10450/confirmation'], array_column($rec->paths, 'p'));
        $this->assertSame([0, 10, 20, 30, 95], array_column($rec->paths, 't'));
        $this->assertTrue($rec->reached_product && $rec->reached_cart && $rec->reached_checkout && $rec->ordered);
        $this->assertSame('NC-10450', $rec->order_number);
        $this->assertSame(3, $rec->clicks);
        $this->assertSame(1, $rec->rage_clicks);
        $this->assertSame('mobile', $rec->device);
        $this->assertSame(390, $rec->viewport_w);

        Storage::disk('local')->assertExists('recordings/'.self::UUID.'/00000.json.gz');
        Storage::disk('local')->assertExists('recordings/'.self::UUID.'/00001.json.gz');
        $this->assertCount(9, $rec->allEvents());

        // A retried upload of a chunk that did land is not counted twice.
        $this->upload(1, [['type' => 3, 'timestamp' => $t0 + 99_000, 'data' => ['source' => 1]]])->assertNoContent();
        $this->assertSame(2, $rec->fresh()->chunks);
    }

    public function test_another_browser_cannot_write_into_a_recording(): void
    {
        $this->upload(0, $this->events(1000))->assertNoContent();

        $other = 'someone-else-token-000000000000000000000';
        $this->withCookie('visitor_token', $other)->withCookie(Visit::SEEN_COOKIE, $other)
            ->withHeader('User-Agent', self::CHROME)
            ->call('POST', '/rec/'.self::UUID.'/1', [], $this->prepareCookiesForRequest(), [], ['CONTENT_TYPE' => 'application/json'], json_encode($this->events(2000)))
            ->assertStatus(410);

        $this->assertSame(1, SessionRecording::sole()->chunks);
    }

    public function test_switching_recording_off_stops_uploads_and_the_page_stops_asking(): void
    {
        Setting::put('session_recording_enabled', false);

        $this->upload(0, $this->events(1000))->assertStatus(410);
        $this->assertSame(0, SessionRecording::count());

        $this->get('/cart')->assertOk()->assertDontSee('name="nc-rec"', false);
        Setting::put('session_recording_enabled', true);
        $this->get('/cart')->assertOk()->assertSee('<meta name="nc-rec" content="100">', false);
    }

    public function test_junk_is_refused(): void
    {
        $this->asSeenBrowser()->withHeader('User-Agent', self::CHROME)
            ->call('POST', '/rec/'.self::UUID.'/0', [], $this->prepareCookiesForRequest(), [], ['CONTENT_TYPE' => 'application/json'], '{"not":"events"}')
            ->assertStatus(422);
        $this->assertSame(0, SessionRecording::count());
    }

    public function test_the_owner_can_list_watch_and_delete_recordings(): void
    {
        $t0 = 1_764_480_000_000;
        $this->upload(0, $this->events($t0))->assertNoContent();
        $this->upload(1, [['type' => 5, 'timestamp' => $t0 + 30_000, 'data' => ['tag' => 'nav', 'payload' => ['path' => '/checkout']]]])->assertNoContent();
        $rec = SessionRecording::sole();

        $admin = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.recordings.index', ['outcome' => 'checkout']))
            ->assertOk()->assertSee('Left at checkout')->assertSee(route('admin.recordings.show', $rec));
        $this->actingAs($admin)->get(route('admin.recordings.show', $rec))->assertOk()->assertSee('/checkout');
        $events = $this->actingAs($admin)->getJson(route('admin.recordings.events', $rec))->assertOk()->json();
        $this->assertSame([4, 2, 5], array_column($events, 'type'));

        $this->actingAs($admin)->delete(route('admin.recordings.destroy', $rec))->assertRedirect(route('admin.recordings.index'));
        $this->assertSame(0, SessionRecording::count());
        Storage::disk('local')->assertMissing('recordings/'.self::UUID.'/00000.json.gz');
    }

    public function test_the_list_filters_nothing_until_asked(): void
    {
        // Owner, 2026-12-01: "don't filter anything by default". A six-second
        // visit from three weeks ago (starred, so still kept) is on the list.
        $old = SessionRecording::create(['uuid' => '11111111-2222-4333-8444-555555555555', 'started_at' => now()->subDays(21), 'duration_seconds' => 6, 'starred' => true]);
        $admin = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.recordings.index'))->assertOk()
            ->assertSee(route('admin.recordings.show', $old))
            ->assertSee('all recordings');

        // Asked for, the filters still narrow it.
        $this->actingAs($admin)->get(route('admin.recordings.index', ['days' => 7]))->assertOk()
            ->assertDontSee(route('admin.recordings.show', $old));
        $this->actingAs($admin)->get(route('admin.recordings.index', ['min' => 30]))->assertOk()
            ->assertDontSee(route('admin.recordings.show', $old));
    }

    public function test_opening_a_recording_marks_it_watched_and_the_list_says_so(): void
    {
        // Owner, 2026-12-01: "whatever I have seen, mark them so I know".
        $seen = SessionRecording::create(['uuid' => '11111111-2222-4333-8444-555555555555', 'started_at' => now()->subHour(), 'duration_seconds' => 40]);
        $fresh = SessionRecording::create(['uuid' => '66666666-7777-4888-8999-aaaaaaaaaaaa', 'started_at' => now()->subMinutes(5), 'duration_seconds' => 40]);
        $admin = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'password' => bcrypt('x'), 'role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.recordings.index'))->assertOk()->assertDontSee('✓ Watched');

        $this->actingAs($admin)->get(route('admin.recordings.show', $seen))->assertOk();
        $this->assertNotNull($seen->fresh()->watched_at);
        $this->assertNull($fresh->fresh()->watched_at);

        $this->actingAs($admin)->get(route('admin.recordings.index'))->assertOk()
            ->assertSee('✓ Watched')->assertSee('Watch again');
        // The two filters split them.
        $this->actingAs($admin)->get(route('admin.recordings.index', ['outcome' => 'unwatched']))
            ->assertSee(route('admin.recordings.show', $fresh))->assertDontSee(route('admin.recordings.show', $seen));
        $this->actingAs($admin)->get(route('admin.recordings.index', ['outcome' => 'watched']))
            ->assertSee(route('admin.recordings.show', $seen))->assertDontSee(route('admin.recordings.show', $fresh));

        // And it can be put back.
        $this->actingAs($admin)->post(route('admin.recordings.unwatch', $seen))->assertRedirect(route('admin.recordings.index'));
        $this->assertNull($seen->fresh()->watched_at);
    }

    public function test_a_manager_cannot_watch_recordings(): void
    {
        $manager = User::create(['name' => 'M', 'email' => 'm@test.local', 'password' => bcrypt('x'), 'role' => 'manager']);

        $this->actingAs($manager)->get(route('admin.recordings.index'))->assertForbidden();
    }

    public function test_old_recordings_are_pruned_but_starred_ones_kept(): void
    {
        $this->upload(0, $this->events(1000))->assertNoContent();
        $old = SessionRecording::sole();
        $old->forceFill(['started_at' => now()->subDays(20)])->save();
        $starred = SessionRecording::create(['uuid' => '11111111-2222-4333-8444-555555555555', 'started_at' => now()->subDays(20), 'starred' => true]);
        $fresh = SessionRecording::create(['uuid' => '66666666-7777-4888-8999-aaaaaaaaaaaa', 'started_at' => now()->subDay(), 'duration_seconds' => 40, 'last_event_at' => now()->subDay()]);

        $this->artisan('recordings:prune')->assertSuccessful();

        $this->assertNull($old->fresh());
        Storage::disk('local')->assertMissing('recordings/'.self::UUID.'/00000.json.gz');
        $this->assertNotNull($starred->fresh());
        $this->assertNotNull($fresh->fresh());
    }

    // ── 2026-12-01: lengths, blank replays, 5 s minimum, 48 h after watching ──

    public function test_an_unstarred_recording_goes_after_seven_days_by_default(): void
    {
        $make = fn (string $uuid, int $hours, bool $starred = false) => SessionRecording::create([
            'uuid' => $uuid, 'started_at' => now()->subHours($hours), 'last_event_at' => now()->subHours($hours),
            'duration_seconds' => 60, 'starred' => $starred,
        ]);
        $old = $make('11111111-2222-4333-8444-555555555555', 24 * 7 + 1);
        $starred = $make('22222222-2222-4333-8444-555555555555', 24 * 7 + 1, true);
        $recent = $make('33333333-2222-4333-8444-555555555555', 24 * 7 - 1);

        $this->artisan('recordings:prune')->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($starred->fresh());
        $this->assertNotNull($recent->fresh());
    }

    public function test_the_start_time_travels_as_a_string_so_a_32_bit_driver_cannot_wrap_it(): void
    {
        // Production's MySQL driver stored 1796138709775 as 842380047; every
        // recording then read as 2:00:00 and was stopped after two uploads.
        $bound = [];
        DB::listen(function ($q) use (&$bound) {
            if (str_starts_with($q->sql, 'insert into "session_recordings"')) {
                $bound = $q->bindings;
            }
        });
        $t0 = 1_796_138_709_775;
        $this->upload(0, $this->events($t0))->assertNoContent();
        $this->assertContains('1796138709775', $bound, 'first_event_ms must be bound as a string');

        $this->upload(1, [['type' => 5, 'timestamp' => $t0 + 12_000, 'data' => ['tag' => 'nav', 'payload' => ['path' => '/cart']]]])->assertNoContent();
        $this->upload(2, [['type' => 3, 'timestamp' => $t0 + 20_000, 'data' => ['source' => 1]]])->assertNoContent();

        $rec = SessionRecording::sole();
        $this->assertSame(3, $rec->chunks);
        $this->assertSame(20, $rec->duration_seconds);
        $this->assertSame('20 sec', $rec->durationLabel());
        $this->assertSame([0, 12], array_slice(array_column($rec->paths, 't'), 0, 2));
    }

    public function test_the_repair_puts_back_wrapped_start_times(): void
    {
        $t0 = 1_796_138_709_775;
        $this->upload(0, $this->events($t0, [['type' => 3, 'timestamp' => $t0 + 14_000, 'data' => ['source' => 1]]]))->assertNoContent();
        $wrapped = $t0 % 4294967296;    // what production stored
        $rec = SessionRecording::sole();
        $rec->forceFill(['first_event_ms' => $wrapped, 'duration_seconds' => 7200, 'paths' => [['p' => '/', 't' => intdiv($t0 - $wrapped, 1000)]]])->save();

        (require database_path('migrations/2026_12_01_130000_repair_session_recording_timings.php'))->up();

        $rec->refresh();
        $this->assertSame($t0, (int) $rec->first_event_ms);
        $this->assertSame(14, $rec->duration_seconds);
        $this->assertSame([['p' => '/', 't' => 0]], $rec->paths);
    }

    public function test_visits_under_five_seconds_are_not_listed_and_are_pruned(): void
    {
        $admin = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'password' => bcrypt('x'), 'role' => 'admin']);
        $short = SessionRecording::create(['uuid' => '11111111-2222-4333-8444-555555555555', 'started_at' => now()->subHour(), 'last_event_at' => now()->subHour(), 'duration_seconds' => 3]);
        $live = SessionRecording::create(['uuid' => '22222222-2222-4333-8444-555555555555', 'started_at' => now(), 'last_event_at' => now(), 'duration_seconds' => 2]);
        $bought = SessionRecording::create(['uuid' => '33333333-2222-4333-8444-555555555555', 'started_at' => now()->subHour(), 'last_event_at' => now()->subHour(), 'duration_seconds' => 3, 'ordered' => true]);
        $kept = SessionRecording::create(['uuid' => '44444444-2222-4333-8444-555555555555', 'started_at' => now()->subHour(), 'last_event_at' => now()->subHour(), 'duration_seconds' => 5]);

        $this->actingAs($admin)->get(route('admin.recordings.index'))->assertOk()
            ->assertDontSee(route('admin.recordings.show', $short))
            ->assertSee(route('admin.recordings.show', $bought))
            ->assertSee(route('admin.recordings.show', $kept));

        $this->artisan('recordings:prune')->assertSuccessful();

        $this->assertNull($short->fresh());
        $this->assertNotNull($live->fresh(), 'a tab still recording may yet pass five seconds');
        $this->assertNotNull($bought->fresh());
        $this->assertNotNull($kept->fresh());
    }

    public function test_a_watched_recording_goes_48_hours_later_unless_starred(): void
    {
        $base = ['started_at' => now()->subDays(3), 'last_event_at' => now()->subDays(3), 'duration_seconds' => 60];
        $old = SessionRecording::create(['uuid' => '11111111-2222-4333-8444-555555555555', 'watched_at' => now()->subHours(49)] + $base);
        $recent = SessionRecording::create(['uuid' => '22222222-2222-4333-8444-555555555555', 'watched_at' => now()->subHours(47)] + $base);
        $starred = SessionRecording::create(['uuid' => '33333333-2222-4333-8444-555555555555', 'watched_at' => now()->subHours(49), 'starred' => true] + $base);
        $unseen = SessionRecording::create(['uuid' => '44444444-2222-4333-8444-555555555555'] + $base);

        $admin = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'password' => bcrypt('x'), 'role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.recordings.show', $recent))->assertOk()->assertSee('unless you star it');

        $this->artisan('recordings:prune')->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertNotNull($starred->fresh());
        $this->assertNotNull($unseen->fresh());
    }

    public function test_next_and_previous_walk_the_filtered_list(): void
    {
        $admin = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'password' => bcrypt('x'), 'role' => 'admin']);
        $make = fn ($uuid, $mins, $extra = []) => SessionRecording::create(['uuid' => $uuid, 'started_at' => now()->subMinutes($mins), 'last_event_at' => now(), 'duration_seconds' => 30] + $extra);
        $newest = $make('11111111-2222-4333-8444-555555555555', 10, ['ordered' => true]);
        $middle = $make('22222222-2222-4333-8444-555555555555', 20);
        $oldest = $make('33333333-2222-4333-8444-555555555555', 30, ['ordered' => true]);

        // Unfiltered: newest ← middle → oldest.
        $this->actingAs($admin)->get(route('admin.recordings.show', $middle))->assertOk()
            ->assertSee(route('admin.recordings.show', $oldest), false)
            ->assertSee(route('admin.recordings.show', $newest), false)
            ->assertSee('data-rec-next class', false)->assertSee('data-rec-prev class', false);

        // Within "Bought", the middle one is skipped and the filter is carried.
        $this->actingAs($admin)->get(route('admin.recordings.show', [$newest, 'outcome' => 'ordered']))->assertOk()
            ->assertSee(e(route('admin.recordings.show', [$oldest, 'outcome' => 'ordered'])), false)
            ->assertDontSee(route('admin.recordings.show', $middle), false)
            ->assertDontSee('data-rec-prev class', false);
    }

    public function test_placing_an_order_marks_the_shoppers_recording_bought(): void
    {
        $this->upload(0, $this->events(1_796_138_709_775))->assertNoContent();
        $rec = SessionRecording::sole();
        $this->assertFalse($rec->ordered);

        $product = Product::create(['name' => 'Ring', 'slug' => 'ring', 'status' => 'published', 'price' => 900, 'manage_stock' => false, 'in_stock' => true]);
        $this->post('/cart/add/ring', ['qty' => 1]);
        $this->post('/checkout', ['name' => 'B', 'phone' => '01712345678', 'address' => 'Road 1, Dhaka', 'is_inside_dhaka' => 1])->assertRedirect();

        $order = Order::sole();
        $rec->refresh();
        $this->assertTrue($rec->ordered);
        $this->assertSame($order->order_number, $rec->order_number);
        $this->assertSame('Bought', $rec->outcome()[0]);
    }

    private function inertiaHeaders(): array
    {
        Category::create(['name' => 'Rings', 'slug' => 'rings', 'is_active' => true]);
        Product::create(['name' => 'Pearl Ring', 'slug' => 'pearl-ring', 'status' => 'published', 'price' => 1500, 'category_id' => Category::first()->id, 'manage_stock' => false]);

        return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Requested-With' => 'XMLHttpRequest', 'User-Agent' => self::CHROME];
    }

    // One request per test: the app instance outlives a request in tests and
    // re-runs earlier terminating callbacks, which is where visits are written.

    public function test_a_product_opened_by_inertia_navigation_counts_as_a_view(): void
    {
        $this->asSeenBrowser()->withHeaders($this->inertiaHeaders())->get('/product/pearl-ring')->assertOk();

        $this->assertSame(1, Visit::where('event', 'product')->count());
    }

    public function test_an_inertia_partial_reload_is_not_a_new_view(): void
    {
        $this->asSeenBrowser()->withHeaders($this->inertiaHeaders() + ['X-Inertia-Partial-Component' => 'Product', 'X-Inertia-Partial-Data' => 'product'])
            ->get('/product/pearl-ring');

        $this->assertSame(0, Visit::count());
    }

    public function test_plain_xhr_is_not_a_pageview(): void
    {
        $this->asSeenBrowser()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'User-Agent' => self::CHROME])->get('/search/suggest?q=pe');

        $this->assertSame(0, Visit::count());
    }
}
