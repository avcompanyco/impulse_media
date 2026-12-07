<?php

namespace Tests\Feature\Channels;

use App\Enums\Content\ChapterStatus;
use App\Enums\Content\ContentStatus;
use App\Enums\Content\ContentType;
use App\Enums\User\UserType;
use App\Http\Controllers\Channel\LiveTvController;
use App\Models\AdCampaign;
use App\Models\Category;
use App\Models\Channel;
use App\Models\ChannelAdPod;
use App\Models\ChannelSchedule;
use App\Models\ChapterSerie;
use App\Models\Movie;
use App\Models\SeasonSerie;
use App\Models\Serie;
use App\Models\Setting;
use App\Models\Short;
use App\Models\Subcategory;
use App\Models\User;
use App\Services\FastScheduleService;
use Carbon\Carbon;
use Database\Seeders\LinearChannelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FastLinearChannelTest extends TestCase
{
    use RefreshDatabase;

    private FastScheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(FastScheduleService::class);

        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'creator']);
        Role::firstOrCreate(['name' => 'spectator']);

        // Allow assertInertia to verify controller props before frontend Vue pages are wired
        Config::set('inertia.testing.ensure_pages_exist', false);

        if (! Route::has('api.channels.index')) {
            Route::middleware('web')->group(base_path('routes/fast_channels.php'));
        }

        if (! Route::has('test.live-tv.landing')) {
            Route::middleware('web')
                ->get('/__test-live-tv-landing', [LiveTvController::class, 'landing'])
                ->name('test.live-tv.landing');
        }
    }

    private function createAdmin(): User
    {
        $admin = User::factory()->create([
            'user_type' => UserType::ADMIN,
            'plan_id' => null,
        ]);
        $admin->assignRole('admin');

        return $admin;
    }

    private function createCreator(): User
    {
        $creator = User::factory()->create([
            'user_type' => UserType::CREATOR,
        ]);
        $creator->assignRole('creator');

        return $creator;
    }

    private function createPublishedMovie(User $creator, string $title, ?Category $category = null): Movie
    {
        $movie = Movie::create([
            'title' => $title,
            'description' => "{$title} description",
            'movie_video' => 'movies/' . slugify($title) . '.mp4',
            'horizontal_image' => 'images/' . slugify($title) . '_h.jpg',
            'vertical_image' => 'images/' . slugify($title) . '_v.jpg',
            'user_id' => $creator->id,
            'category_id' => $category?->id,
        ]);

        $movie->content()->create([
            'type' => ContentType::MOVIE->value,
            'status' => ContentStatus::PUBLISHED->value,
            'user_id' => $creator->id,
            'ppv_price' => 4.99,
            'allow_membership' => true,
        ]);

        return $movie->fresh('content');
    }

    private function createPublishedSeriesEpisode(User $creator, string $serieTitle, string $episodeTitle): ChapterSerie
    {
        $serie = Serie::create([
            'title' => $serieTitle,
            'description' => "{$serieTitle} description",
            'horizontal_image' => 'images/serie_h.jpg',
            'vertical_image' => 'images/serie_v.jpg',
            'user_id' => $creator->id,
        ]);

        $serie->content()->create([
            'type' => ContentType::SERIE->value,
            'status' => ContentStatus::PUBLISHED->value,
            'user_id' => $creator->id,
            'ppv_price' => 0,
            'allow_membership' => true,
        ]);

        $season = SeasonSerie::create([
            'serie_id' => $serie->id,
            'user_id' => $creator->id,
        ]);

        return ChapterSerie::create([
            'chapter_number' => 1,
            'title' => $episodeTitle,
            'thumbnail' => 'images/ep1_thumb.jpg',
            'chapter_video' => 'series/ep1.mp4',
            'status' => ChapterStatus::PUBLISHED->value,
            'season_id' => $season->id,
            'user_id' => $creator->id,
        ]);
    }

    private function createPublishedShort(User $creator, string $caption): Short
    {
        $short = Short::create([
            'short_video' => 'shorts/' . slugify($caption) . '.mp4',
            'text_caption' => $caption,
            'user_id' => $creator->id,
        ]);

        $short->content()->create([
            'type' => ContentType::SHORT->value,
            'status' => ContentStatus::PUBLISHED->value,
            'user_id' => $creator->id,
        ]);

        return $short->fresh('content');
    }

    public function test_ensure_default_channels_creates_three_channels_idempotently(): void
    {
        $channels = $this->service->ensureDefaultChannels();

        $this->assertCount(3, $channels);
        $this->assertSame('Channel 1: Impulse Cinema', $channels[0]->name);
        $this->assertSame('Channel 2: Series & Drama', $channels[1]->name);
        $this->assertSame('Channel 3: Indie & Creator Spotlight', $channels[2]->name);

        // Second call must not duplicate
        $channelsAgain = $this->service->ensureDefaultChannels();
        $this->assertCount(3, $channelsAgain);
        $this->assertDatabaseCount('channels', 3);
    }

    public function test_linear_channel_seeder_populates_seven_days_and_ad_pods(): void
    {
        $this->seed(LinearChannelSeeder::class);

        $this->assertDatabaseCount('channels', 3);
        $this->assertDatabaseCount('channel_schedules', 3 * 7 * 24);
        $this->assertDatabaseCount('channel_ad_pods', 3 * 7 * 24 * 4);
    }

    public function test_smart_schedule_falls_back_to_filler_when_database_has_no_content(): void
    {
        $channels = $this->service->ensureDefaultChannels();
        $today = '2026-12-06';

        $this->service->generateSmartSchedule($channels[0], $today, 1);

        $slots = ChannelSchedule::query()
            ->where('channel_id', $channels[0]->id)
            ->orderBy('start_time')
            ->get();

        $this->assertCount(24, $slots);
        $this->assertTrue($slots->every(fn (ChannelSchedule $slot): bool => $slot->program_type === 'filler'));

        $state = $this->service->getLiveState($channels[0], Carbon::parse('2026-12-06 14:10:00', 'UTC'));
        $this->assertSame('/background.mp4', $state['now_playing']['video_url']);
        $this->assertSame('/images/video_poster_placeholder.jpg', $state['now_playing']['poster_url']);
    }

    public function test_smart_schedule_filters_by_theme_bridges_movies_and_avoids_back_to_back_repeats(): void
    {
        $creator = $this->createCreator();
        $category = Category::create(['name' => 'Action', 'image' => 'cat.jpg']);
        Subcategory::create(['name' => 'Thriller', 'category_id' => $category->id]);

        $movieA = $this->createPublishedMovie($creator, 'Alpha Movie', $category);
        $movieB = $this->createPublishedMovie($creator, 'Beta Movie', $category);
        $episode = $this->createPublishedSeriesEpisode($creator, 'Impulse Drama', 'Pilot');
        $short = $this->createPublishedShort($creator, 'Indie Reel 1');

        $channels = $this->service->ensureDefaultChannels();
        $today = '2026-12-06';

        // Channel 1 (movies): bridges 2 hours per movie (offset 0 then 2400) and alternates Alpha -> Beta
        $this->service->generateSmartSchedule($channels[0], $today, 1);
        $ch1Slots = ChannelSchedule::query()
            ->where('channel_id', $channels[0]->id)
            ->orderBy('start_time')
            ->get();

        $this->assertSame('movie', $ch1Slots[0]->program_type);
        $this->assertSame($movieA->content->id, $ch1Slots[0]->content_id);
        $this->assertSame(0, $ch1Slots[0]->content_offset_seconds);

        $this->assertSame('movie', $ch1Slots[1]->program_type);
        $this->assertSame($movieA->content->id, $ch1Slots[1]->content_id);
        $this->assertSame(2400, $ch1Slots[1]->content_offset_seconds);

        $this->assertSame($movieB->content->id, $ch1Slots[2]->content_id);
        $this->assertSame(0, $ch1Slots[2]->content_offset_seconds);

        $this->assertSame($movieB->content->id, $ch1Slots[3]->content_id);
        $this->assertSame(2400, $ch1Slots[3]->content_offset_seconds);

        // Channel 2 (series): picks published series episodes
        $this->service->generateSmartSchedule($channels[1], $today, 1);
        $ch2First = ChannelSchedule::query()->where('channel_id', $channels[1]->id)->first();
        $this->assertSame('serie_episode', $ch2First->program_type);
        $this->assertSame($episode->id, $ch2First->chapter_id);

        // Channel 3 (shorts): picks published shorts
        $this->service->generateSmartSchedule($channels[2], $today, 1);
        $ch3First = ChannelSchedule::query()->where('channel_id', $channels[2]->id)->first();
        $this->assertSame('short_playlist', $ch3First->program_type);
        $this->assertSame($short->content->id, $ch3First->content_id);
    }

    public function test_master_clock_40_20_quartile_calculations_and_auto_healing(): void
    {
        $creator = $this->createCreator();
        $movie = $this->createPublishedMovie($creator, 'Clock Test Movie');
        $channels = $this->service->ensureDefaultChannels();
        $channel = $channels[0];

        Setting::set('adsense_vast_tag_ch1', 'https://ads.example.com/vast?ch=1');

        // Do NOT pre-generate schedule — verify getLiveState auto-heals 2 days
        $baseHour = Carbon::parse('2026-12-06 14:00:00', 'UTC');
        $initialState = $this->service->getLiveState($channel, $baseHour);

        $this->assertDatabaseHas('channel_schedules', [
            'channel_id' => $channel->id,
            'date' => '2026-12-06',
            'start_time' => '14:00:00',
        ]);
        $this->assertDatabaseHas('channel_schedules', [
            'channel_id' => $channel->id,
            'date' => '2026-12-07',
            'start_time' => '00:00:00',
        ]);

        // Set a deterministic bridged offset (2400s) on the 14:00 slot to verify offset math
        ChannelSchedule::query()
            ->where('channel_id', $channel->id)
            ->whereDate('date', '2026-12-06')
            ->where('start_time', '14:00:00')
            ->update(['content_offset_seconds' => 2400, 'content_id' => $movie->content->id]);

        // Verify all 4 quartiles and edge seconds
        $assertions = [
            ['00:00', 'ad_pod', 1, 0, 300, 300],
            ['04:59', 'ad_pod', 1, 299, 300, 1],
            ['05:00', 'content', null, 2400, 600, 600],
            ['15:00', 'ad_pod', 2, 0, 300, 300],
            ['20:00', 'content', null, 3000, 600, 600],
            ['30:00', 'ad_pod', 3, 0, 300, 300],
            ['35:00', 'content', null, 3600, 600, 600],
            ['45:00', 'ad_pod', 4, 0, 300, 300],
            ['50:00', 'content', null, 4200, 600, 600],
            ['59:59', 'content', null, 4799, 600, 1],
        ];

        foreach ($assertions as [$minSec, $mode, $podIndex, $expectedOffset, $expectedDuration, $expectedRemaining]) {
            $now = Carbon::parse("2026-12-06 14:{$minSec}", 'UTC');
            $state = $this->service->getLiveState($channel, $now);

            $this->assertSame($mode, $state['current_block']['mode'], "Failed mode at 14:{$minSec}");
            $this->assertSame($podIndex, $state['current_block']['pod_index'], "Failed pod_index at 14:{$minSec}");
            $this->assertSame($expectedOffset, $state['current_block']['playback_offset_seconds'], "Failed offset at 14:{$minSec}");
            $this->assertSame($expectedDuration, $state['current_block']['block_duration_seconds'], "Failed duration at 14:{$minSec}");
            $this->assertSame($expectedRemaining, $state['current_block']['seconds_remaining'], "Failed remaining at 14:{$minSec}");
        }

        // Verify VAST fallback from Setting::get('adsense_vast_tag_ch1') and 6 up_next items
        $this->assertSame('https://ads.example.com/vast?ch=1', $initialState['channel']['vast_tag_url']);
        $this->assertCount(6, $initialState['up_next']);
        $this->assertSame('15:00:00', $initialState['up_next'][0]['start_time']);
        $this->assertSame('20:00:00', $initialState['up_next'][5]['start_time']);

        // Verify midnight rollover in up_next at 22:00 UTC
        $lateState = $this->service->getLiveState($channel, Carbon::parse('2026-12-06 22:10:00', 'UTC'));
        $this->assertCount(6, $lateState['up_next']);
        $this->assertSame('23:00:00', $lateState['up_next'][0]['start_time']);
        $this->assertSame('2026-12-07', $lateState['up_next'][1]['date']);
        $this->assertSame('00:00:00', $lateState['up_next'][1]['start_time']);
    }

    public function test_public_fast_api_endpoints_and_vmap_xml_and_landing_page(): void
    {
        $creator = $this->createCreator();
        $this->createPublishedMovie($creator, 'Hero Feature Film');

        $campaign = AdCampaign::create([
            'name' => 'Sponsor Spot',
            'company_name' => 'Impulse Sponsor',
            'media_path' => 'ads/sponsor.mp4',
            'media_type' => 'video',
            'status' => 'active',
        ]);
        $campaign->mediaItems()->create([
            'media_path' => 'ads/sponsor_item.mp4',
            'media_type' => 'video',
        ]);

        Setting::set('adsense_vast_tag_ch1', 'https://pubads.g.doubleclick.net/gampad/ads?sz=640x480');

        // Channels JSON
        $channelsResponse = $this->getJson(route('api.channels.index'));
        $channelsResponse->assertOk()
            ->assertJsonCount(3, 'channels');

        $slug = $channelsResponse->json('channels.0.slug');

        // Live-state JSON
        $liveStateResponse = $this->getJson(route('api.channels.live-state', $slug));
        $liveStateResponse->assertOk()
            ->assertJsonStructure([
                'server_time_utc',
                'channel' => ['id', 'name', 'slug', 'vast_tag_url'],
                'current_block' => ['mode', 'pod_index', 'playback_offset_seconds', 'block_duration_seconds', 'seconds_remaining'],
                'now_playing' => ['title', 'video_url', 'poster_url', 'program_type'],
                'up_next',
            ]);

        // VMAP XML
        $vmapResponse = $this->get(route('api.channels.vmap', $slug));
        $vmapResponse->assertOk();
        $this->assertStringContainsString('application/xml', (string) $vmapResponse->headers->get('Content-Type'));

        $xml = simplexml_load_string($vmapResponse->getContent());
        $this->assertNotFalse($xml);

        $namespaces = $xml->getNamespaces(true);
        $vmapChildren = $xml->children($namespaces['vmap']);
        $this->assertCount(4, $vmapChildren->AdBreak);
        $this->assertSame('00:00:00', (string) $vmapChildren->AdBreak[0]->attributes()->timeOffset);
        $this->assertSame('00:15:00', (string) $vmapChildren->AdBreak[1]->attributes()->timeOffset);
        $this->assertSame('00:30:00', (string) $vmapChildren->AdBreak[2]->attributes()->timeOffset);
        $this->assertSame('00:45:00', (string) $vmapChildren->AdBreak[3]->attributes()->timeOffset);

        // Landing Inertia props
        $landingResponse = $this->get(route('home'));
        $landingResponse->assertOk();
        $landingResponse->assertInertia(fn ($page) => $page
            ->component('HeroLiveTV')
            ->has('channels', 3)
            ->has('initialChannel')
            ->has('initialLiveState')
            ->has('featuredCatalog', 1)
            ->has('publicAdCampaigns', 1)
        );

        // /shorts stays accessible
        $this->get(route('public.shorts'))->assertOk();
    }

    public function test_admin_channel_schedule_endpoints_enforce_auth_and_manage_slots(): void
    {
        $creator = $this->createCreator();
        $admin = $this->createAdmin();
        $movie = $this->createPublishedMovie($creator, 'Admin Scheduled Movie');

        $channels = $this->service->ensureDefaultChannels();
        $channel = $channels[0];

        // Non-admin cannot access admin schedule dashboard
        $this->actingAs($creator)
            ->get(route('admin.channels.schedule'))
            ->assertRedirect(route('dashboard'));

        // Admin views schedule dashboard
        $this->actingAs($admin)
            ->get(route('admin.channels.schedule'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/channels/ScheduleDashboard')
                ->has('channels', 3)
                ->has('catalogItems', 1)
            );

        // Admin updates channel metadata & VAST tag
        $this->actingAs($admin)
            ->put(route('admin.channels.update', $channel), [
                'name' => 'Channel 1: Prime Cinema',
                'description' => 'Updated cinema description',
                'theme_genre' => 'movies',
                'vast_tag_url' => 'https://vast.example.com/ch1.xml',
                'is_active' => true,
            ])
            ->assertRedirect();

        $channel->refresh();
        $this->assertSame('Channel 1: Prime Cinema', $channel->name);
        $this->assertSame('https://vast.example.com/ch1.xml', $channel->vast_tag_url);

        // Admin stores/replaces an hourly slot and generates 4 ad pods
        $this->actingAs($admin)
            ->post(route('admin.channels.schedule.store'), [
                'channel_id' => $channel->id,
                'date' => '2026-12-06',
                'start_time' => '18:00:00',
                'program_type' => 'movie',
                'content_id' => $movie->content->id,
                'custom_title' => 'Prime Time Feature',
                'content_offset_seconds' => 0,
            ])
            ->assertRedirect();

        $slot = ChannelSchedule::query()
            ->where('channel_id', $channel->id)
            ->whereDate('date', '2026-12-06')
            ->where('start_time', '18:00:00')
            ->first();

        $this->assertNotNull($slot);
        $this->assertSame('19:00:00', $slot->end_time);
        $this->assertSame(4, $slot->adPods()->count());
        $this->assertSame(['18:00:00', '18:15:00', '18:30:00', '18:45:00'], $slot->adPods()->pluck('scheduled_time')->all());

        // Admin deletes slot (cascades pods)
        $this->actingAs($admin)
            ->delete(route('admin.channels.schedule.destroy', $slot))
            ->assertRedirect();

        $this->assertDatabaseMissing('channel_schedules', ['id' => $slot->id]);
        $this->assertSame(0, ChannelAdPod::query()->where('channel_schedule_id', $slot->id)->count());

        // Admin triggers smart shuffle (full regenerate)
        $this->actingAs($admin)
            ->post(route('admin.channels.smart-shuffle', $channel), [
                'date' => '2026-12-06',
                'days' => 2,
                'only_empty' => false,
            ])
            ->assertRedirect()
            ->assertSessionHas('type', 'success');

        $this->assertSame(48, ChannelSchedule::query()->where('channel_id', $channel->id)->count());

        // Delete one hour and test only_empty = true preserves manual custom_title while filling gap
        $manualSlot = ChannelSchedule::query()
            ->where('channel_id', $channel->id)
            ->whereDate('date', '2026-12-06')
            ->where('start_time', '20:00:00')
            ->firstOrFail();
        $manualSlot->update(['custom_title' => 'Pinned Special Premiere']);

        $emptySlot = ChannelSchedule::query()
            ->where('channel_id', $channel->id)
            ->whereDate('date', '2026-12-06')
            ->where('start_time', '21:00:00')
            ->firstOrFail();
        $emptySlot->delete();

        $this->actingAs($admin)
            ->post(route('admin.channels.smart-shuffle', $channel), [
                'date' => '2026-12-06',
                'days' => 1,
                'only_empty' => true,
            ])
            ->assertRedirect();

        $this->assertSame(
            'Pinned Special Premiere',
            ChannelSchedule::query()
                ->where('channel_id', $channel->id)
                ->whereDate('date', '2026-12-06')
                ->where('start_time', '20:00:00')
                ->value('custom_title')
        );
        $this->assertTrue(
            ChannelSchedule::query()
                ->where('channel_id', $channel->id)
                ->whereDate('date', '2026-12-06')
                ->where('start_time', '21:00:00')
                ->exists()
        );

        // Verify up_next includes UTC ISO timestamps for consistent local conversion
        $liveState = $this->service->getLiveState($channel);
        $this->assertNotEmpty($liveState['up_next'][0]['start_time_utc'] ?? null);
        $this->assertNotEmpty($liveState['up_next'][0]['end_time_utc'] ?? null);
    }
}
