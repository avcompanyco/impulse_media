<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChannelSchedule extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'channel_id',
        'date',
        'start_time',
        'end_time',
        'program_type',
        'content_id',
        'chapter_id',
        'custom_title',
        'content_offset_seconds',
        'duration_seconds',
        'ad_duration_seconds',
        'status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel_id' => 'integer',
            'content_id' => 'integer',
            'chapter_id' => 'integer',
            'content_offset_seconds' => 'integer',
            'duration_seconds' => 'integer',
            'ad_duration_seconds' => 'integer',
        ];
    }

    /**
     * Normalize date to Y-m-d so SQLite and MySQL queries match consistently.
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($value): ?string => $value ? Carbon::parse($value)->toDateString() : null,
            set: fn ($value): ?string => match (true) {
                $value instanceof CarbonInterface => $value->toDateString(),
                is_string($value) && $value !== '' => Carbon::parse($value)->toDateString(),
                default => null,
            },
        );
    }

    /**
     * Get the linear channel that owns this schedule slot.
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * Get the 4 commercial ad pods for this hourly slot.
     */
    public function adPods(): HasMany
    {
        return $this->hasMany(ChannelAdPod::class)->orderBy('pod_index');
    }

    /**
     * Get the scheduled content item (Movie, Serie, or Short).
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * Get the scheduled series chapter when program_type is serie_episode.
     */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(ChapterSerie::class, 'chapter_id');
    }
}
