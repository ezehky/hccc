<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="$category->label()" :title="$teaching->title" :image="$teaching->image ? $teaching->imageUrl() : null" :alt="$teaching->title" :crumbs="[__('Sacraments') => route('sacraments'), __('Learn the faith') => route('teachings')]">
        {{ $teaching->summary }}
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-[1fr_18rem]">
        <article class="space-y-8">
            <div class="rich-prose text-[16px] leading-relaxed">{!! $teaching->content !!}</div>

            @if ($previous || $next)
                <nav class="flex flex-col gap-3 border-t border-slate-200 pt-6 sm:flex-row sm:justify-between dark:border-white/10" aria-label="{{ __('More in this section') }}">
                    @if ($previous)
                        <flux:button :href="route('teachings.show', $previous)" variant="ghost" icon="arrow-left">{{ $previous->title }}</flux:button>
                    @else
                        <span></span>
                    @endif
                    @if ($next)
                        <flux:button :href="route('teachings.show', $next)" variant="ghost" icon:trailing="arrow-right">{{ $next->title }}</flux:button>
                    @endif
                </nav>
            @endif
        </article>

        @if ($section->count() > 1)
            <aside class="space-y-3 lg:sticky lg:top-28 lg:self-start">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ $category->label() }}</h2>
                <ul class="max-h-[60vh] space-y-1 overflow-y-auto">
                    @foreach ($section as $item)
                        <li>
                            <a href="{{ route('teachings.show', $item) }}" @class([
                                'block rounded-lg px-3 py-2 text-sm',
                                'bg-brand-50 font-semibold text-brand-800 dark:bg-brand-500/10 dark:text-brand-200' => $item->id === $teaching->id,
                                'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-white/5' => $item->id !== $teaching->id,
                            ])>{{ $item->title }}</a>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('teachings') }}" class="block px-3 pt-2 text-sm font-medium text-brand-700 dark:text-brand-300">{{ __('All teachings') }} &rarr;</a>
            </aside>
        @endif
    </div>
</div>
</x-layouts.site>
