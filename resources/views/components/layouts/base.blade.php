{{-- `light` pins a shell to the light theme whatever the visitor's appearance
     setting is. The public site is designed light only; the workspaces keep the
     visitor's choice. --}}
@props([
    'light' => false,
])
<!doctype html>
{{-- The language and its direction, from whatever LocaleMiddleware settled on.
     An Arabic page marked ltr would lay every row out backwards. Asked inline
     rather than assigned to a variable up here: a short php directive above the
     block below makes the compiler pair the wrong directives. --}}
<html lang="{{ app(\App\Services\LocaleService::class)->current()->value }}" dir="{{ app(\App\Services\LocaleService::class)->current()->direction() }}">
	<head>
		<meta charset="utf-8">
		<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
		<meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}"/>
        @php
            $siteName = $_configs['name'] ?? config('app.name');
            $meta = config('_setups.metadata');
            $pageTitle = trim(config('_setups.title') ? config('_setups.title') . ' | ' . $siteName : $siteName);
        @endphp

		<title>{{ $pageTitle }}</title>
		<meta name="author" content="{{ $siteName }}">
		<link rel="icon" type="image/x-icon" href="{{ $_configs['favicon'] ?? '' }}">

        {{-- SEO / social metadata — populated via kSetMetaData() --}}
        @if ($meta['description'] ?? null)
            <meta name="description" content="{{ $meta['description'] }}">
        @endif
        @if ($meta['key'] ?? null)
            <meta name="keywords" content="{{ $meta['key'] }}">
        @endif
        <link rel="canonical" href="{{ $meta['url'] ?? url()->current() }}">

        <meta property="og:site_name" content="{{ $siteName }}">
        <meta property="og:type" content="{{ $meta['type'] ?? 'website' }}">
        <meta property="og:title" content="{{ $pageTitle }}">
        <meta property="og:url" content="{{ $meta['url'] ?? url()->current() }}">
        @if ($meta['description'] ?? null)
            <meta property="og:description" content="{{ $meta['description'] }}">
        @endif
        @if ($meta['image'] ?? null)
            <meta property="og:image" content="{{ $meta['image'] }}">
        @endif

        <meta name="twitter:card" content="{{ ($meta['image'] ?? null) ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title" content="{{ $pageTitle }}">
        @if ($meta['description'] ?? null)
            <meta name="twitter:description" content="{{ $meta['description'] }}">
        @endif
        @if ($meta['image'] ?? null)
            <meta name="twitter:image" content="{{ $meta['image'] }}">
        @endif

		@livewireStyles
        @fluxAppearance
        {{-- Flux keeps its own reference to applyAppearance at alpine:init and
             re-runs it on every effect, navigate swap and system theme change, so
             removing `dark` once is undone a moment later. Wrapping it here, before
             Flux takes that reference, makes every one of those calls honour a
             light-only shell. --}}
        <script>
            (() => {
                const apply = window.Flux.applyAppearance;

                window.Flux.applyAppearance = (appearance) => document.body?.hasAttribute('data-light-only')
                    ? document.documentElement.classList.remove('dark')
                    : apply(appearance);
            })();
        </script>
        {{-- The visitor's accessibility choices (footer panel), applied before
             the first paint so the page never flashes at the wrong size. Also
             decides whether entrance animations run at all: motion-ok is set
             only when neither the system nor the visitor asked for stillness. --}}
        <script>
            window.applyA11y = (settings) => {
                const root = document.documentElement;
                const a = settings || {};

                root.style.fontSize = a.size && a.size !== 100 ? a.size + '%' : '';
                ['contrast', 'gray', 'font', 'links', 'spacing', 'still'].forEach((key) => root.classList.toggle('a11y-' + key, !!a[key]));
                root.classList.toggle('motion-ok', !a.still && !window.matchMedia('(prefers-reduced-motion: reduce)').matches);
            };

            (() => {
                let settings = {};
                try { settings = JSON.parse(localStorage.getItem('a11y') || '{}') || {}; } catch {}
                window.applyA11y(settings);
            })();
        </script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- The install's brand colours over the compiled ones. After @vite, and
             unlayered, so it wins; empty for the colours app.css was built with. --}}
        @if ($brandStyles = kBrandStyles())
            <style>{!! $brandStyles !!}</style>
        @endif
        <meta name="theme-color" content="{{ kBrandColor('secondary', 900) }}">
        {{-- FONT --}}
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600&display=swap" rel="stylesheet" />
        {{-- FONT --}}
		@stack('styles')
	</head>

	<body
        x-data="animationOnScroll"
        @if ($light) data-light-only @endif
        {{
            $attributes->class([
                'antialiased font-sans',
                'custom-scrollbar',
                'bg-background-light text-ink transition-colors duration-200 ease-out-strong dark:bg-background-dark dark:text-slate-100'
            ])->merge()
        }}
    >
        {{-- Runs on every load and every wire:navigate swap, so the theme follows
             the shell: forced light on the public site, the stored appearance
             again on the way back into a workspace. --}}
        <script>
            (() => {
                if (@js($light)) {
                    document.documentElement.classList.remove('dark');
                } else if (window.Flux?.applyAppearance) {
                    window.Flux.applyAppearance(window.localStorage.getItem('flux.appearance') || 'system');
                }
            })();
        </script>

        {{ $slot }}

        {{-- The cookie notice sits in the base shell rather than the public one:
             the session cookie it is about is set by signing in, so a notice that
             only appeared on the marketing pages would be describing the one part
             of the site that does not set it. --}}
        <x-site.cookie-banner />

        {{-- TOAST --}}
        @persist('toast')
            <flux:toast.group expanded>
                <flux:toast />
            </flux:toast.group>
        @endpersist
        {{-- TOAST --}}
		@stack('scripts')
        @fluxScripts
		@livewireScriptConfig
	</body>
</html>
