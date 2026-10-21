<x-layouts.site>
<div>
    <x-parish.page-intro :eyebrow="__('Support Us')" :title="__('Parish projects')">
        {{ __('What the parish is building and improving, and how to help.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6">
        <nav class="mb-8 flex flex-wrap gap-2" aria-label="{{ __('Filter by stage') }}">
            <flux:button size="sm" :variant="$stage === '' ? 'primary' : 'ghost'" :href="route('projects')">{{ __('All') }}</flux:button>
            @foreach (\App\Enums\ProjectStageEnum::cases() as $case)
                <flux:button size="sm" :variant="$stage === $case->value ? 'primary' : 'ghost'" :href="route('projects', ['stage' => $case->value])">{{ $case->label() }}</flux:button>
            @endforeach
        </nav>

        @if ($projects->isEmpty())
            <x-parish.empty icon="building-library" :title="__('No projects have been published')" />
        @else
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($projects as $project)
                    <x-parish.card :href="route('projects.show', $project)" :image="$project->image ? $project->imageUrl() : null" :title="$project->title" :eyebrow="$project->project_stage->label()">
                        {{ $project->summary }}
                    </x-parish.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
</x-layouts.site>
