<?php

namespace Database\Seeders;

use App\Services\FastScheduleService;
use Illuminate\Database\Seeder;

class LinearChannelSeeder extends Seeder
{
    /**
     * Seed the 3 default 24/7 FAST linear channels and their 7-day smart schedules.
     */
    public function run(FastScheduleService $fastScheduleService): void
    {
        $channels = $fastScheduleService->ensureDefaultChannels();
        $todayUtc = now('UTC')->format('Y-m-d');

        foreach ($channels as $channel) {
            $fastScheduleService->generateSmartSchedule($channel, $todayUtc, 7);
        }
    }
}
