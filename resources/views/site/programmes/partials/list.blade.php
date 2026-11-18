{{-- One section's programmes: title, when, where, and a join link. --}}
@php($showChurch ??= true)

<ul class="divide-y divide-slate-100">
    @foreach ($programmes as $programme)
        <li class="flex flex-col gap-1 py-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
            <div class="min-w-0">
                <p class="font-semibold text-ink">
                    {{ $programme->title }}
                    @if ($programme->audience)<span class="font-normal text-slate-500">· {{ $programme->audience }}</span>@endif
                </p>
                <p class="text-sm text-slate-600">
                    {{ $programme->scheduleLabel() }}@if ($programme->timeLabel()) · <span class="tabular-nums">{{ $programme->timeLabel() }}</span>@endif
                </p>
                @if ($showChurch ? $programme->placeLabel() : $programme->venue)
                    <p class="flex items-center gap-1 text-sm text-slate-500">
                        <flux:icon.map-pin variant="micro" class="shrink-0" /> {{ $showChurch ? $programme->placeLabel() : $programme->venue }}
                    </p>
                @endif
                @if ($programme->note)
                    <p class="text-sm text-slate-500">{{ $programme->note }}</p>
                @endif
            </div>
            @if ($programme->online_url)
                <flux:button size="sm" :href="$programme->online_url" target="_blank" rel="noopener" icon="video-camera" class="shrink-0">{{ __('Join online') }}</flux:button>
            @endif
        </li>
    @endforeach
</ul>
