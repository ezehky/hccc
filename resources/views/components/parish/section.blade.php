{{--
    A titled band of a public page, with an optional gold icon and "see all" link.

        <x-parish.section title="Upcoming events" icon="calendar-days" :link="route('events')" link-label="All events">…</x-parish.section>
--}}
@props([
    'title',
    'eyebrow' => null,
    'icon' => null,
    'link' => null,
    'linkLabel' => null,
])

<section {{ $attributes->class('mx-auto w-full max-w-7xl px-4 sm:px-6') }}>
    <div class="mb-5 flex items-end justify-between gap-4">
        <div class="flex items-center gap-3">
            @if ($icon)
                <flux:icon :icon="$icon" class="size-7 shrink-0 text-lime-500" />
            @endif
            <div>
                @if ($eyebrow)
                    <p class="text-xs font-semibold tracking-[0.16em] text-lime-600 uppercase dark:text-lime-300">{{ $eyebrow }}</p>
                @endif
                <h2 class="font-heading text-2xl font-semibold text-navy-900 sm:text-[1.75rem] dark:text-white">{{ $title }}</h2>
            </div>
        </div>
        @if ($link)
            <a href="{{ $link }}" wire:navigate class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-1.5 text-xs font-semibold text-navy-900 shadow-sm transition-colors hover:border-lime-400 hover:text-lime-600 dark:border-white/15 dark:bg-transparent dark:text-white">
                {{ $linkLabel ?? __('View All') }}
                <flux:icon.arrow-right variant="micro" class="size-3.5" />
            </a>
        @endif
    </div>

    {{ $slot }}
</section>
