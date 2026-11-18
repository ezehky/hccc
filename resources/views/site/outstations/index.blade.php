<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Parish')" :title="__('Outstations')" :crumbs="[__('Parish') => route('about')]">
        {{ __('The churches and chapels the parish serves.') }}
        <x-slot:actions>
            <flux:button :href="route('mass.times')" variant="primary" icon="clock">{{ __('Mass times') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 pb-12 sm:px-6">
        @if ($outstations->isEmpty())
            <x-parish.empty icon="building-library" :title="__('No outstations have been published yet')" />
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($outstations as $outstation)
                    <x-parish.card
                        :href="route('outstations.show', $outstation)"
                        :image="$outstation->image ? $outstation->imageUrl() : null"
                        :title="$outstation->name"
                        :eyebrow="$outstation->address"
                        placeholder="building-library"
                    >{{ $outstation->in_charge }}</x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
</x-layouts.site>
