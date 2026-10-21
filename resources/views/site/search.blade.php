<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Help')" :title="__('Search')" />

    <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
        <form method="GET" action="{{ route('search') }}" role="search">
            <flux:input name="q" :value="$q" icon="magnifying-glass" :placeholder="__('e.g. baptism, harvest, choir')" :aria-label="__('Search')" autofocus />
        </form>

        <div class="mt-8 space-y-8" aria-live="polite">
            @if (mb_strlen(trim($q)) < 2)
                <p class="text-sm text-slate-500">{{ __('Type at least two letters.') }}</p>
            @elseif (! $results)
                <x-parish.empty icon="magnifying-glass" :title="__('Nothing found for “:term”', ['term' => $q])" />
            @else
                @foreach ($results as $heading => $items)
                    <section>
                        <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ $heading }}</h2>
                        <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-slate-900">
                            @foreach ($items as $item)
                                <li><a href="{{ $item['url'] }}" class="block px-4 py-3 hover:bg-slate-50 dark:hover:bg-white/5"><span class="font-medium text-ink dark:text-white">{{ $item['title'] }}</span>@if ($item['excerpt'])<span class="block text-sm text-slate-500">{{ str($item['excerpt'])->limit(120) }}</span>@endif</a></li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            @endif
        </div>
    </div>
</div>
</x-layouts.site>
