<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Media')" :title="__('Activities')">
        {{ __('Photos and videos from Mass, worship, retreats and parish life.') }}

        @if ($livestreams->isNotEmpty())
            <x-slot:actions>
                <div class="flex flex-wrap gap-2">
                    @foreach ($livestreams as $stream)
                        <flux:button :href="$stream['url']" target="_blank" rel="noopener" variant="primary" icon="play">{{ $stream['label'] ?: __('Parish livestream') }}</flux:button>
                    @endforeach
                </div>
            </x-slot:actions>
        @endif
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 pb-12 sm:px-6">
        {{-- Filters are plain links, so a filtered list can be shared. --}}
        <nav aria-label="{{ __('Filter activities') }}" class="mb-6 flex flex-wrap gap-2">
            @php($chip = fn (bool $on) => 'rounded-full border px-4 py-1.5 text-sm font-medium transition-colors '.($on ? 'border-navy-900 bg-navy-900 text-white' : 'border-slate-200 bg-white text-navy-900 hover:border-brand-400 dark:border-white/10 dark:bg-slate-900 dark:text-white'))
            <a href="{{ route('activities') }}" @class([$chip(! $subject && ! $videosOnly)]) @if (! $subject && ! $videosOnly) aria-current="page" @endif>{{ __('All') }}</a>
            <a href="{{ route('activities', ['show' => 'videos']) }}" @class([$chip($videosOnly && ! $subject)]) @if ($videosOnly && ! $subject) aria-current="page" @endif>{{ __('With videos') }}</a>
            @foreach ($subjects as $option)
                <a href="{{ route('activities', ['subject' => $option]) }}" @class([$chip($subject === $option)]) @if ($subject === $option) aria-current="page" @endif>{{ $option }}</a>
            @endforeach
        </nav>

        @if ($posts->isEmpty())
            <x-parish.empty icon="photo" :title="$subject || $videosOnly ? __('Nothing matches this filter yet') : __('No activities have been published yet')" />
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    <x-parish.card
                        :href="route('activities.show', $post)"
                        :image="$covers[$post->id] ?? null"
                        placeholder="photo"
                        :title="$post->title"
                        :eyebrow="$post->held_on->format('j M Y').($post->subject ? ' · '.$post->subject : '')"
                    />
                @endforeach
            </div>
            <div class="mt-8">{{ $posts->links() }}</div>
        @endif
    </div>
</div>
</x-layouts.site>
