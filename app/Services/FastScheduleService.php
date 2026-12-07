<?php

namespace App\Services;

use App\Enums\Content\ChapterStatus;
use App\Enums\Content\ContentStatus;
use App\Enums\Content\ContentType;
use App\Models\AdCampaign;
use App\Models\Channel;
use App\Models\ChannelAdPod;
use App\Models\ChannelSchedule;
use App\Models\ChapterSerie;
use App\Models\Content;
use App\Models\Movie;
use App\Models\Serie;
use App\Models\Short;
use Carbon\Carbon;
use DOMDocument;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FastScheduleService
{
    public const CONTENT_SECONDS_PER_HOUR = 2400;

    public const AD_SECONDS_PER_HOUR = 1200;

    public const POD_DURATION_SECONDS = 300;

    public const CONTENT_BLOCK_DURATION_SECONDS = 600;

    public const QUARTILE_SECONDS = 900;

    public const MOVIE_BRIDGE_BLOCKS = 2;

    public const FALLBACK_VIDEO_URL = '/background.mp4';

    public const FALLBACK_POSTER_URL = '/images/video_poster_placeholder.jpg';

    /**
     * Hourly pod start offsets (in minutes past the top of the hour).
     *
     * @var array<int, int>
     */
    public const POD_MINUTE_OFFSETS = [
        1 => 0,
        2 => 15,
        3 => 30,
        4 => 45,
    ];

    /**
     * Ensure the 3 default 24/7 FAST linear channels exist when the channels table is empty.
     *
     * @return Collection<int, Channel>
     */
    public function ensureDefaultChannels(): Collection
    {
        if (Channel::query()->exists()) {
            return Channel::query()->orderBy('order')->get();
        }

        $defaults = [
            [
                'name' => 'Channel 1: Impulse Cinema',
                'slug' => 'impulse-cinema',
                'description' => '24/7 curated feature films, action blockbusters, sci-fi, and independent cinema.',
                'theme_genre' => 'movies',
                'stream_type' => 'virtual_fast',
                'is_active' => true,
                'order' => 1,
            ],
            [
                'name' => 'Channel 2: Series & Drama',
                'slug' => 'series-drama',
                'description' => 'Binge-worthy drama, thriller, and episodic series running around the clock.',
                'theme_genre' => 'series',
                'stream_type' => 'virtual_fast',
                'is_active' => true,
                'order' => 2,
            ],
            [
                'name' => 'Channel 3: Indie & Creator Spotlight',
                'slug' => 'indie-spotlight',
                'description' => 'Original creator shorts, indie films, and emerging voices from Impulse Media.',
                'theme_genre' => 'shorts',
                'stream_type' => 'virtual_fast',
                'is_active' => true,
                'order' => 3,
            ],
        ];

        foreach ($defaults as $attributes) {
            Channel::query()->create($attributes);
        }

        return Channel::query()->orderBy('order')->get();
    }

    /**
     * Create the 4 commercial pods per hour following the 40/20 dispersal formula.
     *
     * @param  array<int, int>|null  $activeCampaignIds
     */
    public function generateHourlyAdPods(ChannelSchedule $schedule, ?array $activeCampaignIds = null): void
    {
        $schedule->loadMissing('channel');
        $schedule->adPods()->delete();

        $hour = (int) substr((string) $schedule->start_time, 0, 2);
        $effectiveVastUrl = $schedule->channel?->getEffectiveVastTagUrl() ?: null;

        if ($activeCampaignIds === null) {
            $activeCampaignIds = AdCampaign::active()->pluck('id')->all();
        }

        $campaignCount = count($activeCampaignIds);
        $now = now();
        $rows = [];

        foreach (self::POD_MINUTE_OFFSETS as $podIndex => $minuteOffset) {
            $fallbackCampaignId = $campaignCount > 0
                ? $activeCampaignIds[($schedule->id + $podIndex - 1) % $campaignCount]
                : null;

            $rows[] = [
                'channel_schedule_id' => $schedule->id,
                'pod_index' => $podIndex,
                'scheduled_time' => sprintf('%02d:%02d:00', $hour, $minuteOffset),
                'duration_seconds' => self::POD_DURATION_SECONDS,
                'vast_tag_url' => $effectiveVastUrl,
                'fallback_campaign_id' => $fallbackCampaignId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        ChannelAdPod::query()->insert($rows);
    }

    /**
     * Auto-populate 24 hourly slots per day for the given date range and channel.
     */
    public function generateSmartSchedule(Channel $channel, string $startDate, int $days = 7, bool $onlyEmpty = false): void
    {
        $days = max(1, $days);
        $baseDate = Carbon::parse($startDate, 'UTC')->startOfDay();
        $startDateStr = $baseDate->format('Y-m-d');
        $endDateStr = $baseDate->copy()->addDays($days - 1)->format('Y-m-d');

        $pool = $this->buildCandidatePool($channel);
        $activeCampaignIds = AdCampaign::active()->pluck('id')->all();

        DB::transaction(function () use ($channel, $baseDate, $days, $startDateStr, $endDateStr, $pool, $activeCampaignIds, $onlyEmpty): void {
            $existingKeys = [];

            if ($onlyEmpty) {
                $existingKeys = ChannelSchedule::query()
                    ->where('channel_id', $channel->id)
                    ->whereBetween('date', [$startDateStr, $endDateStr])
                    ->get(['date', 'start_time'])
                    ->mapWithKeys(fn (ChannelSchedule $s): array => ["{$s->date}|{$s->start_time}" => true])
                    ->all();
            } else {
                ChannelSchedule::query()
                    ->where('channel_id', $channel->id)
                    ->whereBetween('date', [$startDateStr, $endDateStr])
                    ->delete();
            }

            $poolCount = count($pool);
            $poolIndex = $channel->order > 0 ? ($channel->order - 1) % max(1, $poolCount) : 0;
            $activeMovieBridge = null;
            $lastTitleKey = null;

            for ($dayOffset = 0; $dayOffset < $days; $dayOffset++) {
                $dateStr = $baseDate->copy()->addDays($dayOffset)->format('Y-m-d');

                for ($hour = 0; $hour < 24; $hour++) {
                    $startTime = sprintf('%02d:00:00', $hour);
                    if ($onlyEmpty && isset($existingKeys["{$dateStr}|{$startTime}"])) {
                        $activeMovieBridge = null;
                        continue;
                    }

                    $endTime = sprintf('%02d:00:00', ($hour + 1) % 24);

                    if ($poolCount === 0) {
                        $slotData = [
                            'program_type' => 'filler',
                            'content_id' => null,
                            'chapter_id' => null,
                            'custom_title' => 'Impulse Media Broadcast Showcase',
                            'content_offset_seconds' => 0,
                        ];
                    } else {
                        $slotData = $this->nextSmartSlotPayload(
                            $pool,
                            $poolCount,
                            $poolIndex,
                            $activeMovieBridge,
                            $lastTitleKey
                        );
                    }

                    $schedule = ChannelSchedule::query()->create([
                        'channel_id' => $channel->id,
                        'date' => $dateStr,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                        'program_type' => $slotData['program_type'],
                        'content_id' => $slotData['content_id'],
                        'chapter_id' => $slotData['chapter_id'],
                        'custom_title' => $slotData['custom_title'],
                        'content_offset_seconds' => $slotData['content_offset_seconds'],
                        'duration_seconds' => self::CONTENT_SECONDS_PER_HOUR,
                        'ad_duration_seconds' => self::AD_SECONDS_PER_HOUR,
                        'status' => 'published',
                    ]);

                    $schedule->setRelation('channel', $channel);
                    $this->generateHourlyAdPods($schedule, $activeCampaignIds);
                }
            }
        });
    }

    /**
     * Compute the deterministic Master-Clock UTC live playback state for a channel.
     *
     * @return array<string, mixed>
     */
    public function getLiveState(Channel $channel, ?Carbon $nowUtc = null): array
    {
        $nowUtc = $nowUtc ? $nowUtc->copy()->setTimezone('UTC') : now('UTC');
        $today = $nowUtc->format('Y-m-d');
        $tomorrow = $nowUtc->copy()->addDay()->format('Y-m-d');

        if (! $channel->schedules()->whereDate('date', $today)->exists()) {
            $this->generateSmartSchedule($channel, $today, 2);
        } elseif ($nowUtc->hour >= 18 && ! $channel->schedules()->whereDate('date', $tomorrow)->exists()) {
            $this->generateSmartSchedule($channel, $tomorrow, 1);
        }

        $slots = $channel->schedules()
            ->with(['adPods', 'content.contentable', 'chapter.season.serie'])
            ->whereBetween('date', [$today, $tomorrow])
            ->get()
            ->keyBy(fn (ChannelSchedule $slot): string => "{$slot->date}|{$slot->start_time}");

        $currentStartTime = $nowUtc->format('H:00:00');
        $currentSlot = $slots->get("{$today}|{$currentStartTime}");

        $secondsIntoHour = ($nowUtc->minute * 60) + $nowUtc->second;
        $contentOffsetBase = $currentSlot?->content_offset_seconds ?? 0;

        $blockState = $this->calculateBlockState($secondsIntoHour, $contentOffsetBase);
        $resolvedMedia = $this->resolveSlotMedia($currentSlot, $channel);

        $effectiveVastTagUrl = $channel->getEffectiveVastTagUrl();
        $currentPod = null;
        if ($blockState['pod_index'] !== null && $currentSlot) {
            $currentPod = $currentSlot->adPods->firstWhere('pod_index', $blockState['pod_index']);
        }

        $upNext = [];
        $hourCursor = $nowUtc->copy()->startOfHour();
        for ($i = 1; $i <= 6; $i++) {
            $nextHour = $hourCursor->copy()->addHours($i);
            $nextDate = $nextHour->format('Y-m-d');
            $nextStartTime = $nextHour->format('H:00:00');
            $nextSlot = $slots->get("{$nextDate}|{$nextStartTime}");
            $nextMedia = $this->resolveSlotMedia($nextSlot, $channel);

            $upNext[] = [
                'schedule_id' => $nextSlot?->id,
                'date' => $nextDate,
                'start_time' => $nextStartTime,
                'end_time' => $nextSlot?->end_time ?? $nextHour->copy()->addHour()->format('H:00:00'),
                'slot_start' => substr($nextStartTime, 0, 5),
                'slot_end' => substr((string) ($nextSlot?->end_time ?? $nextHour->copy()->addHour()->format('H:00:00')), 0, 5),
                'start_time_utc' => $nextHour->copy()->toIso8601String(),
                'end_time_utc' => $nextHour->copy()->addHour()->toIso8601String(),
                'program_type' => $nextMedia['program_type'],
                'type' => $nextMedia['program_type'],
                'title' => $nextMedia['title'],
                'description' => $nextMedia['description'],
                'poster_url' => $nextMedia['poster_url'],
                'thumbnail_url' => $nextMedia['poster_url'],
                'content_id' => $nextSlot?->content_id,
                'chapter_id' => $nextSlot?->chapter_id,
                'content_offset_seconds' => $nextSlot?->content_offset_seconds ?? 0,
            ];
        }

        return [
            'server_time_utc' => $nowUtc->toIso8601String(),
            'seconds_into_hour' => $secondsIntoHour,
            'channel' => [
                'id' => $channel->id,
                'name' => $channel->name,
                'slug' => $channel->slug,
                'description' => $channel->description,
                'theme_genre' => $channel->theme_genre,
                'stream_type' => $channel->stream_type,
                'vast_tag_url' => $effectiveVastTagUrl,
                'order' => $channel->order,
            ],
            'current_block' => [
                'mode' => $blockState['mode'],
                'pod_index' => $blockState['pod_index'],
                'playback_offset_seconds' => $blockState['playback_offset_seconds'],
                'block_duration_seconds' => $blockState['block_duration_seconds'],
                'seconds_remaining' => $blockState['seconds_remaining'],
                'vast_tag_url' => $blockState['mode'] === 'ad_pod'
                    ? ($currentPod?->vast_tag_url ?: $effectiveVastTagUrl)
                    : $effectiveVastTagUrl,
                'fallback_campaign_id' => $currentPod?->fallback_campaign_id,
            ],
            'now_playing' => [
                'schedule_id' => $currentSlot?->id,
                'date' => $today,
                'start_time' => $currentSlot?->start_time ?? $currentStartTime,
                'end_time' => $currentSlot?->end_time ?? $hourCursor->copy()->addHour()->format('H:00:00'),
                'slot_start' => substr((string) ($currentSlot?->start_time ?? $currentStartTime), 0, 5),
                'slot_end' => substr((string) ($currentSlot?->end_time ?? $hourCursor->copy()->addHour()->format('H:00:00')), 0, 5),
                'start_time_utc' => $hourCursor->copy()->toIso8601String(),
                'end_time_utc' => $hourCursor->copy()->addHour()->toIso8601String(),
                'program_type' => $resolvedMedia['program_type'],
                'type' => $resolvedMedia['program_type'],
                'title' => $resolvedMedia['title'],
                'description' => $resolvedMedia['description'],
                'video_url' => $resolvedMedia['video_url'],
                'poster_url' => $resolvedMedia['poster_url'],
                'thumbnail_url' => $resolvedMedia['poster_url'],
                'content_id' => $currentSlot?->content_id,
                'chapter_id' => $currentSlot?->chapter_id,
                'content_offset_seconds' => $contentOffsetBase,
                'duration_seconds' => $currentSlot?->duration_seconds ?? self::CONTENT_SECONDS_PER_HOUR,
                'ad_duration_seconds' => $currentSlot?->ad_duration_seconds ?? self::AD_SECONDS_PER_HOUR,
                'url_path' => $resolvedMedia['url_path'],
                'watch_url' => $resolvedMedia['url_path'],
            ],
            'up_next' => $upNext,
        ];
    }

    /**
     * Build a valid IAB VMAP 1.0 XML document describing the 4 hourly linear ad breaks.
     */
    public function generateVmapXml(Channel $channel): string
    {
        $nowUtc = now('UTC');
        $effectiveVastUrl = $channel->getEffectiveVastTagUrl();

        $currentSlot = $channel->schedules()
            ->with('adPods')
            ->whereDate('date', $nowUtc->format('Y-m-d'))
            ->where('start_time', $nowUtc->format('H:00:00'))
            ->first();

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $vmapNamespace = 'http://www.iab.net/videosuite/vmap';
        $vmap = $dom->createElementNS($vmapNamespace, 'vmap:VMAP');
        $vmap->setAttribute('version', '1.0');
        $dom->appendChild($vmap);

        foreach (self::POD_MINUTE_OFFSETS as $podIndex => $minuteOffset) {
            $pod = $currentSlot?->adPods->firstWhere('pod_index', $podIndex);
            $tagUrl = $pod?->vast_tag_url ?: $effectiveVastUrl;

            $adBreak = $dom->createElementNS($vmapNamespace, 'vmap:AdBreak');
            $adBreak->setAttribute('timeOffset', sprintf('00:%02d:00', $minuteOffset));
            $adBreak->setAttribute('breakType', 'linear');
            $adBreak->setAttribute('breakId', "pod-{$podIndex}");

            $adSource = $dom->createElementNS($vmapNamespace, 'vmap:AdSource');
            $adSource->setAttribute('id', "pod-{$podIndex}-source");
            $adSource->setAttribute('allowMultipleAds', 'true');
            $adSource->setAttribute('followRedirects', 'true');

            $adTagUri = $dom->createElementNS($vmapNamespace, 'vmap:AdTagURI');
            $adTagUri->setAttribute('templateType', 'vast3');
            $adTagUri->appendChild($dom->createCDATASection($tagUrl));

            $adSource->appendChild($adTagUri);
            $adBreak->appendChild($adSource);
            $vmap->appendChild($adBreak);
        }

        return (string) $dom->saveXML();
    }

    /**
     * Resolve display title, description, video URL, poster URL, and detail path for a slot.
     *
     * @return array{program_type: string, title: string, description: string, video_url: string, poster_url: string, url_path: string|null}
     */
    public function resolveSlotMedia(?ChannelSchedule $slot, Channel $channel): array
    {
        if (! $slot || $slot->program_type === 'filler') {
            return [
                'program_type' => $slot?->program_type ?? 'filler',
                'title' => $slot?->custom_title ?: 'Impulse Media Broadcast Showcase',
                'description' => $channel->description ?: '24/7 Free Ad-Supported Streaming TV',
                'video_url' => self::FALLBACK_VIDEO_URL,
                'poster_url' => self::FALLBACK_POSTER_URL,
                'url_path' => null,
            ];
        }

        $contentable = $slot->content?->contentable;

        if ($slot->program_type === 'movie' && $contentable instanceof Movie) {
            return [
                'program_type' => 'movie',
                'title' => $slot->custom_title ?: $contentable->title,
                'description' => (string) ($contentable->description ?? ''),
                'video_url' => $contentable->movie_video_url ?: self::FALLBACK_VIDEO_URL,
                'poster_url' => $contentable->horizontal_image_url ?: self::FALLBACK_POSTER_URL,
                'url_path' => $contentable->url_path,
            ];
        }

        if ($slot->program_type === 'serie_episode') {
            $chapter = $slot->chapter;
            $serie = $chapter?->season?->serie ?? ($contentable instanceof Serie ? $contentable : null);

            $episodeTitle = match (true) {
                $serie !== null && $chapter !== null => "{$serie->title} — {$chapter->title}",
                $chapter !== null => $chapter->title,
                $serie !== null => $serie->title,
                default => 'Impulse Series',
            };

            return [
                'program_type' => 'serie_episode',
                'title' => $slot->custom_title ?: $episodeTitle,
                'description' => (string) ($serie?->description ?? ''),
                'video_url' => $chapter?->chapter_video_url ?: self::FALLBACK_VIDEO_URL,
                'poster_url' => $chapter?->thumbnail_url
                    ?: ($serie?->horizontal_image_url ?: self::FALLBACK_POSTER_URL),
                'url_path' => $serie?->url_path,
            ];
        }

        if ($slot->program_type === 'short_playlist' && $contentable instanceof Short) {
            $captionTitle = $contentable->text_caption
                ? Str::limit(trim($contentable->text_caption), 60)
                : 'Creator Spotlight';

            return [
                'program_type' => 'short_playlist',
                'title' => $slot->custom_title ?: $captionTitle,
                'description' => (string) ($contentable->text_caption ?? ''),
                'video_url' => $contentable->short_video_url ?: self::FALLBACK_VIDEO_URL,
                'poster_url' => self::FALLBACK_POSTER_URL,
                'url_path' => $contentable->url_path,
            ];
        }

        return [
            'program_type' => $slot->program_type,
            'title' => $slot->custom_title ?: 'Impulse Media Broadcast Showcase',
            'description' => $channel->description ?: '',
            'video_url' => self::FALLBACK_VIDEO_URL,
            'poster_url' => self::FALLBACK_POSTER_URL,
            'url_path' => null,
        ];
    }

    /**
     * Build the admin catalog list of all published Movies, Series Episodes, and Shorts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCatalogItems(): array
    {
        $items = [];

        $movies = Content::query()
            ->where('type', ContentType::MOVIE->value)
            ->where('status', ContentStatus::PUBLISHED->value)
            ->with('contentable')
            ->get();

        foreach ($movies as $content) {
            if (! $content->contentable instanceof Movie) {
                continue;
            }

            $movie = $content->contentable;
            $items[] = [
                'id' => $content->id,
                'program_type' => 'movie',
                'type' => 'movie',
                'content_id' => $content->id,
                'chapter_id' => null,
                'title' => $movie->title,
                'genre' => $movie->category?->name ?? 'Movie',
                'poster_url' => $movie->horizontal_image_url ?: self::FALLBACK_POSTER_URL,
                'thumbnail_url' => $movie->horizontal_image_url ?: self::FALLBACK_POSTER_URL,
                'duration_formatted' => '40m Broadcast Block',
            ];
        }

        $chapters = ChapterSerie::query()
            ->where('status', ChapterStatus::PUBLISHED->value)
            ->whereHas('season.serie.content', function ($query): void {
                $query->where('status', ContentStatus::PUBLISHED->value);
            })
            ->with('season.serie.content', 'season.serie.category')
            ->orderBy('season_id')
            ->orderBy('chapter_number')
            ->get();

        foreach ($chapters as $chapter) {
            $serie = $chapter->season?->serie;
            $serieContent = $serie?->content;
            if (! $serie || ! $serieContent) {
                continue;
            }

            $items[] = [
                'id' => $chapter->id,
                'program_type' => 'serie_episode',
                'type' => 'serie_episode',
                'content_id' => $serieContent->id,
                'chapter_id' => $chapter->id,
                'title' => "{$serie->title} — Ep. {$chapter->chapter_number}: {$chapter->title}",
                'series_title' => $serie->title,
                'episode_number' => $chapter->chapter_number,
                'genre' => $serie->category?->name ?? 'Series',
                'poster_url' => $chapter->thumbnail_url ?: ($serie->horizontal_image_url ?: self::FALLBACK_POSTER_URL),
                'thumbnail_url' => $chapter->thumbnail_url ?: ($serie->horizontal_image_url ?: self::FALLBACK_POSTER_URL),
                'duration_formatted' => '40m Broadcast Block',
            ];
        }

        $shorts = Content::query()
            ->where('type', ContentType::SHORT->value)
            ->where('status', ContentStatus::PUBLISHED->value)
            ->with('contentable')
            ->get();

        foreach ($shorts as $content) {
            if (! $content->contentable instanceof Short) {
                continue;
            }

            $short = $content->contentable;
            $items[] = [
                'id' => $content->id,
                'program_type' => 'short_playlist',
                'type' => 'short_playlist',
                'content_id' => $content->id,
                'chapter_id' => null,
                'title' => $short->text_caption
                    ? Str::limit(trim($short->text_caption), 60)
                    : "Creator Short #{$short->id}",
                'genre' => 'Shorts',
                'poster_url' => self::FALLBACK_POSTER_URL,
                'thumbnail_url' => self::FALLBACK_POSTER_URL,
                'duration_formatted' => '40m Loop Block',
            ];
        }

        return $items;
    }

    /**
     * Map secondsIntoHour [0..3599] across the 4 quartiles of the 40/20 linear clock.
     *
     * @return array{mode: string, pod_index: int|null, playback_offset_seconds: int, block_duration_seconds: int, seconds_remaining: int}
     */
    private function calculateBlockState(int $secondsIntoHour, int $contentOffsetBase): array
    {
        $secondsIntoHour = max(0, min(3599, $secondsIntoHour));
        $quartile = intdiv($secondsIntoHour, self::QUARTILE_SECONDS);
        $inQuartile = $secondsIntoHour % self::QUARTILE_SECONDS;

        if ($inQuartile < self::POD_DURATION_SECONDS) {
            return [
                'mode' => 'ad_pod',
                'pod_index' => $quartile + 1,
                'playback_offset_seconds' => $inQuartile,
                'block_duration_seconds' => self::POD_DURATION_SECONDS,
                'seconds_remaining' => self::POD_DURATION_SECONDS - $inQuartile,
            ];
        }

        return [
            'mode' => 'content',
            'pod_index' => null,
            'playback_offset_seconds' => $contentOffsetBase
                + ($quartile * self::CONTENT_BLOCK_DURATION_SECONDS)
                + ($inQuartile - self::POD_DURATION_SECONDS),
            'block_duration_seconds' => self::CONTENT_BLOCK_DURATION_SECONDS,
            'seconds_remaining' => self::QUARTILE_SECONDS - $inQuartile,
        ];
    }

    /**
     * Build a prioritized candidate pool for smart scheduling, filtered by channel theme when matches exist.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildCandidatePool(Channel $channel): array
    {
        $all = [];

        $movieContents = Content::query()
            ->where('type', ContentType::MOVIE->value)
            ->where('status', ContentStatus::PUBLISHED->value)
            ->with('contentable.category')
            ->get();

        foreach ($movieContents as $content) {
            $movie = $content->contentable;
            if (! $movie instanceof Movie) {
                continue;
            }

            $all[] = [
                'key' => "movie_{$content->id}",
                'program_type' => 'movie',
                'content_id' => $content->id,
                'chapter_id' => null,
                'custom_title' => null,
                'category_name' => strtolower((string) ($movie->category?->name ?? '')),
                'bridge_blocks' => self::MOVIE_BRIDGE_BLOCKS,
            ];
        }

        $chapters = ChapterSerie::query()
            ->where('status', ChapterStatus::PUBLISHED->value)
            ->whereHas('season.serie.content', function ($query): void {
                $query->where('status', ContentStatus::PUBLISHED->value);
            })
            ->with('season.serie.content', 'season.serie.category')
            ->orderBy('season_id')
            ->orderBy('chapter_number')
            ->get();

        foreach ($chapters as $chapter) {
            $serie = $chapter->season?->serie;
            $serieContent = $serie?->content;
            if (! $serie || ! $serieContent) {
                continue;
            }

            $all[] = [
                'key' => "chapter_{$chapter->id}",
                'program_type' => 'serie_episode',
                'content_id' => $serieContent->id,
                'chapter_id' => $chapter->id,
                'custom_title' => null,
                'category_name' => strtolower((string) ($serie->category?->name ?? '')),
                'bridge_blocks' => 1,
            ];
        }

        $shortContents = Content::query()
            ->where('type', ContentType::SHORT->value)
            ->where('status', ContentStatus::PUBLISHED->value)
            ->with('contentable')
            ->get();

        foreach ($shortContents as $content) {
            if (! $content->contentable instanceof Short) {
                continue;
            }

            $all[] = [
                'key' => "short_{$content->id}",
                'program_type' => 'short_playlist',
                'content_id' => $content->id,
                'chapter_id' => null,
                'custom_title' => null,
                'category_name' => '',
                'bridge_blocks' => 1,
            ];
        }

        if ($all === []) {
            return [];
        }

        $theme = strtolower(trim((string) ($channel->theme_genre ?? '')));
        if ($theme === '') {
            return $all;
        }

        $filtered = array_values(array_filter($all, function (array $item) use ($theme): bool {
            if (in_array($theme, ['movies', 'movie', 'cinema'], true)) {
                return $item['program_type'] === 'movie';
            }
            if (in_array($theme, ['series', 'serie', 'drama'], true)) {
                return $item['program_type'] === 'serie_episode';
            }
            if (in_array($theme, ['shorts', 'short', 'indie', 'creator'], true)) {
                return $item['program_type'] === 'short_playlist';
            }

            return $item['category_name'] !== '' && str_contains($item['category_name'], $theme);
        }));

        return $filtered !== [] ? $filtered : $all;
    }

    /**
     * Select the next hourly program entry while bridging multi-hour movies and avoiding back-to-back repeats.
     *
     * @param  array<int, array<string, mixed>>  $pool
     * @param  array<string, mixed>|null  $activeMovieBridge
     * @return array{program_type: string, content_id: int|null, chapter_id: int|null, custom_title: string|null, content_offset_seconds: int}
     */
    private function nextSmartSlotPayload(
        array $pool,
        int $poolCount,
        int &$poolIndex,
        ?array &$activeMovieBridge,
        ?string &$lastTitleKey
    ): array {
        if ($activeMovieBridge !== null) {
            $candidate = $activeMovieBridge['candidate'];
            $blockIndex = $activeMovieBridge['block_index'];
            $offsetSeconds = $blockIndex * self::CONTENT_SECONDS_PER_HOUR;

            if ($blockIndex + 1 >= $candidate['bridge_blocks']) {
                $activeMovieBridge = null;
            } else {
                $activeMovieBridge['block_index'] = $blockIndex + 1;
            }

            return [
                'program_type' => $candidate['program_type'],
                'content_id' => $candidate['content_id'],
                'chapter_id' => $candidate['chapter_id'],
                'custom_title' => $candidate['custom_title'],
                'content_offset_seconds' => $offsetSeconds,
            ];
        }

        $candidate = $pool[$poolIndex % $poolCount];
        $poolIndex++;

        if ($poolCount > 1 && $candidate['key'] === $lastTitleKey) {
            $candidate = $pool[$poolIndex % $poolCount];
            $poolIndex++;
        }

        $lastTitleKey = $candidate['key'];

        if (($candidate['bridge_blocks'] ?? 1) > 1) {
            $activeMovieBridge = [
                'candidate' => $candidate,
                'block_index' => 1,
            ];
        }

        return [
            'program_type' => $candidate['program_type'],
            'content_id' => $candidate['content_id'],
            'chapter_id' => $candidate['chapter_id'],
            'custom_title' => $candidate['custom_title'],
            'content_offset_seconds' => 0,
        ];
    }
}
