{{-- "Translate this page": Google's website translator behind the site's own menu.

     It translates what is on the screen, database content included, which the
     lang/*.json files cannot. The choice is kept in localStorage and in the
     googtrans cookie Google reads, so it carries to every page. Google's script
     is only fetched once somebody has chosen a language. --}}
@props([
    // Code => the language's name in itself, and the flag shown beside it.
    'languages' => [
        'ha' => ['Hausa', 'NG'],
        'ig' => ['Asụsụ Igbo', 'NG'],
        'yo' => ['Yorùbá', 'NG'],
        'fr' => ['Français', 'FR'],
    ],
])

@php($original = App\Enums\LocaleEnum::tryFrom(app()->getLocale()) ?? App\Enums\LocaleEnum::EN)

<div
    x-data="kPageTranslator(@js(array_keys($languages)), @js(app()->getLocale()))"
    @click.outside="open = false"
    @keydown.escape="open = false"
    class="notranslate relative"
    translate="no"
>
    <button
        type="button"
        @click="open = ! open"
        :aria-expanded="open"
        aria-haspopup="menu"
        aria-label="{{ __('Translate this page') }}"
        :class="current ? 'border-brand-400 text-brand-600' : 'border-slate-200 text-navy-900'"
        class="flex h-10 items-center gap-1.5 rounded-full border px-2.5 transition-colors hover:border-brand-400 hover:text-brand-600 focus-visible:outline-2 focus-visible:outline-brand-500"
    >
        <flux:icon.language class="size-[18px]" />
        <span x-show="current" x-text="current" class="text-xs font-semibold uppercase" x-cloak></span>
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition duration-150 ease-out-strong"
        x-transition:enter-start="-translate-y-1 opacity-0"
        x-transition:enter-end="translate-y-0 opacity-100"
        x-transition:leave="transition duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        role="menu"
        class="absolute right-0 z-50 mt-2 w-60 origin-top-right overflow-hidden rounded-xl border border-slate-200/70 bg-white shadow-[0_8px_28px_color-mix(in_oklab,var(--color-navy-900)_14%,transparent)]"
    >
        <p class="px-4 pt-3 pb-1 text-xs font-semibold tracking-wider text-brand-600 uppercase">{{ __('Translate this page') }}</p>

        <div class="p-1.5">
            <button type="button" role="menuitem" @click="choose('')" class="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-sm text-navy-900 hover:bg-slate-900/5">
                <span class="flex items-center gap-2.5">
                    <flux:flag class="leading-none" :country="$original->flag()" size="xs" />
                    {{ __('Original') }}
                </span>
                <flux:icon.check variant="micro" class="text-brand-600" x-show="! current" />
            </button>

            @foreach ($languages as $code => [$name, $flag])
                <button type="button" role="menuitem" @click="choose('{{ $code }}')" class="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-sm text-navy-900 hover:bg-slate-900/5">
                    <span class="flex items-center gap-2.5">
                        <flux:flag class="leading-none" :country="$flag" size="xs" />
                        <span lang="{{ $code }}">{{ $name }}</span>
                    </span>
                    <flux:icon.check variant="micro" class="text-brand-600" x-show="current === '{{ $code }}'" x-cloak />
                </button>
            @endforeach
        </div>
    </div>

    <div id="google_translate_element" class="hidden"></div>
</div>

@once
    @push('styles')
        <style>
            /* Google's own bar, tooltip and highlight. The site's menu replaces them. */
            body > .skiptranslate, .goog-te-banner-frame, iframe.skiptranslate, #goog-gt-tt, .goog-te-balloon-frame, .VIpgJd-ZVi9od-ORHb-OEVmcd, .VIpgJd-ZVi9od-aZ2wEe-wOHMyf { display: none !important; }
            body { top: 0 !important; position: static !important; }
            .goog-text-highlight { background: none !important; box-shadow: none !important; }
            font[style] { background: none !important; box-shadow: none !important; }
        </style>
    @endpush

    @push('scripts')
        <script>
            window.kPageTranslator = (languages, source) => {
                const KEY = 'page-translate';

                const read = () => { try { return localStorage.getItem(KEY) || ''; } catch { return ''; } };
                const write = (code) => { try { code ? localStorage.setItem(KEY, code) : localStorage.removeItem(KEY); } catch {} };
                const fromCookie = () => (document.cookie.match(/(?:^|;\s*)googtrans=\/[^/]*\/([^;]+)/) || [])[1] || '';

                // Google reads the cookie on the bare host and on the dotted
                // domain, so both are written and both are cleared.
                const cookie = (code) => {
                    const value = code ? `/${source}/${code}` : '';
                    const expiry = code ? '' : ';expires=Thu, 01 Jan 1970 00:00:00 GMT';
                    document.cookie = `googtrans=${value};path=/${expiry}`;
                    if (location.hostname.includes('.')) {
                        document.cookie = `googtrans=${value};path=/;domain=.${location.hostname}${expiry}`;
                    }
                };

                const load = () => {
                    if (window.google?.translate || document.getElementById('google-translate-script')) return;

                    window.kGoogleTranslateInit = () => new google.translate.TranslateElement(
                        { pageLanguage: source, includedLanguages: languages.join(','), autoDisplay: false },
                        'google_translate_element',
                    );

                    const script = document.createElement('script');
                    script.id = 'google-translate-script';
                    script.src = 'https://translate.google.com/translate_a/element.js?cb=kGoogleTranslateInit';
                    document.body.appendChild(script);
                };

                return {
                    open: false,
                    current: '',

                    init() {
                        const code = read() || fromCookie();
                        if (! languages.includes(code)) return;

                        this.current = code;
                        write(code);
                        cookie(code);
                        load();
                    },

                    choose(code) {
                        this.open = false;

                        // Google cannot reliably undo itself, so going back to the
                        // original is a clean reload with the choice forgotten.
                        if (! code) {
                            write('');
                            cookie('');
                            location.reload();
                            return;
                        }

                        this.current = code;
                        write(code);
                        cookie(code);

                        const combo = document.querySelector('.goog-te-combo');
                        if (combo) {
                            combo.value = code;
                            combo.dispatchEvent(new Event('change'));
                        } else {
                            load();
                        }
                    },
                };
            };
        </script>
    @endpush
@endonce
