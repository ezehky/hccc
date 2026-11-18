@php($rankLink = route('about.clergy', $person->clergy_rank->isPriest() ? [] : ['rank' => $person->clergy_rank->value]))
@php($listLabel = __($person->clergy_group->isCurrent() ? $person->clergy_rank->pluralLabel() : $person->clergy_rank->pastLabel()))
<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="$listLabel" :title="$person->displayName()" :crumbs="[__('Parish') => route('about'), __('Clergy') => route('about.clergy'), __($person->clergy_rank->pluralLabel()) => $rankLink]" />

    <div class="mx-auto w-full max-w-5xl px-4 pb-12 sm:px-6">
        <article class="grid gap-8 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 md:grid-cols-[14rem_1fr] dark:border-white/10 dark:bg-slate-900">
            <img src="{{ $person->photoUrl() ?? $person->imageUrl() }}" alt="{{ $person->personName() }}" class="aspect-[3/4] w-full max-w-56 rounded-xl object-cover">
            <div class="min-w-0">
                @if ($person->position)
                    <p class="text-base font-medium text-slate-700 dark:text-slate-200">{{ $person->position }}</p>
                @endif
                @if ($person->tenure())
                    <p class="mt-1 text-sm font-medium text-brand-700 dark:text-brand-300">{{ $person->tenure() }}</p>
                @endif
                @if (filled($person->bio))
                    {{-- Sanitised on save, like every rich-text body. --}}
                    <div class="rich-prose mt-5 text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">{!! $person->bio !!}</div>
                @endif
            </div>
        </article>

        {{-- The neighbours in the same group, in the order the parish set. --}}
        <nav aria-label="{{ $listLabel }}" class="mt-8 flex items-center justify-between gap-4 border-t border-slate-200 pt-6 dark:border-white/10">
            @if ($previous)
                <a href="{{ route('about.clergy.show', $previous) }}" class="inline-flex items-center gap-2 text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">
                    <flux:icon.arrow-left variant="micro" /> {{ $previous->displayName() }}
                </a>
            @else
                <a href="{{ $rankLink }}" class="inline-flex items-center gap-2 text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">
                    <flux:icon.arrow-left variant="micro" /> {{ __('All :rank', ['rank' => strtolower(__($person->clergy_rank->pluralLabel()))]) }}
                </a>
            @endif
            @if ($next)
                <a href="{{ route('about.clergy.show', $next) }}" class="inline-flex items-center gap-2 text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">
                    {{ $next->displayName() }} <flux:icon.arrow-right variant="micro" />
                </a>
            @endif
        </nav>
    </div>
</div>
</x-layouts.site>
