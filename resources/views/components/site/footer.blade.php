{{-- The public footer. Contacts, address and socials come from Parish settings
     and render only once supplied — an empty column is left out rather than
     filled with a placeholder that could be mistaken for the parish's details.

     The legal links are built from the enum, so publishing a new policy type puts
     it in the footer of every public page without anyone coming back here. --}}
@php($policies = App\Enums\PolicyTypeEnum::cases())
@php($parish = (array) ($_configs['parish'] ?? []))
@php($socials = collect((array) ($_configs['social-handles'] ?? []))
    ->map(fn ($handle) => ['handle' => App\Enums\SocialHandleEnum::tryFrom((string) data_get($handle, 'platform')), 'url' => data_get($handle, 'url')])
    ->filter(fn ($item) => $item['handle'] && filled($item['url']) && ! $item['handle']->isSupport()))

<div class="mx-auto mt-16 w-full max-w-7xl px-4 sm:px-6">
    <x-site.newsletter />
</div>

<footer class="bg-navy-900 text-slate-300">
    <div class="mx-auto grid w-full max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-2 lg:grid-cols-[1.2fr_1.5fr_1fr_1.3fr] lg:gap-0 lg:divide-x lg:divide-white/10">
        <div class="space-y-5 lg:pe-8">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                <svg viewBox="0 0 24 24" class="h-12 w-12 shrink-0 text-white" fill="currentColor" aria-hidden="true"><path d="M10.5 1.5h3v6h6v3h-6v12h-3v-12h-6v-3h6z"/></svg>
                <span class="leading-none">
                    <span class="block max-w-48 text-lg leading-[1.1] font-extrabold text-white uppercase">{{ $_configs['name'] }}</span>
                    <span class="mt-1.5 block text-[10px] font-medium tracking-[0.2em] text-slate-400 uppercase">{{ data_get($parish, 'tagline') }}</span>
                </span>
            </a>
            @php($motto = array_key_exists('motto', $parish) ? $parish['motto'] : __('Christ · Community · Service'))
            @if (filled($motto))
                <p class="font-heading text-lg text-slate-300 italic">{{ $motto }}</p>
            @endif
            @if (filled($parish['archdiocese'] ?? null))
                <p class="text-sm text-slate-400">{{ $parish['archdiocese'] }}</p>
            @endif
        </div>

        <div class="lg:px-8">
            <p class="font-heading text-lg font-semibold text-white">{{ __('Quick Links') }}</p>
            <div class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2.5 text-sm">
                <a href="{{ route('about') }}" class="hover:text-brand-300">{{ __('About Us') }}</a>
                <a href="{{ route('blog.index') }}" class="hover:text-brand-300">{{ __('News') }}</a>
                <a href="{{ route('activities') }}" class="hover:text-brand-300">{{ __('Activities') }}</a>
                <a href="{{ route('calendar') }}" class="hover:text-brand-300">{{ __('Parish Calendar') }}</a>
                <a href="{{ route('sacraments') }}" class="hover:text-brand-300">{{ __('Sacraments') }}</a>
                <a href="{{ route('projects') }}" class="hover:text-brand-300">{{ __('Projects & Support') }}</a>
                <a href="{{ route('mass') }}" class="hover:text-brand-300">{{ __('Mass & Liturgy') }}</a>
                <a href="{{ route('notices') }}" class="hover:text-brand-300">{{ __('Announcements') }}</a>
                <a href="{{ route('societies') }}" class="hover:text-brand-300">{{ __('Societies') }}</a>
                <a href="{{ route('faq') }}" class="hover:text-brand-300">{{ __('FAQs') }}</a>
            </div>
        </div>

        <div class="lg:px-8">
            <p class="font-heading text-lg font-semibold text-white">{{ __('Take part') }}</p>
            <div class="mt-4 space-y-2.5 text-sm">
                <a href="{{ route('give') }}" class="block hover:text-brand-300">{{ __('Give') }}</a>
                <a href="{{ route('harvest') }}" class="block hover:text-brand-300">{{ __('Harvest & Bazaar') }}</a>
                <a href="{{ route('mass.book') }}" class="block hover:text-brand-300">{{ __('Book a Mass') }}</a>
            </div>
        </div>

        <div class="lg:ps-8">
            <p class="font-heading text-lg font-semibold text-white">{{ __('Get in Touch') }}</p>
            <ul class="mt-4 space-y-3 text-sm">
                @if (filled($_configs['address'] ?? null))
                    <li class="flex gap-3"><flux:icon.map-pin class="mt-0.5 size-4 shrink-0 text-brand-400" /><address class="whitespace-pre-line not-italic">{{ $_configs['address'] }}</address></li>
                @endif
                @if (filled($_configs['phone'] ?? null))
                    <li class="flex gap-3"><flux:icon.phone class="mt-0.5 size-4 shrink-0 text-brand-400" /><a href="tel:{{ $_configs['phone'] }}" class="hover:text-brand-300">{{ $_configs['phone'] }}</a></li>
                @endif
                @if (filled($_configs['email'] ?? null))
                    <li class="flex gap-3"><flux:icon.envelope class="mt-0.5 size-4 shrink-0 text-brand-400" /><a href="mailto:{{ $_configs['email'] }}" class="break-all hover:text-brand-300">{{ $_configs['email'] }}</a></li>
                @endif
                <li class="flex gap-3"><flux:icon.chat-bubble-left-right class="mt-0.5 size-4 shrink-0 text-brand-400" /><a href="{{ route('contact') }}" class="hover:text-brand-300">{{ __('All contact details') }}</a></li>
            </ul>

            @if ($socials->isNotEmpty())
                <p class="mt-8 font-heading text-lg font-semibold text-white">{{ __('Follow Us') }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    @foreach ($socials as $social)
                        @php($label = $social['handle']->label())
                        @php($icon = 'images/socials/'.$social['handle']->icon().'-white.png')
                        <a href="{{ $social['url'] }}" rel="noopener" target="_blank" aria-label="{{ $label }}" class="grid h-9 w-9 place-items-center rounded-full bg-white/10 transition-colors hover:bg-brand-500">
                            @if (file_exists(public_path($icon)))
                                <img src="{{ asset($icon) }}" alt="{{ $label }}" class="h-4 w-4">
                            @else
                                <span class="text-xs font-semibold text-white">{{ str($label)->substr(0, 1)->upper() }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="border-t border-white/10">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-3 px-4 py-5 text-xs text-slate-400 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p>
                &copy; {{ now()->year }} {{ $_configs['name'] }}. {{ __('All rights reserved.') }}
                <span class="text-slate-500">&middot; {{ __('Developed by') }}
                    <a href="https://hellomoint.com" rel="noopener" target="_blank" class="text-slate-300 hover:text-brand-300">Moint Solution</a></span>
            </p>

            {{-- Accessibility: kept in this browser only (localStorage "a11y"),
                 applied through window.applyA11y from layouts/base. --}}
            <div
                class="relative sm:order-last"
                x-data="{
                    open: false,
                    a: { size: 100, contrast: false, gray: false, font: false, links: false, spacing: false, still: false },
                    init() {
                        try { Object.assign(this.a, JSON.parse(localStorage.getItem('a11y') || '{}') || {}) } catch {}
                    },
                    save() {
                        window.applyA11y(this.a);
                        try { localStorage.setItem('a11y', JSON.stringify(this.a)) } catch {}
                    },
                    resize(step) {
                        this.a.size = step === 0 ? 100 : Math.min(150, Math.max(90, this.a.size + step));
                        this.save();
                    },
                    toggle(key) {
                        this.a[key] = ! this.a[key];
                        this.save();
                    },
                    reset() {
                        this.a = { size: 100, contrast: false, gray: false, font: false, links: false, spacing: false, still: false };
                        this.save();
                    },
                }"
                @keydown.escape.window="open = false"
                @click.outside="open = false"
            >
                <button
                    type="button"
                    @click="open = ! open"
                    :aria-expanded="open"
                    aria-controls="a11y-panel"
                    class="inline-flex items-center gap-2 rounded-full border border-white/15 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:border-brand-400 hover:text-brand-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-400"
                >
                    <svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true"><circle cx="12" cy="4" r="2"/><path d="M20 8.5c0 .6-.4 1-1 1.1l-4.5.7V14l1.9 6.6a1 1 0 0 1-1.9.6L12.6 15h-1.2l-1.9 6.2a1 1 0 0 1-1.9-.6L9.5 14v-3.7L5 9.6a1 1 0 1 1 .3-2l6.2.9h1l6.2-.9c.7-.1 1.3.4 1.3.9Z"/></svg>
                    {{ __('Accessibility') }}
                </button>

                <div
                    id="a11y-panel"
                    x-show="open"
                    x-cloak
                    x-transition.origin.bottom
                    role="dialog"
                    aria-label="{{ __('Accessibility settings') }}"
                    class="absolute bottom-full z-30 mb-3 w-72 rounded-xl bg-white p-4 text-left text-sm text-navy-900 shadow-[0_20px_50px_rgba(0,0,0,0.35)] max-sm:left-0 sm:right-0"
                >
                    <p class="font-heading text-lg font-semibold">{{ __('Accessibility') }}</p>

                    <div class="mt-3 flex items-center justify-between gap-2">
                        <span class="font-medium">{{ __('Text size') }}</span>
                        <div class="flex items-center gap-1">
                            <button type="button" @click="resize(-10)" :disabled="a.size <= 90" class="grid size-8 place-items-center rounded-full border border-slate-200 font-semibold hover:border-brand-500 disabled:opacity-40" aria-label="{{ __('Smaller text') }}">A−</button>
                            <button type="button" @click="resize(0)" class="min-w-12 rounded-full px-2 py-1 text-xs tabular-nums hover:bg-slate-100" aria-label="{{ __('Reset text size') }}" x-text="a.size + '%'"></button>
                            <button type="button" @click="resize(10)" :disabled="a.size >= 150" class="grid size-8 place-items-center rounded-full border border-slate-200 text-base font-semibold hover:border-brand-500 disabled:opacity-40" aria-label="{{ __('Larger text') }}">A+</button>
                        </div>
                    </div>

                    <div class="mt-3 space-y-1 border-t border-slate-100 pt-3">
                        @foreach ([
                            'contrast' => __('Higher contrast'),
                            'gray' => __('Greyscale'),
                            'font' => __('Easy-read font'),
                            'spacing' => __('More line spacing'),
                            'links' => __('Underline links'),
                            'still' => __('Stop animations'),
                        ] as $key => $label)
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="a.{{ $key }}"
                                @click="toggle('{{ $key }}')"
                                class="flex w-full items-center justify-between rounded-lg px-2 py-1.5 hover:bg-slate-50"
                            >
                                <span>{{ $label }}</span>
                                <span :class="a.{{ $key }} ? 'bg-brand-500' : 'bg-slate-300'" class="relative h-5 w-9 rounded-full transition-colors">
                                    <span :class="a.{{ $key }} ? 'translate-x-4' : 'translate-x-0'" class="absolute top-0.5 left-0.5 size-4 rounded-full bg-white shadow transition-transform"></span>
                                </span>
                            </button>
                        @endforeach
                    </div>

                    <button type="button" @click="reset()" class="mt-3 w-full rounded-full border border-slate-200 py-1.5 text-xs font-semibold hover:border-brand-500">{{ __('Reset all') }}</button>
                </div>
            </div>

            <nav aria-label="Legal" class="flex flex-wrap items-center gap-x-3 gap-y-2">
                @foreach ($policies as $policy)
                    @unless ($loop->first)
                        <span aria-hidden="true" class="text-slate-600">|</span>
                    @endunless
                    <a href="{{ $policy->url() }}" class="hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-400">
                        {{ $policy->defaultTitle() }}
                    </a>
                @endforeach
            </nav>
        </div>
    </div>
</footer>

{{-- The single public popup. Rendered from the footer because every public shell
     includes it, and it stays out of the signed-in workspaces. --}}
<livewire:livewire.announcement-popup />
