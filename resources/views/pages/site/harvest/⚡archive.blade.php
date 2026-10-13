<?php

use App\Models\HarvestYear;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('parish-life', 'harvest-archive');
    }

    #[Computed]
    public function years(): Collection
    {
        return HarvestYear::query()->active()->orderByDesc('year')->get();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Harvest & Bazaar')" :title="__('Previous harvests')" :crumbs="[__('Harvest') => route('harvest')]" />

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        @if ($this->years->isEmpty())
            <x-parish.empty icon="sparkles" :title="__('No harvest years have been published yet')" />
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->years as $year)
                    <x-parish.card :href="route('harvest.year', $year->year)" :image="$year->image ? $year->imageUrl() : null" :title="__('Harvest :year', ['year' => $year->year])" :eyebrow="$year->harvest_stage->label()">
                        {{ $year->theme }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
