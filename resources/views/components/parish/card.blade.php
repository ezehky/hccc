{{--
    A content card for events, notices, projects, societies and news.

        <x-parish.card :href="route('events.show', $event)" :image="$event->imageUrl()" eyebrow="12 Oct" title="Parish picnic">Short summary</x-parish.card>
--}}
@props([
    'title',
    'href' => null,
    'image' => null,
    // What the image shows. Falls back to the title, which is what a card's
    // picture nearly always is of.
    'alt' => null,
    'eyebrow' => null,
    'badge' => null,
    // True for a card that leaves the site, which opens in a new tab.
    'external' => false,
    // An icon shown in a plain cover when there is no image, so a grid where
    // only some cards have pictures keeps one shape. Null leaves no cover.
    'placeholder' => null,
])

<article {{ $attributes->class('group relative flex flex-col overflow-hidden rounded-xl border border-slate-200/70 bg-white shadow-[0_2px_14px_color-mix(in_oklab,var(--color-navy-900)_6%,transparent)] transition-shadow duration-200 hover:shadow-[0_8px_28px_color-mix(in_oklab,var(--color-navy-900)_12%,transparent)] dark:border-white/10 dark:bg-navy-900') }}>
    @if ($image)
        <div class="aspect-video overflow-hidden bg-slate-100 dark:bg-navy-800">
            <img src="{{ $image }}" alt="{{ $alt ?? $title }}" loading="lazy" class="h-full w-full object-cover transition-transform duration-300 ease-out-strong group-hover:scale-[1.03]">
        </div>
    @elseif ($placeholder)
        <div class="grid aspect-video place-items-center bg-gradient-to-br from-navy-900 to-navy-800 text-white/40" aria-hidden="true">
            <flux:icon :icon="$placeholder" class="size-10" />
        </div>
    @endif
    <div class="flex flex-1 flex-col gap-2 p-5">
        <div class="flex items-center justify-between gap-2">
            @if ($eyebrow)
                <p class="text-xs font-semibold tracking-wider text-brand-600 uppercase dark:text-brand-300">{{ $eyebrow }}</p>
            @endif
            {{ $badge }}
        </div>
        <h3 class="font-heading text-xl leading-snug font-semibold text-navy-900 dark:text-white">
            @if ($href)
                {{-- Stretched over the whole card, so anywhere on it opens the
                     page while a screen reader still hears one link, named by the title. --}}
                <a href="{{ $href }}" @if ($external) target="_blank" rel="noopener" @endif class="transition-colors after:absolute after:inset-0 after:rounded-xl after:content-[''] group-hover:text-brand-600 focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-brand-500">{{ $title }}</a>
            @else
                {{ $title }}
            @endif
        </h3>
        @if ($slot->isNotEmpty())
            <div class="text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $slot }}</div>
        @endif
        @if ($href)
            <span class="mt-auto flex justify-end pt-2" aria-hidden="true">
                <span class="grid h-7 w-7 place-items-center rounded-full border border-slate-200 text-navy-900 transition-colors group-hover:border-brand-500 group-hover:bg-brand-500 group-hover:text-white dark:border-white/15 dark:text-white">
                    <flux:icon.arrow-right variant="micro" class="size-3.5" />
                </span>
            </span>
        @endif
    </div>
</article>
