<?php

namespace App\Http\Controllers\AdSense;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class AdSenseSettingsController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'adsense_publisher_id' => ['nullable', 'string', 'regex:/^(ca-pub-\d{10,20})?$/'],
            'adsense_auto_ads_enabled' => ['nullable', 'boolean'],
            'adsense_slot_hero_banner' => ['nullable', 'string', 'max:64'],
            'adsense_slot_catalog_banner' => ['nullable', 'string', 'max:64'],
            'adsense_slot_sidebar' => ['nullable', 'string', 'max:64'],
            'adsense_vast_tag_ch1' => ['nullable', 'url', 'max:2048'],
            'adsense_vast_tag_ch2' => ['nullable', 'url', 'max:2048'],
            'adsense_vast_tag_ch3' => ['nullable', 'url', 'max:2048'],
            'adsense_ads_txt_custom' => ['nullable', 'string', 'max:5000'],
        ], [
            'adsense_publisher_id.regex' => 'The Publisher ID must follow the format ca-pub-XXXXXXXXXXXXXXXX (10 to 20 digits).',
        ]);

        $publisherId = trim((string) ($data['adsense_publisher_id'] ?? ''));
        $autoAdsEnabled = $request->boolean('adsense_auto_ads_enabled');
        $customAdsTxt = trim((string) ($data['adsense_ads_txt_custom'] ?? ''));

        Setting::set('adsense_publisher_id', $publisherId, 'string');
        Setting::set('adsense_auto_ads_enabled', $autoAdsEnabled ? '1' : '0', 'boolean');
        Setting::set('adsense_slot_hero_banner', trim((string) ($data['adsense_slot_hero_banner'] ?? '')), 'string');
        Setting::set('adsense_slot_catalog_banner', trim((string) ($data['adsense_slot_catalog_banner'] ?? '')), 'string');
        Setting::set('adsense_slot_sidebar', trim((string) ($data['adsense_slot_sidebar'] ?? '')), 'string');
        Setting::set('adsense_vast_tag_ch1', trim((string) ($data['adsense_vast_tag_ch1'] ?? '')), 'string');
        Setting::set('adsense_vast_tag_ch2', trim((string) ($data['adsense_vast_tag_ch2'] ?? '')), 'string');
        Setting::set('adsense_vast_tag_ch3', trim((string) ($data['adsense_vast_tag_ch3'] ?? '')), 'string');
        Setting::set('adsense_ads_txt_custom', $customAdsTxt, 'string');

        $adsTxtContent = self::buildAdsTxtContent($publisherId, $customAdsTxt);
        if ($adsTxtContent !== '') {
            File::put(public_path('ads.txt'), $adsTxtContent);
        }

        $this->syncChannelVastTags([
            1 => trim((string) ($data['adsense_vast_tag_ch1'] ?? '')),
            2 => trim((string) ($data['adsense_vast_tag_ch2'] ?? '')),
            3 => trim((string) ($data['adsense_vast_tag_ch3'] ?? '')),
        ]);

        return back()->with([
            'type' => 'success',
            'title' => 'AdSense Settings Saved',
            'message' => 'Google AdSense, VAST tags, and ads.txt configuration updated successfully.',
        ]);
    }

    public static function buildAdsTxtContent(string $publisherId, string $customLines = ''): string
    {
        $lines = [];

        if ($publisherId !== '') {
            $pubAccount = str_starts_with($publisherId, 'ca-pub-')
                ? substr($publisherId, 3)
                : $publisherId;
            $lines[] = "google.com, {$pubAccount}, DIRECT, f08c47fec0942fa0";
        }

        if ($customLines !== '') {
            foreach (preg_split('/\r\n|\r|\n/', $customLines) as $line) {
                $trimmed = trim((string) $line);
                if ($trimmed !== '' && !in_array($trimmed, $lines, true)) {
                    $lines[] = $trimmed;
                }
            }
        }

        return $lines ? implode("\n", $lines) . "\n" : '';
    }

    /**
     * Sync VAST tag URLs to the linear channels table when present.
     *
     * @param array<int, string> $channelTags
     */
    protected function syncChannelVastTags(array $channelTags): void
    {
        if (!Schema::hasTable('channels') || !Schema::hasColumn('channels', 'vast_tag_url')) {
            return;
        }

        $orderColumn = Schema::hasColumn('channels', 'order')
            ? 'order'
            : (Schema::hasColumn('channels', 'sort_order') ? 'sort_order' : null);

        foreach ($channelTags as $order => $vastUrl) {
            $query = DB::table('channels');
            if ($orderColumn) {
                $query->where($orderColumn, $order);
            } else {
                $query->where('id', $order);
            }

            $query->update([
                'vast_tag_url' => $vastUrl !== '' ? $vastUrl : null,
            ]);
        }
    }
}
