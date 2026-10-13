<?php

use App\Enums\ProjectStageEnum;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    #[Url]
    public string $stage = '';

    public function mount(): void
    {
        kSetSiteTitle('support-us', 'projects');
    }

    #[Computed]
    public function projects(): Collection
    {
        return app(ParishContentService::class)->projects($this->stage ?: null);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Support Us')" :title="__('Parish projects')">
        {{ __('What the parish is building and improving, and how to help.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <flux:radio.group wire:model.live="stage" variant="segmented" class="mb-8 max-w-md">
            <flux:radio value="" :label="__('All')" />
            @foreach (ProjectStageEnum::cases() as $case)
                <flux:radio :value="$case->value" :label="$case->label()" />
            @endforeach
        </flux:radio.group>

        @if ($this->projects->isEmpty())
            <x-parish.empty icon="building-library" :title="__('No projects have been published')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->projects as $project)
                    <x-parish.card wire:key="project-{{ $project->id }}" :href="route('projects.show', $project)" :image="$project->image ? $project->imageUrl() : null" :title="$project->title" :eyebrow="$project->project_stage->label()">
                        {{ $project->summary }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
