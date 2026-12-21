<?php

namespace Tests\Feature;

use App\Models\AdAction;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminAlerts;
use App\Services\Meta\AdGuards;
use App\Services\Meta\MetaAdSpendSync;
use App\Services\Meta\MetaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Admin → Meta ads → Manage (2026-12-18; rebuilt 2026-12-22): campaigns, ad
 * sets and ads in one table on Meta's purchase count, each with its twin
 * after cancellations, and every control — on/off, budgets, rename, copy,
 * several at once, undo, and the pause-only guards.
 */
class AdsPageTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    /** @var array<int, Request> Every request sent to Meta. */
    protected array $sent = [];

    /** What Meta answers for an object read, by id. */
    protected array $objects = [];

    protected bool $metaDown = false;

    protected bool $postFails = false;

    /** Ad set 30100 holds four ads: one more than Meta copies along with it. */
    protected bool $bigAdSet = false;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00:00', 'UTC'));
        Setting::flushMemo();
        app(MetaSettings::class)->setToken('test-token');
        Setting::put(MetaAdSpendSync::OURS_KEY, ['act_111']);

        $this->objects = [
            '401' => ['account_id' => '111', 'name' => 'Winner reel', 'status' => 'ACTIVE'],
            '402' => ['account_id' => '111', 'name' => 'Burner photo', 'status' => 'ACTIVE'],
            '301' => ['account_id' => '111', 'name' => 'Set A', 'daily_budget' => '150000'],
            '201' => ['account_id' => '111', 'name' => 'Sales', 'status' => 'ACTIVE'],
            '40100' => ['account_id' => '111', 'name' => 'Winner reel', 'status' => 'ACTIVE'],
            '40200' => ['account_id' => '111', 'name' => 'Burner photo', 'status' => 'ACTIVE'],
            '30100' => ['account_id' => '111', 'name' => 'Set A', 'daily_budget' => '150000'],
            '99900' => ['account_id' => '555', 'name' => 'Another shop\'s ad', 'status' => 'ACTIVE'],
        ];
        Http::fake(fn (Request $r) => $this->answer($r));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function answer(Request $r)
    {
        $this->sent[] = $r;
        $url = $r->url();

        if ($this->metaDown) {
            return Http::response(['error' => ['message' => 'Service temporarily unavailable', 'code' => 2]], 500);
        }
        if ($r->method() === 'POST') {
            if ($this->postFails) {
                return Http::response(['error' => ['message' => 'Ad account has an unsettled balance', 'code' => 100]], 400);
            }

            if (str_contains($url, '/copies')) {
                return Http::response(['copied_ad_id' => '49900', 'copied_adset_id' => '39900']);
            }
            // Meta remembers what it was told.
            $id = basename((string) parse_url($url, PHP_URL_PATH));
            if (isset($this->objects[$id])) {
                $this->objects[$id] = array_merge($this->objects[$id], array_intersect_key($r->data(), ['status' => 1, 'daily_budget' => 1, 'name' => 1]));
            }

            return Http::response(['success' => true]);
        }
        if (str_contains($url, 'act_111/campaigns')) {
            return Http::response(['data' => [
                ['id' => '201', 'name' => 'Sales', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'objective' => 'OUTCOME_SALES'],
                ['id' => '202', 'name' => 'Old retarget', 'status' => 'PAUSED', 'effective_status' => 'PAUSED', 'daily_budget' => '50000'],
            ]]);
        }
        if (str_contains($url, 'act_111/adsets')) {
            return Http::response(['data' => [
                ['id' => '301', 'name' => 'Set A', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '150000'],
            ]]);
        }
        if (str_contains($url, 'act_111/ads')) {
            $ads = [
                ['id' => '401', 'name' => 'Winner reel', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
                ['id' => '402', 'name' => 'Burner photo', 'adset_id' => '301', 'campaign_id' => '201', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE'],
            ];
            if ($this->bigAdSet) {
                foreach (range(1, 4) as $i) {
                    $ads[] = ['id' => '5000'.$i, 'name' => 'Extra '.$i, 'adset_id' => '30100', 'campaign_id' => '201', 'status' => 'PAUSED', 'effective_status' => 'PAUSED'];
                }
            }

            return Http::response(['data' => $ads]);
        }
        if (str_contains($url, 'act_111/insights') && str_contains($url, 'breakdowns')) {
            return Http::response(['data' => str_contains($url, 'age')
                ? [['age' => '25-34', 'gender' => 'female', 'spend' => '4000', 'impressions' => '12000', 'inline_link_clicks' => '150', 'actions' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '6']]]]
                : [['publisher_platform' => 'facebook', 'platform_position' => 'feed', 'spend' => '5000', 'impressions' => '18000', 'inline_link_clicks' => '190', 'actions' => []]]]);
        }
        if (str_contains($url, 'act_111/insights')) {
            return Http::response(['data' => [
                ['ad_id' => '401', 'spend' => '2000', 'impressions' => '10000', 'reach' => '6000', 'frequency' => '1.6', 'inline_link_clicks' => '150', 'inline_link_click_ctr' => '1.5', 'cpm' => '200',
                    'actions' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '9']],
                    'action_values' => [['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => '18000']]],
                ['ad_id' => '402', 'spend' => '3000', 'impressions' => '8000', 'reach' => '2400', 'frequency' => '3.3', 'inline_link_clicks' => '40', 'inline_link_click_ctr' => '0.5', 'cpm' => '375', 'actions' => []],
            ]]);
        }
        if (preg_match('#/act_111\?#', $url)) {
            return Http::response(['name' => 'Noychoy.com', 'currency' => 'BDT', 'account_status' => 1, 'balance' => '673507', 'amount_spent' => '54393940', 'spend_cap' => '0']);
        }
        if (preg_match('#/(\d+)\?#', $url, $m) && isset($this->objects[$m[1]])) {
            return Http::response($this->objects[$m[1]]);
        }

        return Http::response(['error' => ['message' => 'Unknown path '.$url]], 404);
    }

    protected function admin(string $role = 'admin'): User
    {
        return User::firstOrCreate(['email' => $role.'@ads.test'], ['name' => 'Owner', 'password' => bcrypt('x'), 'role' => $role]);
    }

    /** Seven orders through the Winner reel: five delivered (৳700 profit each), two cancelled. */
    protected function winnerOrders(): void
    {
        foreach (['delivered', 'delivered', 'delivered', 'delivered', 'delivered', 'cancelled', 'cancelled'] as $i => $status) {
            $n = 80000 + (++$this->seq);
            $order = Order::create([
                'order_number' => (string) $n, 'customer_name' => 'Buyer', 'customer_phone' => '0171'.str_pad((string) $n, 7, '0', STR_PAD_LEFT),
                'shipping_address' => 'House 4', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0, 'total' => 1000,
                'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => $status, 'source' => 'web', 'source_content' => '401',
            ]);
            $order->items()->create(['name' => 'Ring', 'price' => 1000, 'quantity' => 1, 'subtotal' => 1000, 'cost_price' => 300]);
            $order->forceFill(['created_at' => now()->subDays($i % 3)])->save();
        }
    }

    protected function posts(): array
    {
        return array_values(array_filter($this->sent, fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), 'graph.facebook.com')));
    }

    public function test_the_table_is_on_metas_purchases_with_what_is_kept_beside_them(): void
    {
        $this->winnerOrders();

        $res = $this->actingAs($this->admin())->get('/admin/ads')->assertOk();
        $html = $res->getContent();

        $report = $res->viewData('report');
        $this->assertSame('act_111', $report['account_id']);
        // Meta counts nine purchases; five of the shop's seven orders were kept.
        $this->assertSame(9, $report['totals']['purchases']);
        $this->assertEquals(5750, $report['totals']['spend']);
        $this->assertEquals(round(5750 / 9), $report['totals']['cost_per_purchase']);
        $this->assertSame(71.4, $report['totals']['kept_pct']);
        $this->assertSame(6.4, $report['totals']['net_purchases']);
        $this->assertEquals(round(5750 / 6.4), $report['totals']['net_cpp']);
        // A delivered order earns ৳700 and 5 in 7 are delivered: ৳500 is the most a purchase may cost.
        $this->assertEquals([500, 700], [$report['limits']['limit'], $report['limits']['net_limit']]);

        $rows = $res->viewData('rows');
        $this->assertSame(['Sales', 'Old retarget'], array_column($rows['campaigns'], 'name'), 'the quiet paused campaign is listed too');
        $this->assertSame(['301'], array_column($rows['adsets'], 'id'));
        $ads = collect($rows['ads'])->keyBy('name');
        $winner = $ads['Winner reel'];
        // 2,000 + 15% VAT over nine purchases; seven tagged orders of its own, five kept.
        $this->assertEquals([9, 256, 6.4, 359, true], [$winner['purchases'], $winner['cpp'], $winner['net_purchases'], $winner['net_cpp'], $winner['own']]);
        $this->assertSame(['201', '301'], [$winner['campaign_id'], $winner['adset_id']]);
        $this->assertSame('Pause', $ads['Burner photo']['verdict'], '৳3,450 spent and no purchase');
        $this->assertEquals(1500, $rows['adsets'][0]['daily_budget']);

        foreach (['Guards', 'Changes', 'Needs attention', 'After cancellations', 'Today\'s budgets', 'Custom range'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // The AI read and the suggestion cards are gone.
        foreach (['AI read', 'What to do now', 'From Claude', 'Ask AI'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
        $this->assertStringContainsString('6,735', $html, 'what is owed to Meta');
        // Nothing is changed by looking.
        $this->assertSame([], $this->posts());
    }

    public function test_only_admins_may_open_or_change_anything(): void
    {
        $manager = $this->admin('manager');
        $this->actingAs($manager)->get('/admin/ads')->assertForbidden();
        $this->actingAs($manager)->post('/admin/ads/status', ['type' => 'ad', 'id' => '40100', 'status' => 'PAUSED'])->assertForbidden();
        $this->actingAs($manager)->postJson('/admin/ads/bulk', ['op' => 'status', 'status' => 'PAUSED', 'items' => [['type' => 'ad', 'id' => '40100']]])->assertForbidden();
        $this->actingAs($manager)->post('/admin/ads/guards', ['stop_loss' => ['on' => 1]])->assertForbidden();
        $this->assertSame([], $this->posts());
        $this->assertFalse(app(AdGuards::class)->settings()['stop_loss']['on']);
    }

    public function test_pausing_an_ad_sends_it_to_meta_and_logs_who_did_it(): void
    {
        $owner = $this->admin();

        $this->actingAs($owner)->from('/admin/ads')
            ->post('/admin/ads/status', ['type' => 'ad', 'id' => '40100', 'status' => 'PAUSED', 'source' => 'suggestion'])
            ->assertRedirect('/admin/ads')->assertSessionHas('success');

        $post = $this->posts()[0];
        $this->assertStringEndsWith('/40100', $post->url());
        $this->assertSame('PAUSED', $post['status']);

        $log = AdAction::sole();
        $this->assertTrue($log->ok);
        $this->assertSame(['ad', 'pause', 'ACTIVE', 'PAUSED', 'suggestion', $owner->id], [$log->object_type, $log->action, $log->before, $log->after, $log->source, $log->user_id]);
    }

    public function test_the_table_changes_things_without_a_reload_and_each_can_be_put_back(): void
    {
        $owner = $this->admin();

        $res = $this->actingAs($owner)->postJson('/admin/ads/status', ['type' => 'ad', 'id' => '40100', 'status' => 'PAUSED'])
            ->assertOk()->assertJson(['ok' => true, 'undo' => true]);
        $this->assertStringContainsString('Paused — “Winner reel”', $res->json('message'));

        $this->postJson('/admin/ads/undo/'.$res->json('action'))->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(['PAUSED', 'ACTIVE'], array_map(fn ($p) => $p['status'], $this->posts()));
        $this->assertSame(['manual', 'undo'], AdAction::orderBy('id')->pluck('source')->all());

        // A budget goes back to what it was.
        $budget = $this->postJson('/admin/ads/budget', ['type' => 'adset', 'id' => '30100', 'amount' => 1800])->assertOk();
        $this->postJson('/admin/ads/undo/'.$budget->json('action'))->assertOk();
        $this->assertSame(['180000', '150000'], array_map(fn ($p) => $p['daily_budget'], array_slice($this->posts(), 2)));

        // The fresh rows and the log come back as JSON for the table.
        $json = $this->getJson('/admin/ads?rows=1&period=7d')->assertOk()->json();
        $this->assertSame(['campaigns', 'adsets', 'ads'], array_keys($json['rows']));
        $this->assertCount(4, $json['log']);
        $this->assertSame('Daily budget ৳1,800 → ৳1,500', $json['log'][0]['what']);
        $this->assertSame('an undo', $json['log'][0]['via']);
        // Only the newest change to each object can be put back.
        $this->assertSame([true, false, true, false], array_column($json['log'], 'undo'));
    }

    public function test_something_in_another_businesss_account_is_never_touched(): void
    {
        $this->actingAs($this->admin())->from('/admin/ads')
            ->post('/admin/ads/status', ['type' => 'ad', 'id' => '99900', 'status' => 'PAUSED'])
            ->assertSessionHas('error', 'That isn\'t in this store\'s ad account.');

        $this->postJson('/admin/ads/rename', ['type' => 'ad', 'id' => '99900', 'name' => 'Mine now'])
            ->assertStatus(422)->assertJson(['ok' => false, 'message' => 'That isn\'t in this store\'s ad account.']);
        $this->postJson('/admin/ads/copy', ['type' => 'ad', 'id' => '99900'])->assertStatus(422);

        $this->assertSame([], $this->posts());
        $this->assertSame(0, AdAction::count());
    }

    public function test_a_budget_is_sent_in_poisha_and_a_reckless_jump_is_refused(): void
    {
        $owner = $this->admin();

        $this->actingAs($owner)->from('/admin/ads')
            ->post('/admin/ads/budget', ['type' => 'adset', 'id' => '30100', 'amount' => 6000])
            ->assertSessionHas('error');
        $this->assertSame([], $this->posts());

        $this->actingAs($owner)->from('/admin/ads')
            ->post('/admin/ads/budget', ['type' => 'adset', 'id' => '30100', 'amount' => 1800])
            ->assertSessionHas('success');
        $this->assertSame('180000', $this->posts()[0]['daily_budget']);
        $this->assertSame(['1500', '1800'], [AdAction::sole()->before, AdAction::sole()->after]);
        $this->assertSame('Daily budget ৳1,500 → ৳1,800', AdAction::sole()->describe());
    }

    public function test_a_budget_held_by_the_campaign_is_explained_not_sent(): void
    {
        $this->objects['30200'] = ['account_id' => '111', 'name' => 'CBO set'];

        $this->actingAs($this->admin())->from('/admin/ads')
            ->post('/admin/ads/budget', ['type' => 'adset', 'id' => '30200', 'amount' => 1000])
            ->assertSessionHas('error', 'This one has no daily budget of its own: its campaign holds the budget.');
        $this->assertSame([], $this->posts());
    }

    public function test_metas_refusal_is_shown_and_logged(): void
    {
        $this->postFails = true;

        $this->actingAs($this->admin())->from('/admin/ads')
            ->post('/admin/ads/status', ['type' => 'ad', 'id' => '40100', 'status' => 'PAUSED'])
            ->assertSessionHas('error');

        $this->assertFalse(AdAction::sole()->ok);
        $this->assertStringContainsString('unsettled balance', AdAction::sole()->error);
        $this->assertNull(AdAction::sole()->reverse(), 'a refused change has nothing to put back');
    }

    public function test_renaming_and_copying(): void
    {
        $this->actingAs($this->admin());

        $this->postJson('/admin/ads/rename', ['type' => 'ad', 'id' => '40100', 'name' => '  Winner reel   v2 '])
            ->assertOk()->assertJson(['ok' => true, 'undo' => false]);
        $this->assertSame('Winner reel v2', $this->posts()[0]['name']);
        $this->assertSame(['rename', 'Winner reel', 'Winner reel v2'], [AdAction::first()->action, AdAction::first()->before, AdAction::first()->after]);

        // A copy always starts paused, so it spends nothing until it is switched on.
        $copy = $this->postJson('/admin/ads/copy', ['type' => 'ad', 'id' => '40100'])->assertOk();
        $this->assertStringContainsString('the copy is paused', $copy->json('message'));
        $post = $this->posts()[1];
        $this->assertStringEndsWith('/40100/copies', $post->url());
        $this->assertSame('PAUSED', $post['status_option']);
        $this->assertSame('49900', AdAction::latest('id')->first()->after);

        // A whole campaign is not copied from here.
        $this->postJson('/admin/ads/copy', ['type' => 'campaign', 'id' => '20100'])->assertStatus(422);
        $this->assertCount(2, $this->posts());
    }

    public function test_an_ad_set_with_more_ads_than_meta_copies_is_left_to_ads_manager(): void
    {
        $this->bigAdSet = true;

        $res = $this->actingAs($this->admin())->postJson('/admin/ads/copy', ['type' => 'adset', 'id' => '30100'])->assertStatus(422);

        $this->assertStringContainsString('has 4 ads', $res->json('message'));
        $this->assertSame([], $this->posts());
    }

    public function test_several_rows_are_changed_together_and_one_refusal_does_not_stop_the_rest(): void
    {
        $this->actingAs($this->admin());

        $res = $this->postJson('/admin/ads/bulk', ['op' => 'status', 'status' => 'PAUSED', 'items' => [
            ['type' => 'ad', 'id' => '40100'], ['type' => 'ad', 'id' => '99900'], ['type' => 'ad', 'id' => '40200'],
        ]])->assertOk();

        $this->assertSame(2, $res->json('done'));
        $this->assertStringContainsString('2 paused. 1 not changed', $res->json('message'));
        $this->assertStringContainsString('this store\'s ad account', $res->json('failed.0'));
        $this->assertCount(2, $this->posts());
        $this->assertSame(['bulk', 'bulk'], AdAction::pluck('source')->all());

        $this->postJson('/admin/ads/bulk', ['op' => 'budget', 'items' => [['type' => 'adset', 'id' => '30100', 'amount' => 1800]]])
            ->assertOk()->assertJson(['done' => 1, 'message' => '1 budget changed.']);
        $this->assertSame('180000', $this->posts()[2]['daily_budget']);

        // A budget change needs the new amount for every row.
        $this->postJson('/admin/ads/bulk', ['op' => 'budget', 'items' => [['type' => 'adset', 'id' => '30100']]])->assertStatus(422);
        $this->assertCount(3, $this->posts());
    }

    public function test_guards_are_off_until_switched_on_and_then_only_pause(): void
    {
        $this->winnerOrders();
        $owner = $this->admin();
        $guards = app(AdGuards::class);

        // Shipped off: the hourly run changes nothing, though the page already
        // says what a stop-loss would pause.
        $this->assertSame(['Burner photo'], array_column($guards->due()['stop_loss'], 'name'));
        $this->assertSame([], $guards->due()['too_dear']);
        $this->artisan('ads:guards')->assertSuccessful();
        $this->assertSame([], $this->posts());
        $this->actingAs($owner)->get('/admin/ads')->assertOk()->assertSee('Right now it would pause 1 ad')->assertSee('Burner photo');

        $this->actingAs($owner)->from('/admin/ads')
            ->post('/admin/ads/guards', ['stop_loss' => ['on' => '1', 'spend' => '2500', 'days' => '3'], 'too_dear' => ['on' => '0', 'cost' => '', 'purchases' => '3', 'days' => '7']])
            ->assertRedirect('/admin/ads#guards')->assertSessionHas('success');
        Setting::flushMemo();
        $this->assertSame(['on' => true, 'spend' => 2500, 'days' => 3], $guards->settings()['stop_loss']);
        $this->assertFalse($guards->settings()['too_dear']['on']);

        $this->artisan('ads:guards')->assertSuccessful();
        $post = $this->posts()[0];
        $this->assertStringEndsWith('/402', $post->url());
        $this->assertSame('PAUSED', $post['status']);
        $log = AdAction::sole();
        $this->assertSame(['guard', 'pause', null], [$log->source, $log->action, $log->user_id]);
        $this->assertStringStartsWith('Stop-loss: ৳3,450 spent in 3 days, no purchase', $log->note);
        // It rings the owner's bell, with the reason.
        Cache::forget('admin.alerts.v1'); // the page's own bell filled it a moment ago
        $alert = app(AdminAlerts::class)->for($owner)->firstWhere('type', 'ads');
        $this->assertStringContainsString('Burner photo', $alert['title']);

        // The owner switches it back on: the guard leaves it alone.
        $this->objects['402']['status'] = 'ACTIVE';
        AdAction::create(['user_id' => $owner->id, 'object_type' => 'ad', 'object_id' => '402', 'object_name' => 'Burner photo', 'action' => 'resume', 'source' => 'manual', 'ok' => true]);
        $this->assertSame([], $guards->due()['stop_loss']);
        $this->artisan('ads:guards')->assertSuccessful();
        $this->assertCount(1, $this->posts(), 'nothing new was sent');
    }

    public function test_the_page_still_shows_from_the_sync_when_meta_is_down(): void
    {
        $this->winnerOrders();
        $this->metaDown = true;

        $html = $this->actingAs($this->admin())->get('/admin/ads')->assertOk()->getContent();

        $this->assertStringContainsString('couldn\'t be read just now', $html);
        $this->assertStringContainsString('Cost per purchase', $html);
        $this->assertStringContainsString('Meta could not be asked just now', $html);
    }

    public function test_the_account_survives_a_cache_clear_like_a_deploys(): void
    {
        Cache::flush();
        Setting::flushMemo();

        $this->actingAs($this->admin())->get('/admin/ads')->assertOk()->assertDontSee('No ad account yet');
    }

    public function test_no_account_yet_says_how_one_is_found(): void
    {
        Setting::put(MetaAdSpendSync::OURS_KEY, []);

        $this->actingAs($this->admin())->get('/admin/ads')->assertOk()->assertSee('No ad account yet');
        $this->assertSame([], $this->sent);
    }
}
