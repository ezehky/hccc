{{-- Saint cards for the week, month and search views. Included by ⚡resource
     with $entries, a collection of published liturgical days naming a saint. --}}
@if ($entries->isEmpty())
    @include('pages.site.mass.partials._liturgy-missing')
@else
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($entries as $entry)
            <a wire:key="saint-{{ $entry->id }}" href="{{ route('mass.saints', ['date' => $entry->liturgical_date->toDateString()]) }}" class="group flex gap-4 rounded-xl border border-slate-200/70 bg-white p-4 shadow-[0_2px_14px_rgba(19,41,74,0.06)] transition-shadow hover:shadow-md">
                @if ($entry->saint_image)
                    <img src="{{ $entry->saint_image }}" alt="{{ $entry->saint_name ?? $entry->title }}" loading="lazy" class="h-20 w-16 shrink-0 rounded-md object-cover">
                @else
                    <span class="grid h-20 w-16 shrink-0 place-items-center rounded-md bg-lime-50 text-lime-500"><flux:icon.sparkles class="size-6" /></span>
                @endif
                <span class="min-w-0">
                    <span class="block text-xs text-slate-500">{{ $entry->liturgical_date->format('j F') }}</span>
                    <span class="block font-heading text-lg leading-snug font-semibold text-navy-900 group-hover:text-lime-700">{{ $entry->saint_name }}</span>
                    @unless ($entry->day_rank->isWeekday())
                        <x-parish.status :enum="$entry->day_rank" class="mt-1" />
                    @endunless
                </span>
            </a>
        @endforeach
    </div>
@endif
