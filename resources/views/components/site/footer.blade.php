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
                <a href="{{ route('about') }}" class="hover:text-lime-300">{{ __('About Us') }}</a>
                <a href="{{ route('blog.index') }}" class="hover:text-lime-300">{{ __('News') }}</a>
                <a href="{{ route('activities') }}" class="hover:text-lime-300">{{ __('Activities') }}</a>
                <a href="{{ route('calendar') }}" class="hover:text-lime-300">{{ __('Parish Calendar') }}</a>
                <a href="{{ route('sacraments') }}" class="hover:text-lime-300">{{ __('Sacraments') }}</a>
                <a href="{{ route('projects') }}" class="hover:text-lime-300">{{ __('Projects & Support') }}</a>
                <a href="{{ route('mass') }}" class="hover:text-lime-300">{{ __('Mass & Liturgy') }}</a>
                <a href="{{ route('notices') }}" class="hover:text-lime-300">{{ __('Announcements') }}</a>
                <a href="{{ route('societies') }}" class="hover:text-lime-300">{{ __('Societies') }}</a>
                <a href="{{ route('faq') }}" class="hover:text-lime-300">{{ __('FAQs') }}</a>
            </div>
        </div>

        <div class="lg:px-8">
            <p class="font-heading text-lg font-semibold text-white">{{ __('Take part') }}</p>
            <div class="mt-4 space-y-2.5 text-sm">
                <a href="{{ route('give') }}" class="block hover:text-lime-300">{{ __('Give') }}</a>
                <a href="{{ route('harvest') }}" class="block hover:text-lime-300">{{ __('Harvest & Bazaar') }}</a>
                <a href="{{ route('mass.book') }}" class="block hover:text-lime-300">{{ __('Book a Mass') }}</a>
            </div>
        </div>

        <div class="lg:ps-8">
            <p class="font-heading text-lg font-semibold text-white">{{ __('Get in Touch') }}</p>
            <ul class="mt-4 space-y-3 text-sm">
                @if (filled($_configs['address'] ?? null))
                    <li class="flex gap-3"><flux:icon.map-pin class="mt-0.5 size-4 shrink-0 text-lime-400" /><address class="whitespace-pre-line not-italic">{{ $_configs['address'] }}</address></li>
                @endif
                @if (filled($_configs['phone'] ?? null))
                    <li class="flex gap-3"><flux:icon.phone class="mt-0.5 size-4 shrink-0 text-lime-400" /><a href="tel:{{ $_configs['phone'] }}" class="hover:text-lime-300">{{ $_configs['phone'] }}</a></li>
                @endif
                @if (filled($_configs['email'] ?? null))
                    <li class="flex gap-3"><flux:icon.envelope class="mt-0.5 size-4 shrink-0 text-lime-400" /><a href="mailto:{{ $_configs['email'] }}" class="break-all hover:text-lime-300">{{ $_configs['email'] }}</a></li>
                @endif
                <li class="flex gap-3"><flux:icon.chat-bubble-left-right class="mt-0.5 size-4 shrink-0 text-lime-400" /><a href="{{ route('contact') }}" class="hover:text-lime-300">{{ __('All contact details') }}</a></li>
            </ul>

            @if ($socials->isNotEmpty())
                <p class="mt-8 font-heading text-lg font-semibold text-white">{{ __('Follow Us') }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    @foreach ($socials as $social)
                        @php($label = $social['handle']->label())
                        @php($icon = 'images/socials/'.$social['handle']->icon().'-white.png')
                        <a href="{{ $social['url'] }}" rel="noopener" target="_blank" aria-label="{{ $label }}" class="grid h-9 w-9 place-items-center rounded-full bg-white/10 transition-colors hover:bg-lime-500">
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
                    <a href="https://hellomoint.com" rel="noopener" target="_blank" class="text-slate-300 hover:text-lime-300">Moint Solution</a></span>
            </p>

            <nav aria-label="Legal" class="flex flex-wrap items-center gap-x-3 gap-y-2">
                @foreach ($policies as $policy)
                    @unless ($loop->first)
                        <span aria-hidden="true" class="text-slate-600">|</span>
                    @endunless
                    <a href="{{ $policy->url() }}" class="hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-400">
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
