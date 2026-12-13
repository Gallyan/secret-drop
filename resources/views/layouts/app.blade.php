<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if(request()->is(...\App\Http\Middleware\SecurityHeaders::NO_REFERRER_PATHS))
        <meta name="referrer" content="no-referrer">
    @endif
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@hasSection('title')@yield('title') - {{ config('app.name') }}@else{{ config('app.name') }} - {{ __('messages.app_description') }}@endif</title>

    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    {{-- Haut du fond de page (slate-900 / gray-50), resynchronisé par le sélecteur de thème --}}
    <meta name="theme-color" content="#0f172a">

    <meta name="msapplication-TileColor" content="#8b5cf6">

    {{-- Preload critical fonts --}}
    <link rel="preload" href="/fonts/instrument-sans-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/instrument-sans-600.woff2" as="font" type="font/woff2" crossorigin>
    @if(app()->getLocale() === 'ar')
    <link rel="preload" href="/fonts/noto-sans-arabic-400.woff2" as="font" type="font/woff2" crossorigin>
    @endif

    <meta name="description" content="@yield('description', __('messages.app_description'))">

    @if($verification = config('services.google.site_verification'))
    <meta name="google-site-verification" content="{{ $verification }}">
    @endif

    @if($verification = config('services.bing.site_verification'))
    <meta name="msvalidate.01" content="{{ $verification }}">
    @endif

    {{-- SEO: noindex for sensitive pages --}}
    @if(View::hasSection('noindex') || request()->is('s/*') || request()->routeIs('admin.*', 'superadmin.*'))
    <meta name="robots" content="noindex, nofollow">
    @endif

    {{-- Canonical URL, Open Graph, Twitter Card - disabled for sensitive pages --}}
    @unless(request()->is('s/*') || request()->routeIs('admin.*', 'superadmin.*'))
    {{-- Canonical URL --}}
    <link rel="canonical" href="{{ url()->current() }}">

    {{-- Alternate languages --}}
    {!! hreflang_tags() !!}

    {{-- Open Graph / Twitter: decode HTML entities from @section for crawler compatibility --}}
    @php
        $rawTitle = html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES, 'UTF-8');
        $ogTitle = $rawTitle
            ? htmlspecialchars($rawTitle . ' - ' . config('app.name'), ENT_COMPAT, 'UTF-8')
            : htmlspecialchars(config('app.name'), ENT_COMPAT, 'UTF-8');
        $ogDescription = htmlspecialchars(
            html_entity_decode($__env->yieldContent('description', __('messages.app_description')), ENT_QUOTES, 'UTF-8'),
            ENT_COMPAT,
            'UTF-8'
        );
    @endphp
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="{!! $ogTitle !!}">
    <meta property="og:description" content="{!! $ogDescription !!}">
    <meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) }}">
    <meta property="og:site_name" content="{!! htmlspecialchars(config('app.name'), ENT_COMPAT, 'UTF-8') !!}">
    <meta property="og:image" content="{{ asset('og-image.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{!! htmlspecialchars(__('messages.app_description'), ENT_COMPAT, 'UTF-8') !!}">

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:site" content="@perceptron_sys">
    <meta name="twitter:creator" content="@perceptron_sys">
    <meta name="twitter:title" content="{!! $ogTitle !!}">
    <meta name="twitter:description" content="{!! $ogDescription !!}">
    <meta name="twitter:image" content="{{ asset('og-image.png') }}">
    @endunless

    {{-- Schema.org JSON-LD @graph (only on homepage) --}}
    @if(request()->routeIs('home'))
    @php
        $siteUrl = url('/');
        $appName = config_string('app.name');
        $contactEmail = config_string('legal.contact_email');
        $socialProfiles = collect(config('legal.social'))->filter()->values()->all();
        $sameAs = $socialProfiles !== [] ? ['sameAs' => $socialProfiles] : [];

        $schemaGraph = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    '@id' => "{$siteUrl}/#website",
                    'name' => $appName,
                    'url' => $siteUrl,
                    'description' => __('messages.app_description'),
                    'inLanguage' => \App\Support\LocaleConfig::SUPPORTED_LOCALES,
                    'publisher' => ['@id' => "{$siteUrl}/#person"],
                ],
                [
                    '@type' => 'Organization',
                    '@id' => "{$siteUrl}/#organization",
                    'name' => config_string('legal.organization_name', $appName),
                    'url' => $siteUrl,
                    'logo' => [
                        '@type' => 'ImageObject',
                        'url' => asset('icon-512.png'),
                        'width' => 512,
                        'height' => 512,
                    ],
                    'description' => __('messages.legal_about_text'),
                    'foundingDate' => '2026',
                    ...($contactEmail !== '' ? [
                        'email' => $contactEmail,
                        'contactPoint' => [
                            '@type' => 'ContactPoint',
                            'contactType' => 'customer service',
                            'email' => $contactEmail,
                            'url' => url('/contact'),
                        ],
                    ] : []),
                    'knowsAbout' => ['zero-knowledge encryption', 'end-to-end encryption', 'secure file sharing', 'password sharing'],
                    'founder' => ['@id' => "{$siteUrl}/#person"],
                    ...$sameAs,
                    'owns' => ['@id' => "{$siteUrl}/#application"],
                ],
                [
                    '@type' => 'Person',
                    '@id' => "{$siteUrl}/#person",
                    'name' => config_string('legal.editor_name'),
                    'url' => config_string('legal.social.website', 'https://www.orsal.fr'),
                    'jobTitle' => 'Software Engineer',
                    'knowsAbout' => ['web application security', 'zero-knowledge encryption', 'Laravel development', 'end-to-end encryption'],
                    ...$sameAs,
                    'worksFor' => ['@id' => "{$siteUrl}/#organization"],
                ],
                [
                    '@type' => 'WebApplication',
                    '@id' => "{$siteUrl}/#application",
                    'name' => $appName,
                    'description' => __('messages.app_description'),
                    'url' => $siteUrl,
                    'applicationCategory' => 'SecurityApplication',
                    'operatingSystem' => 'Any',
                    'browserRequirements' => 'Requires JavaScript, Web Crypto API',
                    'inLanguage' => \App\Support\LocaleConfig::SUPPORTED_LOCALES,
                    'image' => asset('icon-512.png'),
                    'screenshot' => [
                        ['@type' => 'ImageObject', 'url' => asset('screenshots/home.png'), 'caption' => __('messages.app_description')],
                        ['@type' => 'ImageObject', 'url' => asset('screenshots/share.png'), 'caption' => __('messages.feature_secure_by_design')],
                        ['@type' => 'ImageObject', 'url' => asset('screenshots/read.png'), 'caption' => __('messages.feature_no_account')],
                    ],
                    'isAccessibleForFree' => true,
                    'license' => 'https://www.gnu.org/licenses/agpl-3.0',
                    'dateCreated' => '2026-01-15',
                    'datePublished' => '2026-03-01',
                    'dateModified' => date('Y-m-d', filemtime(resource_path('views/secrets/create.blade.php'))),
                    'offers' => [
                        '@type' => 'Offer',
                        'price' => '0',
                        'priceCurrency' => 'EUR',
                    ],
                    'featureList' => [
                        __('messages.feature_secure_by_design'),
                        __('messages.feature_no_account'),
                        __('messages.feature_hosted_france'),
                        __('messages.feature_open_source'),
                    ],
                    'author' => ['@id' => "{$siteUrl}/#person"],
                    'creator' => ['@id' => "{$siteUrl}/#person"],
                    'publisher' => ['@id' => "{$siteUrl}/#organization"],
                    'potentialAction' => [
                        '@type' => 'CreateAction',
                        'name' => __('messages.app_description'),
                        'target' => [
                            '@type' => 'EntryPoint',
                            'urlTemplate' => $siteUrl,
                            'actionPlatform' => [
                                'http://schema.org/DesktopWebPlatform',
                                'http://schema.org/MobileWebPlatform',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json" nonce="@nonce">{!! json_ld($schemaGraph) !!}</script>
    @endif

    @stack('schema')

    @php
        $jsTranslations = array_intersect_key(__('messages'), array_flip([
            'btn_encrypting',
            'btn_encrypting_upload',
            'pow_computing',
            'pow_failed',
            'pow_timeout',
            'crypto_clipboard_failed',
            'crypto_creation_error',
            'crypto_decryption_error',
            'crypto_decryption_failed',
            'crypto_enter_secret',
            'crypto_file_download_failed',
            'crypto_fragment_invalid',
            'crypto_not_supported',
            'crypto_passphrase_incorrect',
            'crypto_passphrase_required',
            'crypto_passphrase_too_short',
            'passphrase_criteria_all',
            'passphrase_criteria_status',
            'passphrase_digit',
            'passphrase_lowercase',
            'passphrase_min_length',
            'passphrase_special',
            'passphrase_uppercase',
            'crypto_select_file',
            'decrypting_file',
            'decrypting_message',
            'encrypted_end_to_end_file',
            'encrypted_end_to_end_message',
            'error_connection',
            'error_loading',
            'file_too_large',
            'text_too_large',
            'qr_generation_failed',
            'secret_expired',
            'secret_file',
            'secret_max_views',
            'secret_message',
            'secret_not_exist',
            'secret_revoked',
            'secret_unavailable_generic',
            'unit_bytes',
            'unit_kilobytes',
            'unit_megabytes',
            'a11y_show_passphrase',
            'a11y_hide_passphrase',
            'admin_error_connection',
            'admin_error_not_found',
            'admin_error_already_revoked',
            'admin_error_already_consumed',
            'admin_error_revoked',
            'admin_error_revoke',
            'admin_error_extend',
            'admin_error_expired',
            'admin_error_max_expiry_reached',
        ]));
    @endphp
    <style nonce="@nonce">[x-cloak]{display:none!important}html{background:#e5e7eb}html.dark{background:#0f172a}</style>
    <script nonce="@nonce">
        {{-- Only expose translations needed by JS --}}
        window.translations = @json($jsTranslations);
    </script>
    <script nonce="@nonce">
        (function() {
            const theme = localStorage.getItem('theme');
            if (theme === 'light') {
                document.documentElement.classList.remove('dark');
                document.querySelector('meta[name="theme-color"]').content = '#f9fafb';
            }
            if (!document.cookie.includes('tz_offset=')) {
                document.cookie = 'tz_offset=' + new Date().getTimezoneOffset() + ';path=/;max-age=86400;SameSite=Lax';
            }
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased min-h-dvh flex flex-col bg-linear-to-br from-gray-50 via-gray-200 to-gray-50 dark:from-slate-900 dark:via-slate-800 dark:to-slate-900">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:start-2 focus:z-[200] focus:px-4 focus:py-2 focus:bg-violet-600 focus:text-white focus:rounded-xl focus:text-sm focus:font-medium">
        {{ __('messages.a11y_skip_to_content') }}
    </a>

    <main id="main-content" class="relative z-10 flex-1 flex flex-col">
        @yield('content')
    </main>

    @php
        $showDeployInfo = request()->routeIs('superadmin.*') && ($deployVersion = app_version());
        $deployLabel = null;
        $deployRefLabel = null;
        $deployRefUrl = null;
        if ($showDeployInfo) {
            $deployDate = $deployVersion['date']
                ? \Carbon\Carbon::parse($deployVersion['date'])->locale(app()->getLocale())->isoFormat('D MMM YYYY, HH:mm')
                : null;
            $deployLabel = $deployDate
                ? __('messages.superadmin_deployed_on', ['date' => $deployDate])
                : null;
            $repoUrl = rtrim((string) config('legal.social.github'), '/');
            if ($deployVersion['version']) {
                $deployRefLabel = $deployVersion['version'];
                $deployRefUrl = $repoUrl !== '' ? "{$repoUrl}/releases/tag/{$deployVersion['version']}" : null;
            } else {
                $deployRefLabel = 'commit '.$deployVersion['hash'];
                $deployRefUrl = $repoUrl !== '' ? "{$repoUrl}/commit/{$deployVersion['hash']}" : null;
            }
        }
    @endphp
    <footer class="relative z-10 py-4 sm:py-6 text-sm text-gray-600 dark:text-slate-400 transition-colors border-t border-transparent" style="border-image: linear-gradient(90deg, transparent, rgba(139,92,246,0.2), transparent) 1;">
        {{-- Desktop: links top, copyright + github + switchers bottom --}}
        <div class="hidden sm:flex flex-col items-center gap-2 px-4">
            <nav aria-label="{{ __('messages.a11y_footer_nav') }}" class="flex flex-wrap items-center justify-center gap-x-2 gap-y-1">
                <a href="{{ route('home') }}" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    {{ config('app.name') }}
                </a>
                <span aria-hidden="true">·</span>
                <a href="{{ localized_route('how-it-works') }}" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    {{ __('messages.footer_how_it_works') }}
                </a>
                <span aria-hidden="true">·</span>
                <a href="{{ localized_route('use-cases') }}" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    {{ __('messages.footer_use_cases') }}
                </a>
                <span aria-hidden="true">·</span>
                <a href="{{ localized_route('faq') }}" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    FAQ
                </a>
                <span aria-hidden="true">·</span>
                <a href="{{ route('admin.index') }}" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    {{ __('messages.footer_manage') }}
                </a>
                <span aria-hidden="true">·</span>
                <a href="{{ localized_route('legal') }}" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    {{ __('messages.footer_legal') }}
                </a>
                <span aria-hidden="true">·</span>
                <a href="{{ localized_route('legal') }}#privacy" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    {{ __('messages.footer_privacy') }}
                </a>
                <span aria-hidden="true">·</span>
                <a href="{{ localized_route('legal') }}#contact" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    {{ __('messages.legal_contact_title') }}
                </a>
            </nav>
            <div class="flex items-center gap-2">
                <span>&copy; 2026 <a href="https://www.orsal.fr" target="_blank" rel="noopener" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">Guillaume Orsal</a></span>
                <span aria-hidden="true">·</span>
                @php([$builtWithBefore, $builtWithAfter] = explode(':framework', __('messages.footer_built_with'), 2) + ['', ''])
                <span>{{ $builtWithBefore }}<a href="https://laravel.com" target="_blank" rel="noopener" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">Laravel</a>{{ $builtWithAfter }}</span>
                <a href="https://github.com/Gallyan/secret-drop" target="_blank" rel="noopener" aria-label="GitHub" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    <x-icon.github class="w-4 h-4" />
                </a>
                <span aria-hidden="true">·</span>
                <x-language-switcher />
                <x-theme-toggle />
            </div>
            @if($showDeployInfo)
                <div class="text-xs text-gray-600 dark:text-slate-400 flex items-center gap-2">
                    @if($deployLabel)
                        <span>{{ $deployLabel }}</span>
                        <span aria-hidden="true">·</span>
                    @endif
                    @if($deployRefUrl)
                        <a href="{{ $deployRefUrl }}" target="_blank" rel="noopener" class="font-mono hover:text-gray-700 dark:hover:text-slate-300 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">{{ $deployRefLabel }}</a>
                    @else
                        <span class="font-mono">{{ $deployRefLabel }}</span>
                    @endif
                </div>
            @endif
        </div>

        {{-- Mobile: icons top, copyright bottom --}}
        <div class="sm:hidden flex flex-col items-center gap-3">
            <div class="flex items-center gap-3">
                <x-footer-menu />
                <x-language-switcher />
                <x-theme-toggle />
            </div>
            <div class="flex items-center gap-1.5">
                <span>&copy; 2026 <a href="https://www.orsal.fr" target="_blank" rel="noopener" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">Guillaume Orsal</a></span>
                <a href="https://github.com/Gallyan/secret-drop" target="_blank" rel="noopener" aria-label="GitHub" class="hover:text-gray-700 dark:hover:text-slate-200 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">
                    <x-icon.github class="w-4 h-4" />
                </a>
            </div>
            @if($showDeployInfo)
                <div class="text-[10px] text-gray-600 dark:text-slate-400 flex items-center gap-1.5">
                    @if($deployLabel)
                        <span>{{ $deployLabel }}</span>
                        <span aria-hidden="true">·</span>
                    @endif
                    @if($deployRefUrl)
                        <a href="{{ $deployRefUrl }}" target="_blank" rel="noopener" class="font-mono hover:text-gray-700 dark:hover:text-slate-300 focus:outline-hidden focus:ring-2 focus:ring-violet-500/50 focus:rounded transition-colors">{{ $deployRefLabel }}</a>
                    @else
                        <span class="font-mono">{{ $deployRefLabel }}</span>
                    @endif
                </div>
            @endif
        </div>
    </footer>
</body>
</html>
