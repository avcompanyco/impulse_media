<?php

namespace App\Http\Controllers\AdCampaign;

use App\Http\Controllers\Controller;
use App\Models\AdCampaign;
use App\Models\Setting;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class IndexAdCampaignController extends Controller
{
    public function __invoke()
    {
        $campaigns = AdCampaign::with('mediaItems')
            ->orderBy('created_at', 'desc')
            ->get();

        $adsenseSettings = [
            'adsense_publisher_id' => 'ca-pub-4197071521851440',
            'adsense_auto_ads_enabled' => true,
            'adsense_slot_hero_banner' => '',
            'adsense_slot_catalog_banner' => '',
            'adsense_slot_sidebar' => '',
            'adsense_vast_tag_ch1' => '',
            'adsense_vast_tag_ch2' => '',
            'adsense_vast_tag_ch3' => '',
            'adsense_ads_txt_custom' => '',
        ];

        try {
            if (Schema::hasTable('settings')) {
                $adsenseSettings = [
                    'adsense_publisher_id' => (string) Setting::get('adsense_publisher_id', 'ca-pub-4197071521851440'),
                    'adsense_auto_ads_enabled' => (bool) Setting::get('adsense_auto_ads_enabled', true),
                    'adsense_slot_hero_banner' => (string) Setting::get('adsense_slot_hero_banner', ''),
                    'adsense_slot_catalog_banner' => (string) Setting::get('adsense_slot_catalog_banner', ''),
                    'adsense_slot_sidebar' => (string) Setting::get('adsense_slot_sidebar', ''),
                    'adsense_vast_tag_ch1' => (string) Setting::get('adsense_vast_tag_ch1', ''),
                    'adsense_vast_tag_ch2' => (string) Setting::get('adsense_vast_tag_ch2', ''),
                    'adsense_vast_tag_ch3' => (string) Setting::get('adsense_vast_tag_ch3', ''),
                    'adsense_ads_txt_custom' => (string) Setting::get('adsense_ads_txt_custom', ''),
                ];
            }
        } catch (\Throwable $e) {
            // Keep safe defaults if settings table is unavailable
        }

        return Inertia::render('admin/ads/IndexAds', [
            'campaigns' => $campaigns,
            'adsenseSettings' => $adsenseSettings,
        ]);
    }
}
