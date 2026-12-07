<?php

use App\Http\Controllers\AdSense\AdSenseSettingsController;
use App\Http\Controllers\Public\EditorialPagesController;
use Illuminate\Support\Facades\Route;

// Public editorial, compliance, and SEO routes for Google AdSense readiness
Route::get('/about', [EditorialPagesController::class, 'about'])->name('legal.about');
Route::get('/contact', [EditorialPagesController::class, 'contact'])->name('legal.contact');
Route::post('/contact', [EditorialPagesController::class, 'submitContact'])->name('legal.contact.submit');
Route::get('/dmca', [EditorialPagesController::class, 'dmca'])->name('legal.dmca');
Route::get('/advertising-policy', [EditorialPagesController::class, 'advertisingPolicy'])->name('legal.advertising');
Route::get('/ads.txt', [EditorialPagesController::class, 'adsTxt'])->name('adsense.ads_txt');
Route::get('/sitemap.xml', [EditorialPagesController::class, 'sitemap'])->name('seo.sitemap');

// Admin AdSense & Video Ad Tags settings update
Route::middleware(['auth', 'isAdmin'])->group(function () {
    Route::put('/admin/adsense-settings', AdSenseSettingsController::class)
        ->name('admin.adsense.update');
});
