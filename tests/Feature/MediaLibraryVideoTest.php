<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Videos in the media library (owner, 2026-12-12): the picker lists them
 * next to pictures, a video can be uploaded from the picker, and a video
 * picked for the hero becomes a video slide.
 */
class MediaLibraryVideoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::disk('public')->put('hero/ring.webp', 'img');
        Storage::disk('public')->put('hero-videos/moissanite-edit.mp4', 'film');
    }

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'media@b.test'], ['name' => 'Admin', 'password' => bcrypt('secret'), 'role' => 'admin']);
    }

    protected function feed(array $query = []): array
    {
        return $this->actingAs($this->admin())
            ->getJson('/admin/media/picker'.($query ? '?'.http_build_query($query) : ''))
            ->assertOk()->json();
    }

    public function test_the_picker_lists_pictures_by_default_so_older_fields_are_unchanged(): void
    {
        $feed = $this->feed();

        $this->assertSame(['hero/ring.webp'], array_column($feed['items'], 'path'));
        $this->assertSame('image', $feed['items'][0]['type']);
    }

    public function test_the_picker_lists_videos_already_in_storage(): void
    {
        $feed = $this->feed(['type' => 'video']);

        $this->assertSame(['hero-videos/moissanite-edit.mp4'], array_column($feed['items'], 'path'));
        $this->assertSame('video', $feed['items'][0]['type']);
        $this->assertSame(['hero-videos'], $feed['folders']);
    }

    public function test_all_lists_both_and_says_which_is_which(): void
    {
        $types = collect($this->feed(['type' => 'all'])['items'])->pluck('type', 'path');

        $this->assertSame('image', $types['hero/ring.webp']);
        $this->assertSame('video', $types['hero-videos/moissanite-edit.mp4']);
        $this->assertCount(2, $types);
    }

    public function test_a_video_uploaded_from_the_picker_is_stored_as_it_is(): void
    {
        $res = $this->actingAs($this->admin())->postJson('/admin/media/upload', [
            'video' => UploadedFile::fake()->create('edit.mp4', 900, 'video/mp4'),
            'folder' => 'hero-videos',
        ])->assertOk();

        $this->assertSame('video', $res->json('type'));
        $this->assertStringStartsWith('hero-videos/', $res->json('path'));
        $this->assertStringEndsWith('.mp4', $res->json('path'));
        Storage::disk('public')->assertExists($res->json('path'));
    }

    public function test_the_upload_still_wants_a_file(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/media/upload', ['folder' => 'x'])->assertStatus(422);
    }

    public function test_a_homepage_video_shows_as_in_use_in_the_library(): void
    {
        Setting::put('home_content', ['spotlight_video' => 'hero-videos/moissanite-edit.mp4']);

        $items = $this->actingAs($this->admin())->get('/admin/media?type=video')->assertOk()->viewData('items');

        $this->assertTrue($items->firstWhere('path', 'hero-videos/moissanite-edit.mp4')['in_use']);
    }

    public function test_a_video_picked_for_the_hero_becomes_a_video_slide(): void
    {
        $this->actingAs($this->admin())->post('/admin/appearance', [
            'homepage_template' => 'couture',
            'hero_slide_urls' => [
                Storage::disk('public')->url('hero/ring.webp'),
                Storage::disk('public')->url('hero-videos/moissanite-edit.mp4'),
            ],
        ])->assertSessionHasNoErrors();

        $slides = Setting::get('home_content')['hero_slides'];
        $this->assertSame('hero/ring.webp', $slides[count($slides) - 2]['image']);
        $this->assertSame('hero-videos/moissanite-edit.mp4', $slides[count($slides) - 1]['video']);
        $this->assertArrayNotHasKey('image', $slides[count($slides) - 1]);
    }
}
