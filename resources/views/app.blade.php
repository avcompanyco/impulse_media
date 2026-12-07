<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Impulse Media is a 24/7 FAST linear TV, independent film, series, and short-form video streaming platform empowering creators and viewers worldwide.">
        <meta property="og:site_name" content="Impulse Media">
        <meta property="og:title" content="{{ config('app.name', 'Impulse Media') }} — Live TV, Independent Film & Creator Streaming">
        <meta property="og:description" content="Watch 24/7 live linear channels, independent movies, original series, and short-form video on Impulse Media.">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url()->current() }}">

        @php
            $adsenseId = 'ca-pub-4197071521851440';
            $adsenseAutoAds = true;
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
                    $adsenseId = trim((string) \App\Models\Setting::get('adsense_publisher_id', 'ca-pub-4197071521851440'));
                    $adsenseAutoAds = (bool) \App\Models\Setting::get('adsense_auto_ads_enabled', true);
                }
            } catch (\Throwable $e) {
                // Keep safe defaults if database is not reachable during early boot or static rendering
            }
        @endphp

        @if(!empty($adsenseId))
            <meta name="google-adsense-account" content="{{ $adsenseId }}">
        @endif

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        <title inertia>{{ config('app.name', 'Impulse Media') }}</title>

        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">

        {{-- Google Consent Mode v2 (must load before any Google scripts) --}}
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('consent', 'default', {
                'analytics_storage': 'denied',
                'ad_storage': 'denied',
                'ad_user_data': 'denied',
                'ad_personalization': 'denied',
                'wait_for_update': 500,
            });
            // Restore stored consent preferences immediately
            (function() {
                try {
                    var c = JSON.parse(localStorage.getItem('cookie_consent') || '{}');
                    if (c.timestamp) {
                        gtag('consent', 'update', {
                            'analytics_storage': c.analytics ? 'granted' : 'denied',
                            'ad_storage': c.advertising ? 'granted' : 'denied',
                            'ad_user_data': c.advertising ? 'granted' : 'denied',
                            'ad_personalization': c.advertising ? 'granted' : 'denied',
                        });
                    }
                } catch(e) {}
            })();
        </script>

        {{-- Google AdSense (Auto Ads & Manual Units) --}}
        @if(!empty($adsenseId) && ($adsenseAutoAds || !empty($adsenseId)))
            <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $adsenseId }}" crossorigin="anonymous"></script>
        @endif

        {{-- Google IMA3 SDK for VAST/VMAP Linear & On-Demand Video Ad Pods --}}
        <script src="https://imasdk.googleapis.com/js/sdkloader/ima3.js" async></script>

        @vite(['resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body style="overflow-y: auto;">
        @inertia
    </body>
</html>
