<x-layouts.site>
<div x-data="{ open: null }" @keydown.escape.window="open = null">
    <x-parish.page-intro :eyebrow="$post->held_on->format('l, j F Y').($post->subject ? ' · '.$post->subject : '')" :title="$post->title" :crumbs="[__('Activities') => route('activities')]" />

    <div class="mx-auto w-full max-w-7xl space-y-10 px-4 pb-12 sm:px-6">
        <x-parish.watch-live :url="$post->live_url" />

        @if (filled($post->description))
            {{-- Sanitised on save by BlogService::sanitize(). --}}
            <div class="rich-prose max-w-3xl text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">{!! $post->description !!}</div>
        @endif

        @if ($videos->isNotEmpty())
            <section aria-labelledby="videos-heading">
                <h2 id="videos-heading" class="font-heading text-2xl font-semibold text-navy-900 dark:text-white">{{ __('Videos') }}</h2>
                <div class="mt-4 grid gap-6 md:grid-cols-2">
                    @foreach ($videos as $video)
                        <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-white/10 dark:bg-slate-900">
                            {{-- Click to load: no third-party player is fetched until asked for. --}}
                            <div x-data="{ play: false }" class="aspect-video bg-slate-900">
                                <template x-if="play">
                                    <iframe src="{{ $video->embedUrl() }}" title="{{ $video->title }}" class="h-full w-full" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                                </template>
                                <button x-show="! play" type="button" @click="play = true" class="relative block h-full w-full" aria-label="{{ __('Play :title', ['title' => $video->title]) }}">
                                    @if ($video->thumbnailUrl())
                                        <img src="{{ $video->thumbnailUrl() }}" alt="{{ $video->title }}" loading="lazy" class="h-full w-full object-cover opacity-80">
                                    @endif
                                    <span class="absolute inset-0 grid place-items-center"><flux:icon.play-circle class="h-14 w-14 text-white" /></span>
                                </button>
                            </div>
                            <div class="p-4">
                                <h3 class="font-heading font-bold text-ink dark:text-white">{{ $video->title }}</h3>
                                @if ($video->description)<p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ str($video->description)->limit(160) }}</p>@endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($photos->isNotEmpty())
            <section aria-labelledby="photos-heading">
                <h2 id="photos-heading" class="font-heading text-2xl font-semibold text-navy-900 dark:text-white">{{ trans_choice(':count photo|:count photos', $photos->count()) }}</h2>
                <ul class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($photos as $photo)
                        <li>
                            <button type="button" class="block w-full overflow-hidden rounded-xl focus-visible:outline-2 focus-visible:outline-brand-600" @click="open = @js($photo->url())" aria-label="{{ __('Enlarge photo') }}{{ $photo->alt_text ? ': '.$photo->alt_text : '' }}">
                                <img src="{{ $photo->url() }}" alt="{{ $photo->alt_text ?: $post->title }}" loading="lazy" class="aspect-square w-full object-cover">
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($photos->isEmpty() && $videos->isEmpty())
            <x-parish.empty icon="photo" :title="__('Photos and videos for this activity are on their way')" />
        @endif
    </div>

    <div x-cloak x-show="open" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/90 p-4" role="dialog" aria-modal="true" @click="open = null">
        <img :src="open" alt="{{ __('Enlarged photo') }}" class="max-h-[90vh] max-w-full rounded-xl">
        <button type="button" class="absolute top-4 right-4 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" @click="open = null" aria-label="{{ __('Close') }}">
            <flux:icon.x-mark />
        </button>
    </div>
</div>
</x-layouts.site>
