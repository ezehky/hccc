<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Parish history')" :crumbs="[__('Parish') => route('about')]">
        {{ __('Milestones in the life of the parish, dated as precisely as the record allows.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6">
        @if ($decades)
            <nav class="mb-8 flex flex-wrap gap-2" aria-label="{{ __('Filter by decade') }}">
                <flux:button size="sm" :variant="$decade ? 'ghost' : 'primary'" :href="route('about.history')">{{ __('All years') }}</flux:button>
                @foreach ($decades as $item)
                    <flux:button size="sm" :variant="(string) $item === $decade ? 'primary' : 'ghost'" :href="route('about.history', ['decade' => $item])">{{ $item }}s</flux:button>
                @endforeach
            </nav>
        @endif

        @if ($milestones->isEmpty())
            <x-parish.empty icon="clock" :title="__('No milestones have been published yet')">{{ __('The parish history is published only once each fact has been verified.') }}</x-parish.empty>
        @else
            <ol class="relative space-y-8 border-s-2 border-brand-200 ps-6 dark:border-brand-500/30">
                @foreach ($milestones as $milestone)
                    <li class="relative">
                        <span class="absolute -start-[31px] top-1.5 h-3 w-3 rounded-full bg-brand-600 ring-4 ring-parchment dark:ring-slate-950"></span>
                        <p class="text-sm font-semibold text-brand-700 dark:text-brand-300">{{ $milestone->dateLabel() }}</p>
                        <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ $milestone->title }}</h2>
                        @if ($milestone->image)
                            <img src="{{ $milestone->imageUrl() }}" alt="{{ $milestone->title }}" loading="lazy" class="mt-3 max-h-80 rounded-xl object-cover">
                        @endif
                        @if ($milestone->body)
                            <div class="rich-prose mt-2 text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">{!! $milestone->body !!}</div>
                        @endif
                        @if ($milestone->image_folder_id)
                            <a href="{{ route('gallery.show', $milestone->image_folder_id) }}" class="mt-2 inline-block text-sm font-medium text-brand-700 dark:text-brand-300">{{ __('View photographs') }} &rarr;</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</div>
</x-layouts.site>
