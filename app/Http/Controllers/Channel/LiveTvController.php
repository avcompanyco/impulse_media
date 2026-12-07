<?php

namespace App\Http\Controllers\Channel;

use App\Enums\Content\ContentStatus;
use App\Enums\Content\ContentType;
use App\Http\Controllers\Controller;
use App\Models\AdCampaign;
use App\Models\Channel;
use App\Models\Content;
use App\Models\Movie;
use App\Models\Serie;
use App\Services\FastScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class LiveTvController extends Controller
{
    public function __construct(
        private readonly FastScheduleService $fastScheduleService
    ) {}

    /**
     * Render the public Hero Live TV landing page with 24/7 FAST channels and catalog preview.
     */
    public function landing(Request $request): InertiaResponse
    {
        $this->fastScheduleService->ensureDefaultChannels();

        $channels = Channel::query()
            ->where('is_active', true)
            ->orderBy('order')
            ->get();

        $requestedSlug = $request->query('channel');
        $initialChannel = ($requestedSlug ? $channels->firstWhere('slug', $requestedSlug) : null)
            ?? $channels->first();

        $serializedChannels = $channels->map(fn (Channel $channel): array => $this->serializeChannel($channel))->values();

        $initialLiveState = $initialChannel
            ? $this->fastScheduleService->getLiveState($initialChannel)
            : null;

        return Inertia::render('HeroLiveTV', [
            'channels' => $serializedChannels,
            'initialChannel' => $initialChannel ? $this->serializeChannel($initialChannel) : null,
            'initialLiveState' => $initialLiveState,
            'featuredCatalog' => $this->getFeaturedCatalog(),
            'publicAdCampaigns' => $this->getPublicAdCampaigns(),
        ]);
    }

    /**
     * Return JSON list of active 24/7 FAST linear channels.
     */
    public function channels(): JsonResponse
    {
        $this->fastScheduleService->ensureDefaultChannels();

        $channels = Channel::query()
            ->where('is_active', true)
            ->orderBy('order')
            ->get()
            ->map(fn (Channel $channel): array => $this->serializeChannel($channel))
            ->values();

        return response()->json([
            'channels' => $channels,
        ]);
    }

    /**
     * Return the UTC master-clock live playback state JSON for a channel slug.
     */
    public function liveState(string $slug): JsonResponse
    {
        $this->fastScheduleService->ensureDefaultChannels();

        $channel = Channel::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        return response()->json(
            $this->fastScheduleService->getLiveState($channel)
        );
    }

    /**
     * Return the IAB VMAP 1.0 XML ad-break schedule for a channel slug.
     */
    public function vmap(string $slug): HttpResponse
    {
        $this->fastScheduleService->ensureDefaultChannels();

        $channel = Channel::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        return response(
            $this->fastScheduleService->generateVmapXml($channel),
            200,
            ['Content-Type' => 'application/xml; charset=utf-8']
        );
    }

    /**
     * Serialize a Channel model for public player consumption.
     *
     * @return array<string, mixed>
     */
    private function serializeChannel(Channel $channel): array
    {
        return [
            'id' => $channel->id,
            'name' => $channel->name,
            'slug' => $channel->slug,
            'description' => $channel->description,
            'theme_genre' => $channel->theme_genre,
            'stream_type' => $channel->stream_type,
            'vast_tag_url' => $channel->getEffectiveVastTagUrl(),
            'order' => $channel->order,
            'channel_number' => $channel->order,
            'is_active' => $channel->is_active,
        ];
    }

    /**
     * Load up to 8 published Movies/Series for the public landing catalog showcase.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getFeaturedCatalog(): array
    {
        $contents = Content::query()
            ->whereIn('type', [ContentType::MOVIE->value, ContentType::SERIE->value])
            ->where('status', ContentStatus::PUBLISHED->value)
            ->with('contentable.category')
            ->orderByDesc('is_featured')
            ->orderByDesc('views_count')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $items = [];
        foreach ($contents as $content) {
            $item = $content->contentable;
            if (! $item instanceof Movie && ! $item instanceof Serie) {
                continue;
            }

            $items[] = [
                'id' => $content->id,
                'contentable_id' => $item->id,
                'type' => $content->type->value,
                'title' => $item->title,
                'description' => $item->description,
                'horizontal_image_url' => $item->horizontal_image_url,
                'vertical_image_url' => $item->vertical_image_url,
                'poster_url' => $item->horizontal_image_url,
                'category' => $item->category?->name ?? 'Featured',
                'genre' => $item->category?->name ?? 'Featured',
                'ppv_price' => (float) ($content->ppv_price ?? 0),
                'allow_membership' => (bool) $content->allow_membership,
                'url_path' => $item->url_path,
                'watch_url' => auth()->check() ? $item->url_path : null,
            ];
        }

        return $items;
    }

    /**
     * Flatten active AdCampaign media items for guest commercial pod playback.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getPublicAdCampaigns(): array
    {
        $campaigns = AdCampaign::active()->with('mediaItems')->get();
        $flattened = [];

        foreach ($campaigns as $campaign) {
            if ($campaign->mediaItems->isNotEmpty()) {
                foreach ($campaign->mediaItems as $media) {
                    $url = $media->media_url;
                    if ($url === '') {
                        continue;
                    }

                    $flattened[] = [
                        'id' => $media->id,
                        'campaign_id' => $campaign->id,
                        'campaign_name' => $campaign->name,
                        'name' => $campaign->name,
                        'company_name' => $campaign->company_name,
                        'media_type' => $media->media_type,
                        'media_url' => $url,
                    ];
                }

                continue;
            }

            if ($campaign->media_path && $campaign->media_url !== '') {
                $flattened[] = [
                    'id' => "legacy_{$campaign->id}",
                    'campaign_id' => $campaign->id,
                    'campaign_name' => $campaign->name,
                    'name' => $campaign->name,
                    'company_name' => $campaign->company_name,
                    'media_type' => $campaign->media_type,
                    'media_url' => $campaign->media_url,
                ];
            }
        }

        return $flattened;
    }
}
