<!DOCTYPE html>
<html lang="fr" class="dark">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=no" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="theme-color" content="#0a0a0a" />

    {{-- iOS PWA --}}
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
    <meta name="apple-mobile-web-app-title" content="Conseilleria" />
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-180.png') }}" />
    <link rel="apple-touch-icon" sizes="152x152" href="{{ asset('icons/icon-152.png') }}" />
    <link rel="apple-touch-icon" sizes="167x167" href="{{ asset('icons/icon-167.png') }}" />
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('icons/icon-180.png') }}" />

    {{-- PWA standard --}}
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}" />
    <link rel="icon" type="image/svg+xml" href="{{ asset('icons/icon.svg') }}" />

    <title>{{ config('app.name') }} — {{ $title ?? 'Trading' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen antialiased">
    {{-- Topbar - terminal style --}}
    <header class="hairline-b sticky top-0 z-40 bg-[var(--color-ink-0)]/95 backdrop-blur-md"
        style="padding-top: env(safe-area-inset-top);">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6">
            <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-2.5 group">
                <div class="relative h-7 w-7 flex items-center justify-center bg-[var(--color-accent)] text-[var(--color-ink-0)] text-sm font-bold font-mono">
                    TC
                </div>
                <div class="leading-none">
                    <div class="font-display text-base font-semibold tracking-tight">Trading Conseilleria</div>
                    <div class="text-[10px] uppercase tracking-[0.18em] text-[var(--color-paper-4)] font-mono">ICT/SMC TERMINAL</div>
                </div>
            </a>

            {{-- Desktop nav --}}
            <nav class="hidden md:flex items-center gap-1">
                @php($currentRoute = request()->route()->getName())
                @foreach ([
                    'home' => 'Nouveau',
                    'trades.index' => 'Historique',
                    'stats' => 'Stats',
                ] as $route => $label)
                    <a href="{{ route($route) }}" wire:navigate
                        class="px-4 py-2 text-xs font-semibold uppercase tracking-[0.14em] transition-colors
                        @class([
                            'text-[var(--color-accent)]' => $currentRoute === $route,
                            'text-[var(--color-paper-3)] hover:text-[var(--color-paper)]' => $currentRoute !== $route,
                        ])">
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            {{-- Mobile : status badge live --}}
            <div class="md:hidden flex items-center gap-2 text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper-3)]">
                <span class="h-1.5 w-1.5 rounded-full bg-[var(--color-bull)] animate-pulse-soft"></span>
                LIVE
            </div>
        </div>

        {{-- Decorative ticker line --}}
        <div class="hidden md:block h-px bg-gradient-to-r from-transparent via-[var(--color-line-strong)] to-transparent"></div>
    </header>

    <main class="pb-20 md:pb-8">
        {{ $slot }}
    </main>

    {{-- Mobile bottom nav (iOS-style) --}}
    <nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-[var(--color-ink-1)]/95 backdrop-blur-md hairline-t"
        style="padding-bottom: env(safe-area-inset-bottom);">
        <div class="grid grid-cols-3">
            @php($currentRoute = request()->route()->getName())
            @foreach ([
                'home' => ['label' => 'Analyser', 'icon' => 'M12 2L2 7v10l10 5 10-5V7L12 2zm0 2.18L19.5 8 12 11.82 4.5 8 12 4.18z'],
                'trades.index' => ['label' => 'Historique', 'icon' => 'M3 3h18v2H3V3zm0 4h18v2H3V7zm0 4h12v2H3v-2zm0 4h12v2H3v-2zm0 4h18v2H3v-2z'],
                'stats' => ['label' => 'Stats', 'icon' => 'M3 13h2v8H3v-8zm4-6h2v14H7V7zm4-4h2v18h-2V3zm4 8h2v10h-2V11zm4-4h2v14h-2V7z'],
            ] as $route => $meta)
                <a href="{{ route($route) }}" wire:navigate
                    class="flex flex-col items-center justify-center gap-1 py-3 transition-colors
                    @class([
                        'text-[var(--color-accent)]' => $currentRoute === $route,
                        'text-[var(--color-paper-3)]' => $currentRoute !== $route,
                    ])">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor">
                        <path d="{{ $meta['icon'] }}" />
                    </svg>
                    <span class="text-[10px] font-semibold uppercase tracking-wider">{{ $meta['label'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>

    {{-- PWA Install Prompt (iOS spécifique) --}}
    <div id="pwa-install-banner"
        class="hidden fixed bottom-20 md:bottom-6 inset-x-4 md:inset-x-auto md:right-6 md:max-w-sm z-50 card p-4 shadow-2xl animate-fade-in"
        style="border-color: var(--color-accent);">
        <div class="flex items-start gap-3">
            <div class="h-10 w-10 flex items-center justify-center bg-[var(--color-accent)] text-[var(--color-ink-0)] text-sm font-bold font-mono shrink-0">TC</div>
            <div class="flex-1 min-w-0">
                <div class="text-eyebrow-accent">Installer l'app</div>
                <p class="mt-1 text-sm text-[var(--color-paper)]">
                    <span id="pwa-instructions-ios" class="hidden">
                        Appuie sur <span class="font-mono text-[var(--color-accent)]">⎙ Partager</span> en bas, puis "Sur l'écran d'accueil".
                    </span>
                    <span id="pwa-instructions-android" class="hidden">
                        Tape l'icône <span class="font-mono text-[var(--color-accent)]">⋮</span> du navigateur, puis "Installer l'application".
                    </span>
                </p>
                <button onclick="document.getElementById('pwa-install-banner').remove(); localStorage.setItem('pwa-install-dismissed', '1')"
                    class="mt-2 text-[10px] uppercase tracking-[0.18em] text-[var(--color-paper-4)] hover:text-[var(--color-paper-2)] font-mono">
                    Plus tard
                </button>
            </div>
        </div>
    </div>

    @livewireScripts

    {{-- PWA service worker + install detection --}}
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => {});
            });
        }

        // Detect if running as installed PWA
        const isStandalone = window.matchMedia('(display-mode: standalone)').matches
            || window.navigator.standalone === true;

        if (!isStandalone && !localStorage.getItem('pwa-install-dismissed')) {
            const ua = navigator.userAgent;
            const isIOS = /iPad|iPhone|iPod/.test(ua) && !window.MSStream;
            const isAndroid = /Android/.test(ua);

            if (isIOS || isAndroid) {
                setTimeout(() => {
                    const banner = document.getElementById('pwa-install-banner');
                    if (banner) {
                        banner.classList.remove('hidden');
                        if (isIOS) document.getElementById('pwa-instructions-ios').classList.remove('hidden');
                        if (isAndroid) document.getElementById('pwa-instructions-android').classList.remove('hidden');
                    }
                }, 3000);
            }
        }
    </script>
</body>
</html>
