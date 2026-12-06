<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-bg">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, shrink-to-fit=no">
    @include('partials.favicons')
    <title>{{ $title ?? __('nav.member_section') }} | {{ $branding['club_name'] ?? 'Kbelští sokoli' }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light">
    <script>
        /**
         * ABSOLUTNÍ VYNUCENÍ SVĚTLÉHO REŽIMU
         * Odstraňujeme třídu .dark, aby web vypadal vždy světle,
         * bez ohledu na systémové nastavení nebo šířku zařízení.
         */
        (function() {
            const forceLight = () => {
                document.documentElement.classList.remove('dark');
                if (localStorage.getItem('theme') === 'dark') {
                    localStorage.setItem('theme', 'light');
                }
            };
            forceLight();
            window.addEventListener('resize', forceLight);
            document.addEventListener('livewire:navigated', forceLight);
        })();
    </script>

    <!-- Fonts -->
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://fonts.gstatic.com">
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">
    <link rel="dns-prefetch" href="https://www.google-analytics.com">
    <link rel="dns-prefetch" href="https://connect.facebook.net">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://www.googletagmanager.com">
    <link rel="preconnect" href="https://www.google-analytics.com">
    <link rel="preconnect" href="https://connect.facebook.net">
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:ital,wght@0,400..700;1,400..700&family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">

    <script>
        /**
         * KRITICKÝ FIX: Globální potlačení Livewire 3 abort rejekcí v <head>.
         * Tento skript zachytává "prázdné" rejekce, které Livewire 3 vyhazuje při přerušení
         * asynchronního požadavku (např. při pollingu nebo navigaci).
         */
        (function() {
            var suppress = function(e) {
                var r = e.reason;
                // Livewire 3 abort objekt: { status: null, body: null, json: null, errors: null }
                // Rejekce může být i undefined/null při navigaci.
                var isLivewireAbort = !r || (
                    typeof r === 'object' &&
                    'status' in r && r.status === null &&
                    ('body' in r || 'json' in r || 'errors' in r)
                );
                if (isLivewireAbort) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                }
            };
            window.addEventListener('unhandledrejection', suppress, true);
        })();
    </script>

    <style>{!! $branding_css !!}</style>
    <style>
        /* Stabilizace ikon pro zamezení FOUC (problikávání velkých glyfů) */
        .fa-light, .fa-regular, .fa-solid, .fa-brands, .fa-thin, .fa-duotone, .fal, .far, .fas, .fab, .fat, .fad {
            display: inline-block;
            line-height: 1;
            vertical-align: -0.125em;
            opacity: 0;
        }
    </style>
    @vite(['resources/css/icons-fix.css', 'resources/css/app.css', 'resources/js/app.js', 'resources/js/filament-error-handler.js'])

    <!-- Google Tag Manager / Analytics -->
    @if($gaId = config('services.google.analytics_id'))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}

            // Výchozí nastavení souhlasu (Consent Mode v2)
            gtag('consent', 'default', {
                'analytics_storage': 'granted',
                'ad_storage': 'granted',
                'ad_user_data': 'granted',
                'ad_personalization': 'granted',
                'wait_for_update': 500
            });

            gtag('js', new Date());
            gtag('config', '{{ $gaId }}', {
                'send_page_view': true
            });

            // Podpora pro Livewire 3 navigaci (SPA mode)
            document.addEventListener('livewire:navigated', function() {
                if (typeof gtag === 'function') {
                    gtag('config', '{{ $gaId }}', {
                        'page_path': window.location.pathname,
                        'page_location': window.location.href,
                        'page_title': document.title
                    });
                }
            });
        </script>
    @endif
    <x-screenshot.styles />
    <x-screenshot.scripts />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.css" integrity="sha512-hvNR0F/e2J7zPPfLC9auFe3/SE0yG4aJCOd/qxew74NN7eyiSKjr7xJJMu1Jy2wf7FXITpWS1E/RY8yzuXN7VA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.js" integrity="sha512-9KkIqdfN7ipEW6B6k+Aq20PV31bjODg4AA52W+tYtAE0jE0kMx49bjJ3FgvS56wzmyfMUHbQ4Km2b7l9+Y/+Eg==" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>

    <!-- Tooltips (Tippy.js) -->
    <script src="https://unpkg.com/@popperjs/core@2" defer></script>
    <script src="https://unpkg.com/tippy.js@6" defer></script>
    <link rel="stylesheet" href="https://unpkg.com/tippy.js@6/dist/tippy.css" />
    <link rel="stylesheet" href="https://unpkg.com/tippy.js@6/animations/shift-away.css" />

    <!-- Charts (ApexCharts) -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts" defer></script>

    @stack('head')
    <style>[x-cloak] { display: none !important; }</style>
    @livewireStyles
</head>
@php
    $loadingKey = match(true) {
        request()->routeIs('member.dashboard') => 'dashboard',
        request()->routeIs('member.attendance.*') => 'attendance',
        request()->routeIs('member.profile.*') => 'profile',
        request()->routeIs('member.economy.*') => 'economy',
        request()->routeIs('member.teams.*') => 'teams',
        request()->routeIs('member.notifications.*') => 'notifications',
        request()->routeIs('member.search') => 'search',
        request()->routeIs('member.ai') => 'ai',
        default => 'page'
    };

    $loadingTitle = brand_text($title ?? __('nav.member_section'));
    $loadingMessages = __('member.loading.' . $loadingKey);

    if ($loadingKey === 'page') {
        $loadingMessages = [__('member.loading.page', ['title' => $loadingTitle])];
    } elseif (!is_array($loadingMessages)) {
        $loadingMessages = [$loadingMessages ?: __('member.loading.generic')];
    }
@endphp
<body class="h-full flex flex-col antialiased font-sans text-text selection:bg-primary selection:text-white bg-slate-50/50"
      x-data="{ sidebarOpen: false, supportExpanded: false }"
>
    <x-loader-global :title="$title ?? __('nav.member_section')" />
    <x-impersonation-banner />
    <x-impersonation-notification />
    <x-announcement-bar :announcements="$announcements ?? []" />

    <!-- Top Bar -->
    <header class="sticky top-0 z-40 bg-white/80 backdrop-blur-md border-b border-slate-200/60 shadow-sm h-18">
        <div class="container-fluid px-4 sm:px-6 md:px-8 h-full flex items-center justify-between">
            <div class="flex items-center gap-2 sm:gap-4 shrink-0">
                <!-- Mobile Menu Trigger -->
                <button @click="sidebarOpen = true" class="lg:hidden p-2 text-slate-500 hover:text-primary hover:bg-primary/5 rounded-xl transition-all min-w-[44px] min-h-[44px] flex items-center justify-center">
                    <i class="fa-light fa-bars-staggered text-xl"></i>
                </button>

                <!-- Logo -->
                <a href="{{ route('member.dashboard') }}" @wireNavigate class="flex items-center gap-2 sm:gap-3 group">
                    @if($branding['logo_path'] ?? null)
                        <div class="w-10 h-10 sm:w-11 sm:h-11 bg-slate-50 rounded-xl sm:rounded-2xl flex items-center justify-center p-1.5 sm:p-2 transition-all group-hover:scale-105 group-hover:shadow-lg group-hover:shadow-primary/5 group-hover:bg-white border border-slate-100">
                            <img src="{{ web_asset($branding['logo_path']) }}" class="max-w-full max-h-full object-contain" alt="">
                        </div>
                        <div class="flex flex-col leading-tight hidden xs:flex sm:flex">
                            <span class="text-[12px] sm:text-sm font-black uppercase tracking-tight text-secondary group-hover:text-primary transition-colors">{{ $branding['club_short_name'] ?? 'Sokoli' }}</span>
                            <span class="text-[9px] sm:text-[10px] uppercase tracking-[0.15em] sm:tracking-[0.2em] text-slate-400 font-bold group-hover:text-slate-600 transition-colors">{{ __('nav.member_zone') }}</span>
                        </div>
                    @endif
                </a>
            </div>

            <!-- Search & User Menu -->
            <div class="flex items-center gap-2 sm:gap-4 md:gap-5 flex-1 justify-end">
                <!-- Team Selector (Desktop) -->
                <div class="hidden md:block">
                    <livewire:member.team-selector />
                </div>

                <!-- Language Switcher (Desktop) -->
                <div class="hidden sm:flex items-center gap-1 bg-slate-100/80 p-1 rounded-xl text-[10px] font-black tracking-widest border border-slate-200/50">
                    <a href="{{ route('language.switch', ['lang' => 'cs']) }}"
                       class="px-2.5 py-1.5 rounded-lg transition-all cursor-pointer {{ app()->getLocale() === 'cs' ? 'bg-white text-primary shadow-sm ring-1 ring-slate-200' : 'text-slate-400 hover:text-slate-600' }}">
                        CZ
                    </a>
                    <a href="{{ route('language.switch', ['lang' => 'en']) }}"
                       class="px-2.5 py-1.5 rounded-lg transition-all cursor-pointer {{ app()->getLocale() === 'en' ? 'bg-white text-primary shadow-sm ring-1 ring-slate-200' : 'text-slate-400 hover:text-slate-600' }}">
                        EN
                    </a>
                </div>

                <!-- Standard Search (Desktop) -->
                <div class="hidden lg:block flex-1 max-w-[240px] xl:max-w-[320px] relative group">
                    <form action="{{ route('member.search') }}" method="GET" class="relative">
                        <div class="absolute inset-y-0 left-3.5 flex items-center pointer-events-none text-slate-400 group-focus-within:text-primary transition-colors">
                            <i class="fa-light fa-magnifying-glass text-sm"></i>
                        </div>
                        <input type="text"
                               name="q"
                               placeholder="{{ __('Search') }}..."
                               class="w-full bg-slate-100/50 border border-slate-200/60 rounded-xl pl-10 pr-4 py-2 text-[12px] text-secondary placeholder:text-slate-400 focus:bg-white focus:border-primary/30 focus:ring-4 focus:ring-primary/5 outline-none transition-all">
                    </form>
                </div>

                <!-- AI Search (Desktop/Tablet) -->
                <div x-data="{ searchOpen: false }" class="hidden lg:block relative">
                    <button @click="searchOpen = true; $nextTick(() => $refs.searchInput.focus())"
                            class="flex items-center gap-3 px-3 xl:px-4 py-2 bg-slate-900 text-white rounded-xl hover:bg-secondary transition-all group text-left shadow-lg shadow-slate-200 min-h-[40px]">
                        <i class="fa-light fa-sparkles text-primary group-hover:scale-110 group-hover:rotate-12 transition-transform text-[11px]"></i>
                        <span class="text-[11px] truncate font-black uppercase tracking-widest hidden xl:inline">{{ __('search.ai_hint') }}</span>
                        <span class="text-[11px] font-black uppercase tracking-widest xl:hidden">AI Search</span>
                        <div class="ml-auto flex items-center gap-1.5">
                            <span class="w-px h-3 bg-white/20"></span>
                            <span class="text-[9px] font-black opacity-40 group-hover:text-primary transition-colors">AI</span>
                        </div>
                    </button>

                    <div x-show="searchOpen"
                         @click.away="searchOpen = false"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 -translate-y-2 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         class="absolute right-0 mt-3 w-full min-w-[380px] bg-white rounded-2xl shadow-2xl border border-slate-100 p-4 z-50 overflow-hidden ring-1 ring-black/5"
                         style="display: none;">

                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-2 h-2 rounded-full bg-primary shadow-[0_0_8px_rgba(225,29,72,0.5)]"></div>
                            <h3 class="text-[10px] font-black uppercase tracking-widest text-slate-900">{{ __('search.ai_suggestion') }}</h3>
                        </div>

                        <form action="{{ route('member.ai') }}" method="GET" class="relative" @submit.prevent="$dispatch('loading-start'); window.location.href = '{{ route('member.ai') }}?q=' + encodeURIComponent($refs.searchInput.value)">
                            <div class="absolute inset-y-0 left-3 flex items-center pointer-events-none text-slate-400">
                                <i class="fa-light fa-sparkles text-sm animate-pulse text-primary"></i>
                            </div>
                            <input type="text"
                                   name="q"
                                   x-ref="searchInput"
                                   placeholder="{{ __('search.ai_search_placeholder') }}"
                                   class="w-full bg-slate-100 border-2 border-slate-200 rounded-xl pl-10 pr-12 py-3 text-sm text-slate-700 focus:border-primary focus:ring-0 outline-none transition-all">
                            <button type="submit" class="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-8 rounded-lg bg-primary text-white flex items-center justify-center hover:scale-105 transition-transform">
                                <i class="fa-light fa-arrow-right text-xs"></i>
                            </button>
                        </form>

                        <div class="mt-4 space-y-3">
                            <div class="text-[10px] text-slate-400 font-black uppercase tracking-widest flex items-center gap-2">
                                <span class="w-4 h-px bg-slate-100"></span>
                                {{ __('search.ai_try_asking') }}
                                <span class="flex-1 h-px bg-slate-100"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach(['omluva', 'zapas', 'platba', 'heslo'] as $key)
                                    <button @click.stop="$dispatch('loading-start'); $refs.searchInput.value = {{ Js::from(__('search.ai_tips.' . $key)) }}; $refs.searchInput.form.dispatchEvent(new Event('submit'))"
                                            class="flex items-start gap-2 text-left p-2.5 rounded-xl bg-slate-50 hover:bg-accent/5 border border-slate-100 hover:border-accent/20 transition-all group/tip">
                                        <div class="w-5 h-5 rounded bg-white flex items-center justify-center shadow-sm text-[10px] text-accent group-hover/tip:bg-accent group-hover/tip:text-white transition-colors">
                                            <i class="fa-light @if($key === 'omluva') fa-calendar-xmark @elseif($key === 'zapas') fa-basketball @elseif($key === 'platba') fa-wallet @else fa-key @endif"></i>
                                        </div>
                                        <span class="text-[11px] font-bold text-slate-700 leading-tight">
                                            {{ __('search.ai_tips.' . $key) }}
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Search (Mobile/Tablet Trigger) -->
                <div x-data="{ searchOpen: null }" class="lg:hidden flex items-center">
                    <div class="flex items-center">
                        <!-- Standard Search Mobile -->
                        <button @click="searchOpen = (searchOpen === 'standard' ? null : 'standard'); if(searchOpen === 'standard') $nextTick(() => $refs.searchInputMobileStandard.focus())"
                                class="p-2 text-slate-400 hover:text-primary hover:bg-primary/5 rounded-xl transition-all min-w-[40px] min-h-[40px] flex items-center justify-center"
                                :class="{ 'bg-primary/5 text-primary': searchOpen === 'standard' }">
                            <i class="fa-light fa-magnifying-glass text-xl"></i>
                        </button>

                        <!-- AI Search Mobile -->
                        <button @click="searchOpen = (searchOpen === 'ai' ? null : 'ai'); if(searchOpen === 'ai') $nextTick(() => $refs.searchInputMobileAi.focus())"
                                class="p-2 text-slate-400 hover:text-primary hover:bg-primary/5 rounded-xl transition-all min-w-[40px] min-h-[40px] flex items-center justify-center"
                                :class="{ 'bg-primary/5 text-primary': searchOpen === 'ai' }">
                            <i class="fa-light fa-sparkles text-xl"></i>
                        </button>
                    </div>

                    <!-- Standard Search Mobile Overlay -->
                    <div x-show="searchOpen === 'standard'"
                         @click.away="searchOpen = null"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 -translate-y-2 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         class="fixed inset-x-0 top-18 w-screen bg-white shadow-2xl border-t border-slate-100 p-3 z-50 overflow-hidden"
                         style="display: none;">
                        <form action="{{ route('member.search') }}" method="GET" class="relative">
                            <input type="text"
                                   name="q"
                                   x-ref="searchInputMobileStandard"
                                   placeholder="{{ __('Search') }}..."
                                   class="w-full bg-slate-100 border-2 border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-700 focus:border-primary focus:ring-0 outline-none pr-10">
                            <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-primary">
                                <i class="fa-light fa-arrow-right text-sm"></i>
                            </button>
                        </form>
                    </div>

                    <!-- AI Search Mobile Overlay -->
                    <div x-show="searchOpen === 'ai'"
                         @click.away="searchOpen = null"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 -translate-y-2 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         class="fixed inset-x-0 top-18 w-screen bg-white shadow-2xl border-t border-slate-100 p-3 z-50 overflow-hidden"
                         style="display: none;">
                        <form action="{{ route('member.ai') }}" method="GET" class="relative" @submit.prevent="$dispatch('loading-start'); window.location.href = '{{ route('member.ai') }}?q=' + encodeURIComponent($refs.searchInputMobileAi.value)">
                            <input type="text"
                                   name="q"
                                   x-ref="searchInputMobileAi"
                                   placeholder="{{ __('search.ai_hint') }}"
                                   class="w-full bg-slate-100 border-2 border-slate-200 rounded-xl px-4 py-2 text-sm text-slate-700 focus:border-primary focus:ring-0 outline-none pr-10">
                            <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-primary">
                                <i class="fa-light fa-arrow-right text-sm"></i>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Notifications -->
                <livewire:member.notification-dropdown />

                <div class="hidden md:flex flex-col text-right leading-none gap-0.5">
                    <span class="text-sm font-black text-secondary tracking-tight">{{ auth()->user()->name }}</span>
                    <span class="text-[9px] font-bold uppercase tracking-[0.15em] text-slate-400">{{ auth()->user()->roles->pluck('name')->first() ?? __('nav.member') }}</span>
                </div>

                <div class="relative" x-data="{ userOpen: false }">
                    <button @click="userOpen = !userOpen" id="top-bar-avatar" class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl sm:rounded-2xl bg-slate-100 flex items-center justify-center text-secondary font-black border border-slate-200 hover:border-primary/30 hover:shadow-lg hover:shadow-primary/5 transition-all overflow-hidden group min-w-[40px] min-h-[40px]">
                        <img src="{{ auth()->user()->getAvatarUrl('thumb') }}" class="w-full h-full object-cover transition-transform group-hover:scale-110" alt="">
                    </button>

                    <div x-show="userOpen" @click.away="userOpen = false"
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         class="absolute right-0 mt-2 w-48 bg-white rounded-club shadow-xl border border-slate-100 py-2 text-slate-700 z-50">
                        <a href="{{ route('member.profile.edit') }}" class="block px-4 py-2 text-sm hover:bg-slate-50 transition-colors font-bold">
                            <i class="fa-light fa-user mr-2"></i> {{ __('nav.my_profile') }}
                        </a>
                        @if(auth()->user()?->canAccessAdmin())
                            <a href="{{ url(config('filament.panels.admin.path', 'admin')) }}" class="block px-4 py-2 text-sm text-accent hover:bg-accent/5 transition-colors font-bold">
                                <i class="fa-light fa-shield-check mr-2"></i> {{ __('nav.administration') }}
                            </a>
                        @endif
                        <a href="{{ route('public.home') }}" class="block px-4 py-2 text-sm hover:bg-slate-50 transition-colors font-bold">
                            <i class="fa-light fa-globe mr-2"></i> {{ __('nav.public_web') }}
                        </a>
                        <hr class="my-2 border-slate-100">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full text-left px-4 py-2 text-sm text-danger-600 hover:bg-danger-50 transition-colors font-bold">
                                <i class="fa-light fa-right-from-bracket mr-2"></i> {{ __('nav.logout') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="flex-1 flex overflow-hidden">
        <!-- Sidebar Navigation (Desktop) -->
        <aside class="hidden lg:flex w-72 flex-col bg-white border-r border-slate-200/60 relative z-20">
            <nav class="flex-1 overflow-y-auto p-6 space-y-1.5 custom-scrollbar">
                @foreach (config('navigation.member.main', []) as $item)
                    <a href="{{ route($item['route']) }}"
                       @wireNavigate
                       class="group flex items-center gap-3.5 px-4 py-3 rounded-2xl text-[13px] font-bold transition-all {{ request()->routeIs($item['route']) ? 'bg-primary text-white shadow-xl shadow-primary/20 scale-[1.02]' : 'text-slate-500 hover:bg-slate-50 hover:text-secondary' }}">
                        <div class="w-8 h-8 flex items-center justify-center rounded-xl transition-colors {{ request()->routeIs($item['route']) ? 'bg-white/20' : 'bg-slate-100 group-hover:bg-white group-hover:shadow-sm group-hover:text-primary' }}">
                            @if($item['icon'] ?? null)
                                <x-icon :name="$item['icon']" class="w-4 h-4" />
                            @endif
                        </div>
                        <span class="uppercase tracking-widest text-[11px]">{{ __($item['title']) }}</span>
                        @if(request()->routeIs($item['route']))
                            <i class="fa-light fa-chevron-right ml-auto text-[10px] opacity-50"></i>
                        @endif
                    </a>
                @endforeach

                @if(!empty(config('navigation.member.statistics')))
                    <div class="pt-8 pb-3 px-4 flex items-center gap-3">
                        <span class="text-[10px] font-black uppercase tracking-[0.25em] text-slate-400 whitespace-nowrap">{{ __('nav.statistics') }}</span>
                        <div class="h-px bg-slate-100 flex-1"></div>
                    </div>
                    @foreach (config('navigation.member.statistics', []) as $item)
                        <a href="{{ route($item['route']) }}"
                           @wireNavigate
                           class="group flex items-center gap-3.5 px-4 py-3 rounded-2xl text-[13px] font-bold transition-all {{ request()->routeIs($item['route']) ? 'bg-secondary text-white shadow-xl shadow-secondary/20 scale-[1.02]' : 'text-slate-500 hover:bg-slate-50 hover:text-secondary' }}">
                            <div class="w-8 h-8 flex items-center justify-center rounded-xl transition-colors {{ request()->routeIs($item['route']) ? 'bg-white/10' : 'bg-slate-100 group-hover:bg-white group-hover:shadow-sm group-hover:text-primary' }}">
                                @if($item['icon'] ?? null)
                                    <x-icon :name="$item['icon']" class="w-4 h-4" />
                                @endif
                            </div>
                            <span class="uppercase tracking-widest text-[11px]">{{ __($item['title']) }}</span>
                        </a>
                    @endforeach
                @endif
            </nav>

            <!-- Support / Help -->
            @if(!empty(config('navigation.member.support')))
                <div class="px-6 py-4">
                    @foreach (config('navigation.member.support', []) as $item)
                        <a href="{{ route($item['route']) }}"
                           @wireNavigate
                           class="group flex items-center gap-3.5 px-4 py-3 rounded-2xl transition-all relative {{ request()->routeIs($item['route']) ? 'bg-primary text-white shadow-xl shadow-primary/30' : 'bg-slate-50 text-slate-600 hover:bg-white hover:shadow-sm border border-slate-100/50' }}">

                            {{-- Pulzující tečka pro nápovědu --}}
                            <div class="relative w-8 h-8 flex items-center justify-center rounded-xl shrink-0 {{ request()->routeIs($item['route']) ? 'bg-white/20' : 'bg-white shadow-sm' }}">
                                <i class="fa-light fa-circle-question text-base {{ request()->routeIs($item['route']) ? 'text-white' : 'text-primary' }}"></i>
                                @if(!request()->routeIs($item['route']))
                                    <span class="absolute -top-0.5 -right-0.5 flex h-2 w-2">
                                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary-400 opacity-75"></span>
                                        <span class="relative inline-flex rounded-full h-2 w-2 bg-primary-600 shadow-[0_0_8px_rgba(var(--primary-600),0.4)]"></span>
                                    </span>
                                @endif
                            </div>

                            <span class="text-[11px] font-black uppercase tracking-widest">{{ __($item['title']) }}</span>

                            <i class="fa-light fa-arrow-right ml-auto text-[10px] opacity-40 group-hover:opacity-100 group-hover:translate-x-0.5 transition-all"></i>
                        </a>
                    @endforeach
                </div>
            @endif

            <!-- Pomoc a kontakt - kompaktní -->
            <div class="mt-auto p-6 pb-20 border-t border-slate-100 bg-slate-50/10 space-y-3">
                <a href="{{ route('member.help') }}" class="flex items-center gap-3 text-slate-400 hover:text-primary transition-colors group">
                    <div class="w-8 h-8 rounded-lg bg-slate-100 flex items-center justify-center group-hover:bg-primary/10 group-hover:text-primary transition-colors">
                        <i class="fa-light fa-circle-question text-sm"></i>
                    </div>
                    <span class="text-[10px] font-black uppercase tracking-widest">{{ __('nav.need_help') }}</span>
                </a>
                <div class="grid grid-cols-2 gap-2">
                    <a href="{{ route('member.contact.coach.form') }}"
                       class="flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-white border border-slate-200 text-[10px] font-bold text-slate-600 hover:border-primary/30 hover:text-primary transition-all"
                       title="{{ __('member.feedback.contact_coach_title') }}">
                        <i class="fa-light fa-whistle"></i>
                        <span>Trenér</span>
                    </a>
                    <a href="{{ route('member.contact.admin.form') }}"
                       class="flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-white border border-slate-200 text-[10px] font-bold text-slate-600 hover:border-primary/30 hover:text-primary transition-all"
                       title="{{ __('member.feedback.contact_admin_title') }}">
                        <i class="fa-light fa-user-gear"></i>
                        <span>Admin</span>
                    </a>
                </div>
            </div>
        </aside>

        <!-- Sidebar Mobile Overlay -->
        <div x-show="sidebarOpen"
             x-transition:enter="transition-opacity ease-linear duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity ease-linear duration-300"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/50 z-40 lg:hidden"
             @click="sidebarOpen = false"></div>

        <!-- Sidebar Mobile Content -->
        <div x-show="sidebarOpen"
             x-transition:enter="transition ease-in-out duration-300 transform"
             x-transition:enter-start="-translate-x-full"
             x-transition:enter-end="translate-x-0"
             x-transition:leave="transition ease-in-out duration-300 transform"
             x-transition:leave-start="translate-x-0"
             x-transition:leave-end="-translate-x-full"
             class="fixed inset-y-0 left-0 w-72 bg-white z-50 lg:hidden shadow-2xl flex flex-col">
            <div class="h-16 flex items-center justify-between px-6 border-b border-slate-100">
                <span class="font-black uppercase tracking-tight text-secondary">{{ __('nav.section_menu') }}</span>
                <button @click="sidebarOpen = false" class="p-2 text-slate-400 hover:text-rose-500 transition-colors">
                    <i class="fa-light fa-xmark text-2xl"></i>
                </button>
            </div>

            <!-- Team Selector (Mobile) -->
            <div class="px-6 py-4 border-b border-slate-50 bg-slate-50/50">
                <div class="mb-2 text-[10px] font-black uppercase tracking-[0.2em] text-slate-400">
                    {{ __('member.profile.section_settings.active_view') }}
                </div>
                <livewire:member.team-selector />
            </div>

            <nav class="flex-1 overflow-y-auto p-6 space-y-2">
                @foreach (config('navigation.member.main', []) as $item)
                    <a href="{{ route($item['route']) }}"
                       @click="sidebarOpen = false"
                       class="flex items-center gap-4 px-4 py-4 rounded-club text-base font-bold transition-all {{ request()->routeIs($item['route']) ? 'bg-primary text-white shadow-lg' : 'text-slate-600 hover:bg-slate-50' }}">
                        @if($item['icon'] ?? null)
                            <x-icon :name="$item['icon']" class="w-6 h-6 {{ request()->routeIs($item['route']) ? 'text-white' : 'text-slate-400' }}" />
                        @endif
                        {{ __($item['title']) }}
                    </a>
                @endforeach

                @if(!empty(config('navigation.member.statistics')))
                    <div class="mt-8 mb-2 px-4 text-xs font-black uppercase tracking-[0.2em] text-slate-400">{{ __('nav.statistics') }}</div>
                    @foreach (config('navigation.member.statistics', []) as $item)
                        <a href="{{ route($item['route']) }}"
                           @click="sidebarOpen = false"
                           class="flex items-center gap-4 px-4 py-4 rounded-club text-base font-bold transition-all {{ request()->routeIs($item['route']) ? 'bg-secondary text-white shadow-lg' : 'text-slate-600 hover:bg-slate-50' }}">
                            @if($item['icon'] ?? null)
                                <x-icon :name="$item['icon']" class="w-6 h-6 {{ request()->routeIs($item['route']) ? 'text-white' : 'text-slate-400' }}" />
                            @endif
                            {{ __($item['title']) }}
                        </a>
                    @endforeach
                @endif
            </nav>

            <!-- Support / Help (Mobile) -->
            @if(!empty(config('navigation.member.support')))
                <div class="px-6 py-4">
                    @foreach (config('navigation.member.support', []) as $item)
                        <a href="{{ route($item['route']) }}"
                           @click="sidebarOpen = false"
                           class="group flex items-center gap-4 px-4 py-3 rounded-2xl transition-all relative {{ request()->routeIs($item['route']) ? 'bg-primary text-white shadow-xl shadow-primary/30' : 'bg-slate-50 text-slate-600 border border-slate-100/50' }}">

                            <div class="relative w-8 h-8 flex items-center justify-center rounded-xl shrink-0 {{ request()->routeIs($item['route']) ? 'bg-white/20' : 'bg-white shadow-sm' }}">
                                <i class="fa-light fa-circle-question text-base {{ request()->routeIs($item['route']) ? 'text-white' : 'text-primary' }}"></i>
                                @if(!request()->routeIs($item['route']))
                                    <span class="absolute -top-0.5 -right-0.5 flex h-2 w-2">
                                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary-400 opacity-75"></span>
                                        <span class="relative inline-flex rounded-full h-2 w-2 bg-primary-600 shadow-[0_0_8px_rgba(var(--primary-600),0.4)]"></span>
                                    </span>
                                @endif
                            </div>

                            <span class="text-[13px] font-black uppercase tracking-widest">{{ __($item['title']) }}</span>

                            <i class="fa-light fa-arrow-right ml-auto text-xs opacity-40 transition-all"></i>
                        </a>
                    @endforeach
                </div>
            @endif

            <!-- Bottom Action / Help (Mobile) -->
            <div class="mt-auto border-t border-slate-100 bg-slate-50/30">
                <button @click="supportExpanded = !supportExpanded"
                        class="w-full flex items-center justify-between p-6 text-xs font-black uppercase tracking-widest text-slate-500 hover:text-primary transition-colors">
                    <span class="flex items-center gap-3">
                        <i class="fa-light fa-circle-question text-lg text-primary"></i>
                        {{ __('nav.contact_us') }}
                    </span>
                    <i class="fa-light transition-transform duration-300" :class="supportExpanded ? 'fa-chevron-down rotate-180' : 'fa-chevron-up'"></i>
                </button>

                <div x-show="supportExpanded"
                     x-collapse
                     class="px-6 pb-24 space-y-4">
                    <a href="{{ route('member.help') }}" @click="sidebarOpen = false" class="flex items-center gap-4 p-4 rounded-2xl bg-white border border-slate-100 shadow-sm text-slate-500">
                        <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-primary shrink-0">
                            <i class="fa-light fa-circle-question text-lg"></i>
                        </div>
                        <div class="flex flex-col">
                            <span class="text-xs font-black uppercase tracking-widest text-secondary">{{ __('nav.need_help') }}</span>
                            <span class="text-[10px] italic">{{ __('nav.help_text') }}</span>
                        </div>
                    </a>
                    <div class="grid grid-cols-2 gap-3">
                        <a href="{{ route('member.contact.coach.form') }}" @click="sidebarOpen = false"
                           class="flex items-center justify-center gap-2 p-3 rounded-2xl bg-white border border-slate-100 shadow-sm text-xs font-bold text-slate-600">
                            <i class="fa-light fa-whistle text-primary"></i>
                            {{ __('member.feedback.contact_coach_title') }}
                        </a>
                        <a href="{{ route('member.contact.admin.form') }}" @click="sidebarOpen = false"
                           class="flex items-center justify-center gap-2 p-3 rounded-2xl bg-white border border-slate-100 shadow-sm text-xs font-bold text-slate-600">
                            <i class="fa-light fa-user-gear text-slate-400"></i>
                            {{ __('member.feedback.contact_admin_title') }}
                        </a>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100 flex justify-center">
                        <button @click="$dispatch('open-cookie-settings'); sidebarOpen = false"
                                class="flex items-center gap-2 text-[10px] font-black uppercase tracking-widest text-slate-400 hover:text-primary transition-colors">
                            <i class="fa-light fa-cookie-bite"></i>
                            {{ __('cookies.settings_link') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <main class="flex-1 overflow-y-auto overflow-x-hidden bg-slate-50/50">
            <!-- Breadcrumbs / Page Header -->
            <div class="bg-white/40 backdrop-blur-sm border-b border-slate-200/60 py-6 px-4 sm:px-6 md:px-10">
                <div class="max-w-7xl mx-auto flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex items-start gap-4 sm:gap-6">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 text-[10px] font-black uppercase tracking-[0.2em] text-slate-400 mb-1">
                                <a href="{{ route('member.dashboard') }}" @wireNavigate class="hover:text-primary transition-colors">{{ __('nav.dashboard') }}</a>
                                <i class="fa-light fa-chevron-right text-[8px]"></i>
                                <span class="text-slate-300 italic">{{ brand_text($title ?? '') }}</span>
                            </div>
                            <h1 class="text-2xl md:text-3xl font-black uppercase tracking-tight text-secondary leading-none flex flex-wrap items-center gap-3">
                                {{ brand_text($title ?? __('nav.member_section')) }}
                                @if($showActiveTeamBadge ?? true)
                                    @php
                                        $activeTeamId = app(\App\Services\Member\MemberContext::class)->getActiveTeamId();
                                        $activeTeam = $activeTeamId ? \App\Models\Team::find($activeTeamId) : null;
                                    @endphp
                                    <span class="inline-flex items-center gap-3 px-5 py-2 @if($activeTeam) bg-primary/10 border-primary/30 text-primary @else bg-secondary/10 border-secondary/30 text-secondary @endif border-2 rounded-full text-[12px] font-black uppercase tracking-[0.2em] animate-fade-in shadow-xl shadow-primary/5 transition-all">
                                        <i class="fa-light @if($activeTeam) fa-users-viewfinder @else fa-layer-group @endif text-lg"></i>
                                        {{ $activeTeam ? $activeTeam->name : __('member.profile.section_settings.view_all_short') }}
                                        <span class="w-2 h-2 rounded-full @if($activeTeam) bg-primary @else bg-secondary @endif animate-pulse ml-1"></span>
                                    </span>
                                @endif
                            </h1>
                            @if(isset($subtitle))
                                <p class="text-[11px] sm:text-[13px] md:text-sm text-slate-500 font-medium italic opacity-80 leading-relaxed">{{ brand_text($subtitle) }}</p>
                            @endif
                        </div>
                    </div>

                    <!-- Header Actions (Desktop) -->
                    <div class="flex items-center gap-2 sm:gap-3">
                        @yield('header_actions')
                    </div>
                </div>
            </div>

            <!-- Page Content -->
            <div class="py-6 sm:py-8 md:py-10 px-4 sm:px-6 md:px-10">
                <div class="max-w-7xl mx-auto">
                    @if (session('status'))
                        <div x-data="{ show: true }"
                             x-show="show"
                             x-init="setTimeout(() => show = false, 8000)"
                             x-transition:leave="transition ease-in duration-500"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95"
                             class="mb-8 p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 rounded-2xl flex items-center gap-4 animate-fade-in">
                            <i class="fa-light fa-circle-check text-emerald-500 text-lg"></i>
                            <span class="font-bold text-sm">{{ session('status') }}</span>
                            <button @click="show = false" class="ml-auto text-emerald-500/50 hover:text-emerald-500 transition-colors">
                                <i class="fa-light fa-xmark"></i>
                            </button>
                        </div>
                    @endif

                    @if (session('error'))
                        <div x-data="{ show: true }"
                             x-show="show"
                             x-init="setTimeout(() => show = false, 12000)"
                             x-transition:leave="transition ease-in duration-500"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95"
                             class="mb-8 p-4 bg-rose-500/10 border border-rose-500/20 text-rose-700 rounded-2xl flex items-center gap-4 animate-fade-in">
                            <i class="fa-light fa-circle-exclamation text-rose-500 text-lg"></i>
                            <span class="font-bold text-sm">{{ session('error') }}</span>
                            <button @click="show = false" class="ml-auto text-rose-500/50 hover:text-rose-500 transition-colors">
                                <i class="fa-light fa-xmark"></i>
                            </button>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div x-data="{ show: true }"
                             x-show="show"
                             x-init="setTimeout(() => show = false, 15000)"
                             x-transition:leave="transition ease-in duration-500"
                             x-transition:leave-start="opacity-100 scale-100"
                             x-transition:leave-end="opacity-0 scale-95"
                             class="mb-8 p-4 bg-rose-500/10 border border-rose-500/20 text-rose-700 rounded-2xl animate-fade-in">
                            <div class="flex items-center gap-4 mb-2">
                                <i class="fa-light fa-circle-exclamation text-rose-500 text-lg"></i>
                                <span class="font-bold text-sm">Při ukládání došlo k chybám:</span>
                                <button @click="show = false" class="ml-auto text-rose-500/50 hover:text-rose-500 transition-colors">
                                    <i class="fa-light fa-xmark"></i>
                                </button>
                            </div>
                            <ul class="list-disc list-inside text-xs space-y-1 ml-9">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @yield('content')
                    {{ $slot ?? '' }}
                </div>
            </div>
        </main>
    </div>

    <!-- Bottom Navigation (Mobile Only) -->
    <nav class="lg:hidden h-20 bg-white/90 backdrop-blur-xl border-t border-slate-200/60 flex items-center justify-around px-2 z-30 shadow-[0_-10px_40px_rgba(0,0,0,0.08)] relative">
        <span class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary via-accent to-primary opacity-50"></span>
        <a href="{{ route('member.dashboard') }}" @wireNavigate class="flex flex-col items-center justify-center gap-1 p-2 rounded-2xl transition-all duration-300 min-w-[64px] min-h-[64px] {{ request()->routeIs('member.dashboard') ? 'text-primary bg-primary/5' : 'text-slate-400' }}">
            <i class="fa-light fa-grid-2 text-xl"></i>
            <span class="text-[8px] font-black uppercase tracking-[0.2em]">{{ __('nav.dashboard') }}</span>
        </a>
        <a href="{{ route('member.attendance.index') }}" @wireNavigate class="flex flex-col items-center justify-center gap-1 p-2 rounded-2xl transition-all duration-300 min-w-[64px] min-h-[64px] {{ request()->routeIs('member.attendance.*') ? 'text-primary bg-primary/5' : 'text-slate-400' }}">
            <i class="fa-light fa-calendar-star text-xl"></i>
            <span class="text-[8px] font-black uppercase tracking-[0.2em]">{{ __('nav.program') }}</span>
        </a>
        <a href="{{ route('member.profile.edit') }}" @wireNavigate class="flex flex-col items-center justify-center gap-1 p-2 rounded-2xl transition-all duration-300 min-w-[64px] min-h-[64px] {{ request()->routeIs('member.profile.*') ? 'text-primary bg-primary/5' : 'text-slate-400' }}">
            <i class="fa-light fa-user-gear text-xl"></i>
            <span class="text-[8px] font-black uppercase tracking-[0.2em]">{{ __('nav.profile') }}</span>
        </a>
        <button @click="sidebarOpen = true" class="flex flex-col items-center justify-center gap-1 p-2 rounded-2xl text-slate-400 hover:text-primary transition-all duration-300 min-w-[64px] min-h-[64px]">
            <i class="fa-light fa-circle-nodes text-xl"></i>
            <span class="text-[8px] font-black uppercase tracking-[0.2em]">{{ __('nav.more') }}</span>
        </button>
    </nav>

    <x-back-to-top />
    <livewire:sync-status-bar />
    <script>
        window.addEventListener('avatarUpdated', (event) => {
            const data = event.detail;
            console.log('Avatar updated event received:', data);
            const topAvatar = document.getElementById('top-bar-avatar');
            const profileAvatar = document.getElementById('avatarPreview');
            const deleteBtn = document.getElementById('avatar-delete-btn');

            if (topAvatar) {
                if (data.url) {
                    topAvatar.innerHTML = `<img src='${data.url}' class='w-full h-full object-cover rounded-full'>`;
                } else {
                    topAvatar.innerHTML = `<div class='w-full h-full flex items-center justify-center bg-primary text-white font-black'>${data.initials}</div>`;
                }
            }

            if (profileAvatar) {
                profileAvatar.src = data.url || 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';
            }

            if (deleteBtn) {
                if (data.url) {
                    deleteBtn.classList.remove('hidden');
                } else {
                    deleteBtn.classList.add('hidden');
                }
            }
        });

        // Resetujeme atributy na body při navigaci, aby nezůstaly viset (např. batch-active pro feedback widget)
        document.addEventListener('livewire:navigating', () => {
            document.body.removeAttribute('data-batch-active');
            document.body.removeAttribute('data-prediction-open');
            const fab = document.querySelector('.ks-fab-trigger');
            if (fab) {
                fab.style.setProperty('display', 'flex', 'important');
            }
        });
    </script>
    @stack('scripts')

    <x-cookie-consent :branding="$branding ?? []" />
    @livewireScripts
    <script>
        document.addEventListener('livewire:init', () => {
            const initTooltips = () => {
                document.querySelectorAll('[x-tooltip]').forEach(el => {
                    if (el._tippy) return;
                    const content = el.getAttribute('x-tooltip');
                    if (!content) return;

                    // Odstraníme obalující uvozovky, pokud existují (časté v Blade šablonách)
                    const cleanContent = content.trim().replace(/^['"](.*)['"]$/, '$1');

                    tippy(el, {
                        content: cleanContent,
                        allowHTML: true,
                        animation: 'shift-away',
                        theme: 'translucent',
                        arrow: true,
                        offset: [0, 10]
                    });
                });
            };

            initTooltips();
            Livewire.hook('morph.updated', initTooltips);
            window.addEventListener('reinit-tooltips', initTooltips);
        });
    </script>
</body>
</html>
