<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelAdPod extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'channel_schedule_id',
        'pod_index',
        'scheduled_time',
        'duration_seconds',
        'vast_tag_url',
        'fallback_campaign_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel_schedule_id' => 'integer',
            'pod_index' => 'integer',
            'duration_seconds' => 'integer',
            'fallback_campaign_id' => 'integer',
        ];
    }

    /**
     * Get the parent hourly schedule slot for this ad pod.
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ChannelSchedule::class, 'channel_schedule_id');
    }

    /**
     * Get the optional fallback ad campaign for this pod.
     */
    public function fallbackCampaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'fallback_campaign_id');
    }
}
