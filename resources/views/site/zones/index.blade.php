<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Zones')">
        {{ __('Every parishioner of :parish belongs to a zone near home, with its own leaders, meetings and news.', ['parish' => data_get($_configs, 'name')]) }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($zones->isEmpty())
            <x-parish.empty icon="map-pin" :title="__('The zone directory is being prepared')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($zones as $zone)
                    <x-parish.card
                        :href="route('zones.show', $zone)"
                        :image="$zone->image ? $zone->imageUrl() : null"
                        :title="$zone->name"
                        :eyebrow="$zone->zone?->display_name ? $zone->zone->name : __('Zone')"
                    >
                        {{ $zone->summary }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
</x-layouts.site>
