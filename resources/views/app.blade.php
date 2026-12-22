@php
    $path = request()->path();
    $isMemberArea = str_starts_with($path, 'm/') || request()->attributes->get('member_area_slug');
    $isCheckout = str_starts_with($path, 'c/') || str_starts_with($path, 'checkout') || str_starts_with($path, 'api-checkout');
    // Cores BrasaPay só no painel (vendedor/admin); checkout e área de membros seguem o DS original.
    // Mesma regra em resources/js/app.js (navegação sem recarregar a página).
    $bpComponent = (string) (($page ?? [])['component'] ?? '');
    $bpPanel = ! $isMemberArea && ! $isCheckout && ! str_starts_with($path, 'pagar')
        && ! preg_match('#^(Checkout|MemberAreaApp|ApiCheckout)/#', $bpComponent);
    $skipPanelPwa = $isMemberArea || $isCheckout;
    // Abertura animada: só no painel aberto dentro do app das lojas (marca no user agent, ver resources/js/lib/nativeApp.js).
    $bpInStoreApp = preg_match('#\\bBrasaPay-App/(ios|android)\\b#', (string) request()->userAgent()) === 1;
    $bpAppIntro = $bpPanel && $bpInStoreApp;
    $bpHtmlClass = trim(($bpPanel ? 'bp-panel' : '').($bpInStoreApp ? ' in-native-app' : ''));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if($bpHtmlClass !== '') class="{{ $bpHtmlClass }}"@endif>
<head>
    <meta charset="utf-8">
    @if($bpInStoreApp)
    {{-- No app das lojas a página ocupa a tela inteira (até atrás do relógio e da Dynamic Island);
         o espaço das barras do sistema vem do env(safe-area-inset-*) abaixo. --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <style>
        html.in-native-app body {
            /* --safe-area-inset-* vem do plugin SystemBars do Capacitor (Android antigo). */
            padding-top: max(env(safe-area-inset-top, 0px), var(--safe-area-inset-top, 0px));
            padding-bottom: max(env(safe-area-inset-bottom, 0px), var(--safe-area-inset-bottom, 0px));
        }
    </style>
    @else
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @endif
    @include('partials.panel-theme-init')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $sharePreview = $sharePreview ?? null;
    @endphp
    @if(is_array($sharePreview) && ! empty($sharePreview['title']))
    <title>{{ $sharePreview['title'] }}</title>
    @if(! empty($sharePreview['description']))
    <meta name="description" content="{{ $sharePreview['description'] }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $sharePreview['title'] }}">
    @if(! empty($sharePreview['description']))
    <meta property="og:description" content="{{ $sharePreview['description'] }}">
    @endif
    @if(! empty($sharePreview['url']))
    <meta property="og:url" content="{{ $sharePreview['url'] }}">
    @endif
    @if(! empty($sharePreview['image']))
    <meta property="og:image" content="{{ $sharePreview['image'] }}">
    @endif
    <meta name="twitter:card" content="{{ ! empty($sharePreview['image']) ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $sharePreview['title'] }}">
    @if(! empty($sharePreview['description']))
    <meta name="twitter:description" content="{{ $sharePreview['description'] }}">
    @endif
    @if(! empty($sharePreview['image']))
    <meta name="twitter:image" content="{{ $sharePreview['image'] }}">
    @endif
    @else
    <title>{{ config('getfy.app_name', config('app.name', 'Stacker')) }}</title>
    @endif
    @unless($skipPanelPwa)
    @php
        $wlFavicon = config('getfy.favicon_url');
        $wlFavicon = ($wlFavicon !== null && $wlFavicon !== '') ? $wlFavicon : '/images/favicon.png';
        $wlThemeColor = config('getfy.pwa_theme_color');
        $wlThemeColor = ($wlThemeColor !== null && $wlThemeColor !== '') ? $wlThemeColor : config('getfy.theme_primary', '#0ea5e9');
        $wlAppleIcon = config('getfy.pwa_icon_192');
        $wlVersion = null;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('branding_settings')) {
                $tenantId = auth()->check() ? auth()->user()?->tenant_id : null;
                $ts = null;
                if ($tenantId !== null) {
                    $ts = \App\Models\BrandingSetting::query()->where('tenant_id', $tenantId)->value('updated_at');
                }
                $ts = $ts ?: \App\Models\BrandingSetting::query()->whereNull('tenant_id')->value('updated_at');
                if ($ts) {
                    $wlVersion = (string) \Illuminate\Support\Carbon::parse($ts)->getTimestamp();
                }
            }
        } catch (\Throwable) {
            $wlVersion = null;
        }
        $wlWithVersion = function (string $url) use ($wlVersion): string {
            if (! $wlVersion) return $url;
            if (str_contains($url, 'v=')) return $url;
            return str_contains($url, '?') ? ($url.'&v='.$wlVersion) : ($url.'?v='.$wlVersion);
        };
    @endphp
    <link rel="icon" href="{{ $wlWithVersion($wlFavicon) }}" type="image/png">
    <link rel="manifest" href="{{ $wlWithVersion(url('/manifest.json')) }}">
    <meta name="theme-color" content="{{ $wlThemeColor }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    @if($wlAppleIcon !== null && $wlAppleIcon !== '')
    <link rel="apple-touch-icon" href="{{ $wlWithVersion($wlAppleIcon) }}">
    @elseif(is_file(public_path('icons/icon-192x192.png')))
    <link rel="apple-touch-icon" href="{{ $wlWithVersion(url('/icons/icon-192x192.png')) }}">
    @elseif(is_file(public_path('icons/icon-512x512.png')))
    <link rel="apple-touch-icon" href="{{ $wlWithVersion(url('/icons/icon-512x512.png')) }}">
    @endif
    <script @if(!empty($cspNonce)) nonce="{{ $cspNonce }}" @endif>
        (function(){var e=null;window.addEventListener('beforeinstallprompt',function(t){t.preventDefault();e=t;window.__pwaInstallPrompt=e;},{capture:true});Object.defineProperty(window,'__pwaInstallPrompt',{get:function(){return e;},set:function(t){e=t;}});})();
    </script>
    @endunless
    @inertiaHead
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased">
    @if($bpAppIntro)
        @include('partials.app-intro')
    @endif
    @php
        $page = $page ?? [];
        $page['props'] = array_merge(
            [
                'auth' => ['user' => null],
                'flash' => ['success' => null, 'error' => null],
                'platform' => null,
            ],
            $page['props'] ?? []
        );
    @endphp
    <div id="app" data-page="{{ json_encode($page) }}"></div>
</body>
</html>
