<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\ChannelSchedule;
use App\Services\FastScheduleService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AdminChannelScheduleController extends Controller
{
    public function __construct(
        private readonly FastScheduleService $fastScheduleService
    ) {}

    /**
     * Render the Admin Linear Channels & 40/20 Schedule Dashboard.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->fastScheduleService->ensureDefaultChannels();

        $channels = Channel::query()
            ->orderBy('order')
            ->get()
            ->map(function (Channel $channel): array {
                return [
                    'id' => $channel->id,
                    'name' => $channel->name,
                    'slug' => $channel->slug,
                    'description' => $channel->description,
                    'theme_genre' => $channel->theme_genre,
                    'stream_type' => $channel->stream_type,
                    'vast_tag_url' => $channel->vast_tag_url,
                    'effective_vast_tag_url' => $channel->getEffectiveVastTagUrl(),
                    'is_active' => $channel->is_active,
                    'order' => $channel->order,
                    'channel_number' => $channel->order,
                ];
            })
            ->values();

        $selectedChannelId = (int) ($request->integer('channel_id') ?: ($channels->first()['id'] ?? 0));
        $selectedDate = $this->normalizeDate($request->input('date'));

        $selectedChannel = Channel::query()->find($selectedChannelId);

        $schedules = collect();
        if ($selectedChannel) {
            $schedules = ChannelSchedule::query()
                ->with(['adPods', 'content.contentable', 'chapter.season.serie'])
                ->where('channel_id', $selectedChannel->id)
                ->whereDate('date', $selectedDate)
                ->orderBy('start_time')
                ->get()
                ->map(function (ChannelSchedule $slot) use ($selectedChannel): array {
                    $resolved = $this->fastScheduleService->resolveSlotMedia($slot, $selectedChannel);

                    return [
                        'id' => $slot->id,
                        'channel_id' => $slot->channel_id,
                        'date' => $slot->date,
                        'schedule_date' => $slot->date,
                        'hour_slot' => (int) substr((string) $slot->start_time, 0, 2),
                        'start_time' => $slot->start_time,
                        'end_time' => $slot->end_time,
                        'program_type' => $slot->program_type,
                        'content_type' => $slot->program_type,
                        'resolved_type' => $resolved['program_type'],
                        'content_id' => $slot->content_id,
                        'chapter_id' => $slot->chapter_id,
                        'custom_title' => $slot->custom_title,
                        'title' => $resolved['title'],
                        'poster_url' => $resolved['poster_url'],
                        'thumbnail_url' => $resolved['poster_url'],
                        'content_offset_seconds' => $slot->content_offset_seconds,
                        'start_offset_seconds' => $slot->content_offset_seconds,
                        'duration_seconds' => $slot->duration_seconds,
                        'ad_duration_seconds' => $slot->ad_duration_seconds,
                        'status' => $slot->status,
                        'ad_pods' => $slot->adPods->map(fn ($pod): array => [
                            'id' => $pod->id,
                            'pod_index' => $pod->pod_index,
                            'scheduled_time' => $pod->scheduled_time,
                            'duration_seconds' => $pod->duration_seconds,
                            'vast_tag_url' => $pod->vast_tag_url,
                            'fallback_campaign_id' => $pod->fallback_campaign_id,
                        ])->values(),
                    ];
                })
                ->values();
        }

        return Inertia::render('admin/channels/ScheduleDashboard', [
            'channels' => $channels,
            'selectedChannelId' => $selectedChannelId,
            'selectedDate' => $selectedDate,
            'schedules' => $schedules,
            'catalogItems' => $this->fastScheduleService->getCatalogItems(),
        ]);
    }

    /**
     * Update metadata, theme genre, VAST tag URL, or active status for a linear channel.
     */
    public function updateChannel(Request $request, Channel $channel): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'theme_genre' => ['nullable', 'string', 'max:100'],
            'vast_tag_url' => ['nullable', 'string', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $channel->update($data);

        return back()->with([
            'success' => __('Channel updated successfully.'),
            'type' => 'success',
            'title' => __('Channel Saved'),
            'message' => __('Channel settings updated successfully.'),
        ]);
    }

    /**
     * Store or replace an hourly schedule slot and regenerate its 4 commercial pods.
     */
    public function storeSlot(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channel_id' => ['required', 'integer', 'exists:channels,id'],
            'date' => ['required_without:schedule_date', 'nullable', 'date'],
            'schedule_date' => ['required_without:date', 'nullable', 'date'],
            'start_time' => ['required_without:hour_slot', 'nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'hour_slot' => ['required_without:start_time', 'nullable', 'integer', 'min:0', 'max:23'],
            'program_type' => ['required_without:content_type', 'nullable', 'string', 'in:movie,serie_episode,short_playlist,filler,episode,chapter,serie,short'],
            'content_type' => ['required_without:program_type', 'nullable', 'string', 'in:movie,serie_episode,short_playlist,filler,episode,chapter,serie,short'],
            'content_id' => ['nullable', 'integer', 'exists:contents,id'],
            'chapter_id' => ['nullable', 'integer', 'exists:chapter_series,id'],
            'custom_title' => ['nullable', 'string', 'max:255'],
            'content_offset_seconds' => ['nullable', 'integer', 'min:0'],
            'start_offset_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $rawDate = $data['date'] ?? $data['schedule_date'];
        $dateStr = Carbon::parse($rawDate, 'UTC')->format('Y-m-d');

        if (! empty($data['start_time'])) {
            $startTime = strlen($data['start_time']) === 5
                ? "{$data['start_time']}:00"
                : $data['start_time'];
        } else {
            $startTime = sprintf('%02d:00:00', (int) $data['hour_slot']);
        }

        $rawType = strtolower((string) ($data['program_type'] ?? $data['content_type'] ?? 'filler'));
        $programType = match ($rawType) {
            'episode', 'chapter', 'serie', 'serie_episode' => 'serie_episode',
            'short', 'short_playlist' => 'short_playlist',
            'movie' => 'movie',
            default => 'filler',
        };

        $offsetSeconds = (int) ($data['content_offset_seconds'] ?? $data['start_offset_seconds'] ?? 0);

        $endTime = Carbon::createFromFormat('H:i:s', $startTime, 'UTC')
            ->addHour()
            ->format('H:i:s');

        $schedule = ChannelSchedule::query()->updateOrCreate(
            [
                'channel_id' => $data['channel_id'],
                'date' => $dateStr,
                'start_time' => $startTime,
            ],
            [
                'end_time' => $endTime,
                'program_type' => $programType,
                'content_id' => $programType === 'filler' ? null : ($data['content_id'] ?? null),
                'chapter_id' => $programType === 'serie_episode' ? ($data['chapter_id'] ?? null) : null,
                'custom_title' => $data['custom_title'] ?? null,
                'content_offset_seconds' => $offsetSeconds,
                'duration_seconds' => FastScheduleService::CONTENT_SECONDS_PER_HOUR,
                'ad_duration_seconds' => FastScheduleService::AD_SECONDS_PER_HOUR,
                'status' => 'published',
            ]
        );

        $this->fastScheduleService->generateHourlyAdPods($schedule);

        return back()->with([
            'success' => __('Schedule slot saved with 40/20 commercial pods.'),
            'type' => 'success',
            'title' => __('Schedule Slot Saved'),
            'message' => __('Hour slot and 40/20 commercial pods updated.'),
        ]);
    }

    /**
     * Delete an hourly schedule slot (and cascade-delete its 4 ad pods).
     */
    public function destroySlot(ChannelSchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return back()->with([
            'success' => __('Schedule slot deleted successfully.'),
            'type' => 'success',
            'title' => __('Slot Removed'),
            'message' => __('Broadcast hour slot removed.'),
        ]);
    }

    /**
     * Auto-generate a smart multi-day 24/7 schedule for the given channel.
     */
    public function smartShuffle(Request $request, Channel $channel): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['nullable', 'date'],
            'days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'only_empty' => ['nullable', 'boolean'],
        ]);

        $startDate = $this->normalizeDate($data['date'] ?? null);
        $days = (int) ($data['days'] ?? 7);
        $onlyEmpty = (bool) ($data['only_empty'] ?? false);

        $this->fastScheduleService->generateSmartSchedule($channel, $startDate, $days, $onlyEmpty);

        return back()->with([
            'success' => __('Smart schedule generated successfully for :days day(s).', ['days' => $days]),
            'type' => 'success',
            'title' => __('Smart-Shuffle Complete'),
            'message' => __('7-day 24/7 schedule updated with 40/20 commercial pods.'),
        ]);
    }

    /**
     * Normalize an optional date string to UTC Y-m-d format.
     */
    private function normalizeDate(?string $date): string
    {
        if (! $date) {
            return now('UTC')->format('Y-m-d');
        }

        try {
            return Carbon::parse($date, 'UTC')->format('Y-m-d');
        } catch (\Throwable) {
            return now('UTC')->format('Y-m-d');
        }
    }
}
