@php($hasBio = filled($person->bio))
<article wire:key="clergy-{{ $person->id }}" class="relative flex gap-5 rounded-2xl border border-slate-200 bg-white p-5 transition-colors dark:border-white/10 dark:bg-slate-900 {{ $hasBio ? 'hover:border-brand-400' : '' }}">
    <img src="{{ $person->photoUrl() ?? $person->imageUrl() }}" alt="{{ $person->personName() }}" loading="lazy" class="h-24 w-24 shrink-0 rounded-xl object-cover">
    <div class="min-w-0">
        <h3 class="font-heading text-lg font-bold text-ink dark:text-white">
            @if ($hasBio)
                {{-- The whole card is the link; the stretched ::after covers it. --}}
                <a href="{{ route('about.clergy.show', $person) }}" class="after:absolute after:inset-0 after:rounded-2xl focus-visible:outline-2 focus-visible:outline-brand-500">{{ $person->displayName() }}</a>
            @else
                {{ $person->displayName() }}
            @endif
        </h3>
        @if ($person->position)
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ $person->position }}</p>
        @endif
        @if ($person->tenure())
            <p class="mt-1 text-xs font-medium text-brand-700 dark:text-brand-300">{{ $person->tenure() }}</p>
        @endif
        @if ($hasBio)
            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ str(strip_tags($person->bio))->squish()->limit(140) }}</p>
            <p class="mt-2 text-sm font-medium text-brand-700 dark:text-brand-300">{{ __('Read bio') }} &rarr;</p>
        @endif
    </div>
</article>
