{{--
    The "Watch live" link for an event, an activity or the parish's own channel.
    Opens the stream in a new tab; the pulsing dot stops when motion is off.

        <x-parish.watch-live :url="$event->live_url" />
        <x-parish.watch-live :url="$url" :label="__('Watch live on YouTube')" size="sm" />
--}}
@props([
    'url' => null,
    'label' => null,
    'size' => 'md',
])

@if (filled($url))
    <a
        href="{{ $url }}"
        target="_blank"
        rel="noopener"
        {{ $attributes->class([
            'inline-flex w-fit items-center gap-2 rounded-full bg-red-600 font-semibold text-white shadow-sm transition hover:bg-red-700 active:scale-[0.98]',
            'px-5 py-2.5 text-sm' => $size === 'md',
            'px-3 py-1 text-xs' => $size === 'sm',
        ]) }}
    >
        <span class="relative flex size-2.5" aria-hidden="true">
            <span class="live-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span>
            <span class="relative inline-flex size-2.5 rounded-full bg-white"></span>
        </span>
        {{ $label ?? __('Watch live') }}
        <span class="sr-only">({{ __('opens in a new tab') }})</span>
    </a>
@endif
