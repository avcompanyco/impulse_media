<?php

namespace App\Http\Controllers\Public;

use App\Enums\Content\ContentStatus;
use App\Enums\Content\ContentType;
use App\Enums\User\UserType;
use App\Http\Controllers\AdSense\AdSenseSettingsController;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Content;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EditorialPagesController extends Controller
{
    public function about(): InertiaResponse
    {
        $stats = [
            'movies' => 0,
            'series' => 0,
            'shorts' => 0,
            'creators' => 0,
            'channels' => 3,
        ];

        try {
            if (Schema::hasTable('contents')) {
                $stats['movies'] = Content::where('status', ContentStatus::PUBLISHED->value)
                    ->where('type', ContentType::MOVIE->value)
                    ->count();
                $stats['series'] = Content::where('status', ContentStatus::PUBLISHED->value)
                    ->where('type', ContentType::SERIE->value)
                    ->count();
                $stats['shorts'] = Content::where('status', ContentStatus::PUBLISHED->value)
                    ->where('type', ContentType::SHORT->value)
                    ->count();
            }

            if (Schema::hasTable('users')) {
                $stats['creators'] = User::where('user_type', UserType::CREATOR->value)->count();
            }

            if (Schema::hasTable('channels')) {
                $channelCount = DB::table('channels')->count();
                if ($channelCount > 0) {
                    $stats['channels'] = $channelCount;
                }
            }
        } catch (\Throwable $e) {
            // Gracefully fall back to default stats when DB is unavailable
        }

        return Inertia::render('legal/AboutUs', [
            'stats' => $stats,
        ]);
    }

    public function contact(): InertiaResponse
    {
        return Inertia::render('legal/ContactUs');
    }

    public function submitContact(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        ContactMessage::create([
            'name' => trim($data['name']),
            'email' => trim($data['email']),
            'subject' => trim($data['subject']),
            'message' => trim($data['message']),
            'status' => 'new',
            'ip_address' => $request->ip(),
        ]);

        return back()->with([
            'type' => 'success',
            'title' => 'Message Received',
            'message' => 'Thank you for reaching out to Impulse Media. Our support team will reply within 1 to 2 business days.',
        ]);
    }

    public function dmca(): InertiaResponse
    {
        return Inertia::render('legal/DmcaPolicy');
    }

    public function advertisingPolicy(): InertiaResponse
    {
        return Inertia::render('legal/AdvertisingPolicy');
    }

    public function adsTxt(): Response
    {
        $content = '';

        try {
            if (Schema::hasTable('settings')) {
                $publisherId = trim((string) Setting::get('adsense_publisher_id', ''));
                $customLines = trim((string) Setting::get('adsense_ads_txt_custom', ''));
                $content = AdSenseSettingsController::buildAdsTxtContent($publisherId, $customLines);
            }
        } catch (\Throwable $e) {
            $content = '';
        }

        if ($content === '' && File::exists(public_path('ads.txt'))) {
            $content = (string) File::get(public_path('ads.txt'));
        }

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function sitemap(): Response
    {
        $baseUrl = rtrim(url('/'), '/');
        $today = now()->toDateString();

        $staticPaths = [
            ['path' => '/', 'priority' => '1.0', 'changefreq' => 'daily'],
            ['path' => '/about', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['path' => '/contact', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['path' => '/pricing', 'priority' => '0.9', 'changefreq' => 'weekly'],
            ['path' => '/shorts', 'priority' => '0.9', 'changefreq' => 'daily'],
            ['path' => '/privacy-policy', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['path' => '/terms-of-service', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['path' => '/dmca', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['path' => '/advertising-policy', 'priority' => '0.7', 'changefreq' => 'monthly'],
        ];

        $urls = [];
        foreach ($staticPaths as $item) {
            $urls[] = [
                'loc' => $baseUrl . ($item['path'] === '/' ? '/' : $item['path']),
                'lastmod' => $today,
                'changefreq' => $item['changefreq'],
                'priority' => $item['priority'],
            ];
        }

        try {
            if (Schema::hasTable('users')) {
                $creators = User::where('user_type', UserType::CREATOR->value)
                    ->whereNotNull('username')
                    ->where('username', '!=', '')
                    ->select(['username', 'updated_at'])
                    ->orderBy('id')
                    ->limit(500)
                    ->get();

                foreach ($creators as $creator) {
                    $lastmod = $creator->updated_at ? $creator->updated_at->toDateString() : $today;
                    $encodedUsername = rawurlencode($creator->username);

                    foreach (['movie', 'serie', 'short'] as $segment) {
                        $urls[] = [
                            'loc' => "{$baseUrl}/public/channel/{$encodedUsername}/{$segment}",
                            'lastmod' => $lastmod,
                            'changefreq' => 'weekly',
                            'priority' => '0.7',
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // Gracefully return static sitemap entries if DB is unavailable
        }

        $xmlLines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $entry) {
            $loc = htmlspecialchars($entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lastmod = htmlspecialchars($entry['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $changefreq = htmlspecialchars($entry['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $priority = htmlspecialchars($entry['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8');

            $xmlLines[] = '  <url>';
            $xmlLines[] = "    <loc>{$loc}</loc>";
            $xmlLines[] = "    <lastmod>{$lastmod}</lastmod>";
            $xmlLines[] = "    <changefreq>{$changefreq}</changefreq>";
            $xmlLines[] = "    <priority>{$priority}</priority>";
            $xmlLines[] = '  </url>';
        }

        $xmlLines[] = '</urlset>';

        return response(implode("\n", $xmlLines) . "\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
