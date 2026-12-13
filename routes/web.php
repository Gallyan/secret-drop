<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\GeoController;
use App\Http\Controllers\LocalizedPagesController;
use App\Http\Controllers\RedirectController;
use App\Http\Controllers\SecretsController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SuperAdminController;
use App\Services\TokenService;
use App\Support\LocaleConfig;
use Illuminate\Support\Facades\Route;

// Root: redirect to /{detected_locale}
Route::get('/', [RedirectController::class, 'root']);

// Legacy URL redirects (301)
Route::get('/how-it-works', [RedirectController::class, 'howItWorks']);
Route::get('/use-cases', [RedirectController::class, 'useCases']);
Route::get('/legal', [RedirectController::class, 'legal']);
Route::get('/faq', [RedirectController::class, 'faq']);

// Non-localized admin/superadmin redirects
Route::get('/admin', [RedirectController::class, 'admin']);
Route::get('/superadmin', [RedirectController::class, 'superadmin']);

// SEO
Route::get('/robots.txt', [SeoController::class, 'robots']);
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/sitemap.xsl', [SeoController::class, 'sitemapStylesheet']);

// GEO (AI discoverability)
Route::get('/llms.txt', [GeoController::class, 'llmsTxt']);
Route::get('/llms-full.txt', [GeoController::class, 'llmsFullTxt']);
Route::get('/.well-known/security.txt', [GeoController::class, 'securityTxt']);

// IndexNow key verification file (declared after the static .txt routes above so it never captures them)
Route::get('/{indexnowKey}.txt', [SeoController::class, 'indexNowKey'])
    ->where(['indexnowKey' => SeoController::INDEXNOW_KEY_PATTERN]);

// Localized pages (public + admin + superadmin)
Route::prefix('{locale}')
    ->where(['locale' => LocaleConfig::localePattern()])
    ->group(function () {
        Route::get('/', [SecretsController::class, 'create'])->name('home');

        // Admin (user secrets management)
        Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');
        Route::post('/admin/request-access', [AdminController::class, 'requestAccess'])
            ->middleware('throttle.pow:3,10')
            ->name('admin.requestAccess');
        Route::get('/admin/access-sent', fn () => view('admin.access-sent'))->name('admin.accessSent');
        Route::match(['GET', 'POST'], '/admin/verify/{token}', [AdminController::class, 'verify'])
            ->middleware('throttle:5,1,admin-verify')
            ->name('admin.verify');
        Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])
            ->middleware('admin.session:admin,page')
            ->name('admin.dashboard');
        Route::get('/admin/dashboard/poll', [AdminController::class, 'poll'])
            ->middleware('admin.session:admin,json')
            ->name('admin.poll');
        Route::post('/admin/logout', [AdminController::class, 'logout'])->name('admin.logout');
        Route::post('/admin/secrets/{ownedSecret}/revoke', [AdminController::class, 'revoke'])
            ->middleware('admin.session:admin,json')
            ->missing(fn () => response()->json(['error' => 'not_found'], 404))
            ->name('admin.revoke');
        Route::post('/admin/secrets/{ownedSecret}/extend', [AdminController::class, 'extend'])
            ->middleware('admin.session:admin,json')
            ->missing(fn () => response()->json(['error' => 'not_found'], 404))
            ->name('admin.extend');

        // Super Admin (global statistics)
        Route::get('/superadmin', [SuperAdminController::class, 'index'])->name('superadmin.index');
        Route::post('/superadmin/request-access', [SuperAdminController::class, 'requestAccess'])
            ->middleware('throttle.pow:3,10')
            ->name('superadmin.requestAccess');
        Route::get('/superadmin/access-sent', fn () => view('superadmin.access-sent'))->name('superadmin.accessSent');
        Route::match(['GET', 'POST'], '/superadmin/verify/{token}', [SuperAdminController::class, 'verify'])
            ->middleware('throttle:5,1,superadmin-verify')
            ->name('superadmin.verify');
        Route::get('/superadmin/dashboard', [SuperAdminController::class, 'dashboard'])
            ->middleware('admin.session:superadmin,page')
            ->name('superadmin.dashboard');
        Route::get('/superadmin/dashboard/poll', [SuperAdminController::class, 'poll'])
            ->middleware('admin.session:superadmin,json')
            ->name('superadmin.poll');
        Route::post('/superadmin/logout', [SuperAdminController::class, 'logout'])->name('superadmin.logout');

        // Catch-all for localized pages (must be last)
        Route::get('{pageSlug}', [LocalizedPagesController::class, 'show'])
            ->name('page.show');
    });

// Secrets
Route::middleware(['throttle:30,1,secret-page', 'no.cache'])
    ->where(['token' => TokenService::PUBLIC_TOKEN_PATTERN])
    ->group(function () {
        Route::get('/s/{token}', [SecretsController::class, 'show'])->name('secrets.show');
        Route::get('/s/{token}/download', [SecretsController::class, 'download'])->name('secrets.download');
    });

// Contact
Route::get('/contact', [ContactController::class, 'email'])->name('contact.email');
