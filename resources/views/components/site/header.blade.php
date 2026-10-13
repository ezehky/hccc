{{-- The public header: wordmark, the nine grouped sections, search, Book a Mass
     and the account link. Groups open as dropdowns on a desktop and collapse into one
     drawer on a phone, so nine labels never overflow a single row.

     The tree comes from kPageNavigationLinks('site.header') — the one place a
     public section is declared — so the drawer and the bar cannot disagree. --}}
@php($sections = kPageNavigationLinks('site.header', strict: false))

@php($here = url()->current())

<header
    x-data="{ drawer: false }"
    @keydown.escape.window="drawer = false"
    class="sticky top-0 z-40 border-b border-slate-200/70 bg-white/95 shadow-[0_1px_12px_rgba(19,41,74,0.06)] backdrop-blur supports-backdrop-filter:bg-white/85 dark:border-white/10 dark:bg-navy-950/90"
>
    <div class="mx-auto flex w-full max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <a href="{{ route('home') }}" wire:navigate class="flex min-w-0 items-center gap-3 rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-lime-500">
            @if (filled($_configs['logo'] ?? null))
                <img src="{{ $_configs['logo'] }}" alt="" class="h-12 w-12 shrink-0 object-contain">
            @else
                {{-- No approved logo has been supplied. A plain cross mark, never an
                     invented parish seal. --}}
                <span class="grid h-12 w-12 shrink-0 place-items-center text-navy-900 dark:text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-10 w-10" fill="currentColor"><path d="M10.5 1.5h3v6h6v3h-6v12h-3v-12h-6v-3h6z"/></svg>
                </span>
            @endif
            <span class="min-w-0 leading-none">
                <span class="block max-w-44 text-[15px] leading-[1.1] font-extrabold tracking-tight text-navy-900 uppercase sm:text-base dark:text-white">{{ $_configs['name'] }}</span>
                <span class="mt-1 block truncate text-[10px] font-medium tracking-[0.18em] text-slate-500 uppercase dark:text-slate-400">{{ data_get($_configs, 'parish.tagline') ?: 'Gwarinpa, Abuja' }}</span>
            </span>
        </a>

        <nav aria-label="Main" class="hidden items-center gap-0.5 xl:flex">
            @foreach ($sections as $key => $section)
                @php($active = $here === ($section['link'] ?? null) || collect($section['children'] ?? [])->contains(fn ($child) => str_starts_with($here, $child['link'])))
                @if (! empty($section['children']))
                    <flux:dropdown position="bottom" align="start">
                        <button
                            type="button"
                            @class([
                                'flex items-center gap-1 rounded-md px-2.5 py-2 text-[13px] font-medium transition-colors focus-visible:outline-2 focus-visible:outline-lime-500',
                                'text-lime-600 dark:text-lime-300' => $active,
                                'text-navy-900 hover:text-lime-600 dark:text-slate-200 dark:hover:text-lime-300' => ! $active,
                            ])
                        >
                            {{ __($section['label']) }}
                            <flux:icon.chevron-down variant="micro" class="opacity-60" />
                        </button>

                        <flux:navmenu>
                            @foreach ($section['children'] as $child)
                                <flux:navmenu.item :href="$child['link']" wire:navigate>{{ __($child['label']) }}</flux:navmenu.item>
                            @endforeach
                        </flux:navmenu>
                    </flux:dropdown>
                @else
                    <a
                        href="{{ $section['link'] }}"
                        wire:navigate
                        @class([
                            'rounded-md px-2.5 py-1.5 text-[13px] font-medium transition-colors focus-visible:outline-2 focus-visible:outline-lime-500',
                            'bg-lime-500 text-white shadow-sm' => $active,
                            'text-navy-900 hover:text-lime-600 dark:text-slate-200 dark:hover:text-lime-300' => ! $active,
                        ])
                    >
                        {{ __($section['label']) }}
                    </a>
                @endif
            @endforeach
        </nav>

        <div class="flex shrink-0 items-center gap-2">
            <a href="{{ route('search') }}" wire:navigate aria-label="{{ __('Search') }}" class="hidden h-10 w-10 place-items-center rounded-full border border-slate-200 text-navy-900 transition-colors hover:border-lime-400 hover:text-lime-600 focus-visible:outline-2 focus-visible:outline-lime-500 sm:grid dark:border-white/15 dark:text-white">
                <flux:icon.magnifying-glass class="size-[18px]" />
            </a>

            <a href="{{ route('mass.book') }}" wire:navigate class="hidden items-center gap-2 rounded-lg bg-gradient-to-b from-lime-400 to-lime-500 px-4 py-2.5 text-sm font-semibold text-white shadow-[0_4px_14px_rgba(209,149,38,0.35)] transition hover:from-lime-500 hover:to-lime-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-500 active:scale-[0.98] sm:inline-flex">
                <flux:icon.calendar-days class="size-[18px]" />
                {{ __('Book a Mass') }}
            </a>

            @auth
                <flux:button
                    :href="auth()->user()->user_type->dashboardRoute()"
                    variant="ghost"
                    size="sm"
                    icon="user-circle"
                    wire:navigate
                    class="hidden md:inline-flex"
                    aria-label="{{ __('My account') }}"
                />
            @else
                <flux:button :href="route('login')" variant="ghost" size="sm" wire:navigate class="hidden md:inline-flex">{{ __('Sign in') }}</flux:button>
            @endauth

            <flux:button
                variant="ghost"
                size="sm"
                icon="bars-3"
                class="xl:hidden"
                x-on:click="drawer = true"
                aria-label="{{ __('Open menu') }}"
            />
        </div>
    </div>

    {{-- The phone and tablet drawer. Every group expanded inline: on a small screen
         a second tap to open a submenu is a second chance to miss it. --}}
    <div x-cloak x-show="drawer" class="fixed inset-0 z-50 xl:hidden" role="dialog" aria-modal="true" aria-label="{{ __('Menu') }}">
        <div x-show="drawer" x-transition.opacity class="absolute inset-0 bg-slate-950/50" @click="drawer = false"></div>

        <div
            x-show="drawer"
            x-transition:enter="transition duration-200 ease-drawer"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition duration-150 ease-out-strong"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
            class="absolute inset-y-0 right-0 flex w-full max-w-sm flex-col overflow-y-auto bg-white shadow-2xl dark:bg-navy-950"
        >
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-white/10">
                <span class="font-heading text-base font-bold text-ink dark:text-white">{{ __('Menu') }}</span>
                <flux:button variant="ghost" size="sm" icon="x-mark" x-on:click="drawer = false" aria-label="{{ __('Close menu') }}" />
            </div>

            <nav aria-label="Main" class="flex-1 space-y-1 px-4 py-4">
                @foreach ($sections as $section)
                    @if (! empty($section['children']))
                        <div class="pt-3">
                            <p class="px-2 pb-1 text-xs font-semibold tracking-wider text-lime-700 uppercase dark:text-lime-300">{{ __($section['label']) }}</p>
                            @foreach ($section['children'] as $child)
                                <a href="{{ $child['link'] }}" wire:navigate class="block rounded-md px-2 py-2.5 text-[15px] text-slate-700 hover:bg-slate-900/5 dark:text-slate-200 dark:hover:bg-white/10">{{ __($child['label']) }}</a>
                            @endforeach
                        </div>
                    @else
                        <a href="{{ $section['link'] }}" wire:navigate class="block rounded-md px-2 py-2.5 text-[15px] font-medium text-slate-800 hover:bg-slate-900/5 dark:text-white dark:hover:bg-white/10">{{ __($section['label']) }}</a>
                    @endif
                @endforeach
            </nav>

            <div class="space-y-2 border-t border-slate-200 p-4 dark:border-white/10">
                <flux:button :href="route('mass.book')" variant="primary" icon="book-open" class="w-full" wire:navigate>{{ __('Book a Mass') }}</flux:button>
                @auth
                    <flux:button :href="auth()->user()->user_type->dashboardRoute()" icon="user-circle" class="w-full" wire:navigate>{{ __('My account') }}</flux:button>
                @else
                    <flux:button :href="route('login')" class="w-full" wire:navigate>{{ __('Sign in') }}</flux:button>
                @endauth
                <div class="flex justify-center pt-1">
                    <flux:switch x-data x-model="$flux.dark" label="{{ __('Dark mode') }}" />
                </div>
            </div>
        </div>
    </div>
</header>
