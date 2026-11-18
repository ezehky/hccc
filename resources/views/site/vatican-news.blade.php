<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Media')" :title="__('Vatican News')">
        {{ __('The latest from the Holy See and the Church around the world.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($stories->isEmpty())
            <x-parish.empty icon="newspaper" :title="__('Vatican News is unavailable right now')">
                {{ __('Please check back later.') }}
            </x-parish.empty>
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($stories as $story)
                    <x-parish.card external :href="$story['link']" :image="$story['image']" :title="$story['title']" :eyebrow="$story['published_at'] ? kDatetimeConverter($story['published_at'], format: 'j M Y') : __('Vatican News')">
                        {{ $story['summary'] }}
                    </x-parish.card>
                @endforeach
            </div>

            <p class="mt-8 text-center text-sm text-slate-500 dark:text-slate-400">
                {{ __('Stories from') }}
                <a href="https://www.vaticannews.va/en.html" target="_blank" rel="noopener" class="font-medium text-brand-600 hover:underline dark:text-brand-300">vaticannews.va</a>
            </p>
        @endif
    </div>
</div>
</x-layouts.site>
