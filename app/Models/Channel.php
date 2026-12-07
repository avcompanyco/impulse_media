<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'theme_genre',
        'stream_type',
        'vast_tag_url',
        'is_active',
        'order',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'order' => 'integer',
        ];
    }

    /**
     * Get the hourly schedules associated with this linear channel.
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(ChannelSchedule::class);
    }

    /**
     * Resolve the effective VAST tag URL using the channel's override or Setting fallback.
     */
    public function getEffectiveVastTagUrl(): string
    {
        if (! empty($this->vast_tag_url)) {
            return (string) $this->vast_tag_url;
        }

        $channelOrder = $this->order ?: 1;
        $fallback = Setting::get("adsense_vast_tag_ch{$channelOrder}", '');

        return is_string($fallback) ? $fallback : (string) ($fallback ?? '');
    }

    /**
     * Accessor for the effective VAST tag URL (channel override or Setting fallback).
     */
    protected function effectiveVastTagUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->getEffectiveVastTagUrl());
    }
}
