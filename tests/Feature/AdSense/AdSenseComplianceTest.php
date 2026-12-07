<?php

namespace Tests\Feature\AdSense;

use App\Enums\Content\ContentStatus;
use App\Enums\Content\ContentType;
use App\Enums\User\UserType;
use App\Models\ContactMessage;
use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdSenseComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected ?string $originalAdsTxt = null;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'creator']);
        Role::firstOrCreate(['name' => 'spectator']);

        if (File::exists(public_path('ads.txt'))) {
            $this->originalAdsTxt = File::get(public_path('ads.txt'));
        }

        // Load routes/adsense_public.php if not yet wired into routes/web.php
        if (!Route::has('legal.about')) {
            Route::middleware('web')->group(base_path('routes/adsense_public.php'));
            app('router')->getRoutes()->refreshNameLookups();
            app('router')->getRoutes()->refreshActionLookups();
        }
    }

    protected function tearDown(): void
    {
        if ($this->originalAdsTxt !== null) {
            File::put(public_path('ads.txt'), $this->originalAdsTxt);
        }

        parent::tearDown();
    }

    public function test_about_page_renders_with_platform_stats(): void
    {
        $creator = User::factory()->create([
            'user_type' => UserType::CREATOR,
            'username' => 'indie_director',
        ]);

        $movie = Movie::create([
            'title' => 'Midnight Signal',
            'description' => 'An indie sci-fi feature film.',
            'movie_video' => 'movies/midnight.mp4',
            'horizontal_image' => 'images/h.jpg',
            'vertical_image' => 'images/v.jpg',
            'user_id' => $creator->id,
        ]);

        $movie->content()->create([
            'type' => ContentType::MOVIE->value,
            'status' => ContentStatus::PUBLISHED->value,
            'user_id' => $creator->id,
        ]);

        $response = $this->get('/about');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('legal/AboutUs')
            ->where('stats.movies', 1)
            ->where('stats.creators', 1)
            ->has('stats.channels')
        );
    }

    public function test_contact_page_renders_and_accepts_valid_submission(): void
    {
        $this->get('/contact')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('legal/ContactUs'));

        $response = $this->post('/contact', [
            'name' => 'Alex Rivera',
            'email' => 'alex@example.com',
            'subject' => 'Channel Sponsorship Inquiry',
            'message' => 'Hello Impulse Media team, we would like to discuss sponsoring Channel 1.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('type', 'success');

        $this->assertDatabaseHas('contact_messages', [
            'name' => 'Alex Rivera',
            'email' => 'alex@example.com',
            'subject' => 'Channel Sponsorship Inquiry',
            'status' => 'new',
        ]);

        $this->assertSame(1, ContactMessage::count());
    }

    public function test_contact_submission_validates_required_fields(): void
    {
        $response = $this->post('/contact', [
            'name' => '',
            'email' => 'not-an-email',
            'subject' => '',
            'message' => 'short',
        ]);

        $response->assertSessionHasErrors(['name', 'email', 'subject', 'message']);
        $this->assertSame(0, ContactMessage::count());
    }

    public function test_dmca_and_advertising_policy_pages_render(): void
    {
        $this->get('/dmca')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('legal/DmcaPolicy'));

        $this->get('/advertising-policy')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('legal/AdvertisingPolicy'));
    }

    public function test_ads_txt_returns_dynamic_setting_with_fallback(): void
    {
        // Fallback to public/ads.txt when DB setting is empty
        $fallbackResponse = $this->get('/ads.txt');
        $fallbackResponse->assertStatus(200);
        $this->assertStringContainsString('text/plain', (string) $fallbackResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('google.com, pub-4197071521851440, DIRECT, f08c47fec0942fa0', $fallbackResponse->getContent());

        // Dynamic DB override
        Setting::set('adsense_publisher_id', 'ca-pub-9876543210987654', 'string');
        Setting::set('adsense_ads_txt_custom', 'example.com, 12345, RESELLER, abcdef123456', 'string');

        $dynamicResponse = $this->get('/ads.txt');
        $dynamicResponse->assertStatus(200);
        $this->assertStringContainsString('google.com, pub-9876543210987654, DIRECT, f08c47fec0942fa0', $dynamicResponse->getContent());
        $this->assertStringContainsString('example.com, 12345, RESELLER, abcdef123456', $dynamicResponse->getContent());
    }

    public function test_sitemap_xml_contains_compliance_pages_and_public_creator_channels(): void
    {
        User::factory()->create([
            'user_type' => UserType::CREATOR,
            'username' => 'cinema_studio',
        ]);

        $response = $this->get('/sitemap.xml');

        $response->assertStatus(200);
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $xml = $response->getContent();
        $this->assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $xml);
        $this->assertStringContainsString('/about</loc>', $xml);
        $this->assertStringContainsString('/contact</loc>', $xml);
        $this->assertStringContainsString('/pricing</loc>', $xml);
        $this->assertStringContainsString('/privacy-policy</loc>', $xml);
        $this->assertStringContainsString('/terms-of-service</loc>', $xml);
        $this->assertStringContainsString('/dmca</loc>', $xml);
        $this->assertStringContainsString('/advertising-policy</loc>', $xml);
        $this->assertStringContainsString('/shorts</loc>', $xml);
        $this->assertStringContainsString('/public/channel/cinema_studio/movie</loc>', $xml);
        $this->assertStringContainsString('/public/channel/cinema_studio/serie</loc>', $xml);
        $this->assertStringContainsString('/public/channel/cinema_studio/short</loc>', $xml);
    }

    public function test_non_admin_cannot_update_adsense_settings(): void
    {
        $user = User::factory()->create([
            'user_type' => UserType::SPECTATOR,
        ]);
        $user->assignRole('spectator');

        $response = $this->actingAs($user)->put('/admin/adsense-settings', [
            'adsense_publisher_id' => 'ca-pub-1111222233334444',
            'adsense_auto_ads_enabled' => true,
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertNull(Setting::where('key', 'adsense_publisher_id')->first());
    }

    public function test_admin_can_update_adsense_settings_write_ads_txt_and_sync_channels(): void
    {
        $admin = User::factory()->create([
            'user_type' => UserType::ADMIN,
            'plan_id' => null,
        ]);
        $admin->assignRole('admin');

        // Ensure channels table exists and seed 3 channels cleanly
        if (!Schema::hasTable('channels')) {
            Schema::create('channels', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->unsignedInteger('order')->default(1);
                $table->string('vast_tag_url')->nullable();
                $table->timestamps();
            });
        }

        $originalAdsTxt = File::exists(public_path('ads.txt')) ? File::get(public_path('ads.txt')) : null;

        DB::table('channels')->insert([
            ['name' => 'Impulse Cinema', 'slug' => 'impulse-cinema', 'order' => 1, 'vast_tag_url' => null],
            ['name' => 'Impulse Series', 'slug' => 'impulse-series', 'order' => 2, 'vast_tag_url' => null],
            ['name' => 'Impulse Shorts', 'slug' => 'impulse-shorts', 'order' => 3, 'vast_tag_url' => null],
        ]);

        $response = $this->actingAs($admin)->put('/admin/adsense-settings', [
            'adsense_publisher_id' => 'ca-pub-1111222233334444',
            'adsense_auto_ads_enabled' => true,
            'adsense_slot_hero_banner' => '1111111111',
            'adsense_slot_catalog_banner' => '2222222222',
            'adsense_slot_sidebar' => '3333333333',
            'adsense_vast_tag_ch1' => 'https://pubads.g.doubleclick.net/gampad/ads?iu=ch1',
            'adsense_vast_tag_ch2' => 'https://pubads.g.doubleclick.net/gampad/ads?iu=ch2',
            'adsense_vast_tag_ch3' => 'https://pubads.g.doubleclick.net/gampad/ads?iu=ch3',
            'adsense_ads_txt_custom' => 'rubiconproject.com, 9999, DIRECT, 0bfd66d529a55807',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('type', 'success');

        $this->assertSame('ca-pub-1111222233334444', Setting::get('adsense_publisher_id'));
        $this->assertTrue(Setting::get('adsense_auto_ads_enabled'));
        $this->assertSame('1111111111', Setting::get('adsense_slot_hero_banner'));
        $this->assertSame('2222222222', Setting::get('adsense_slot_catalog_banner'));
        $this->assertSame('3333333333', Setting::get('adsense_slot_sidebar'));

        $adsTxtDisk = File::get(public_path('ads.txt'));
        $this->assertStringContainsString('google.com, pub-1111222233334444, DIRECT, f08c47fec0942fa0', $adsTxtDisk);
        $this->assertStringContainsString('rubiconproject.com, 9999, DIRECT, 0bfd66d529a55807', $adsTxtDisk);

        $this->assertSame(
            'https://pubads.g.doubleclick.net/gampad/ads?iu=ch1',
            DB::table('channels')->where('order', 1)->value('vast_tag_url')
        );
        $this->assertSame(
            'https://pubads.g.doubleclick.net/gampad/ads?iu=ch2',
            DB::table('channels')->where('order', 2)->value('vast_tag_url')
        );
        $this->assertSame(
            'https://pubads.g.doubleclick.net/gampad/ads?iu=ch3',
            DB::table('channels')->where('order', 3)->value('vast_tag_url')
        );

        // Verify /admin/ads passes adsenseSettings prop
        $this->actingAs($admin)->get(route('admin.ads.index'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('admin/ads/IndexAds')
                ->where('adsenseSettings.adsense_publisher_id', 'ca-pub-1111222233334444')
                ->where('adsenseSettings.adsense_slot_hero_banner', '1111111111')
            );

        if ($originalAdsTxt !== null) {
            File::put(public_path('ads.txt'), $originalAdsTxt);
        }
    }

    public function test_admin_adsense_settings_rejects_invalid_publisher_id(): void
    {
        $admin = User::factory()->create([
            'user_type' => UserType::ADMIN,
            'plan_id' => null,
        ]);
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->put('/admin/adsense-settings', [
            'adsense_publisher_id' => 'invalid-pub-id',
            'adsense_auto_ads_enabled' => false,
        ]);

        $response->assertSessionHasErrors(['adsense_publisher_id']);
    }
}
