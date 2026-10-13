<?php

use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('parish-life', 'vacancies');
    }

    #[Computed]
    public function vacancies(): Collection
    {
        return app(ParishContentService::class)->openVacancies();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Parish Life')" :title="__('Vacancies')" :crumbs="[__('Parish Life') => route('parish-life')]" />

    <div class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6">
        @if ($this->vacancies->isEmpty())
            <x-parish.empty icon="briefcase" :title="__('There are no open vacancies at the moment')" />
        @else
            <div class="space-y-4">
                @foreach ($this->vacancies as $vacancy)
                    <x-parish.card :href="route('vacancies.show', $vacancy)" :title="$vacancy->title" :eyebrow="$vacancy->closes_on ? __('Closes :date', ['date' => $vacancy->closes_on->format('j M Y')]) : __('Open until filled')">
                        {{ $vacancy->summary }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
