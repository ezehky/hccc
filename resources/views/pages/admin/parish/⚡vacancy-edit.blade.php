<?php

use App\Models\Vacancy;
use App\Services\BlogService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * Write or edit one vacancy. The role and the way to apply are rich text,
 * sanitised on save and rendered as-is on the public page.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?Vacancy $vacancy = null;

    public function mount(): void
    {
        $this->loadEditor('parish.vacancies', $this->vacancy);

        kSetSiteTitle('parish', 'vacancies', $this->vacancy ? 'edit' : 'new');
    }

    protected function editorModel(): string
    {
        return Vacancy::class;
    }

    protected function editorSubject(): string
    {
        return 'vacancy';
    }

    protected function editorRoutes(): ?array
    {
        return ['index' => 'admin.parish.vacancies', 'create' => 'admin.parish.vacancies.create', 'edit' => 'admin.parish.vacancies.edit'];
    }

    protected function editorDefaults(): array
    {
        return ['title' => '', 'summary' => '', 'content' => '', 'how_to_apply' => '', 'closes_on' => null, 'status' => false];
    }

    protected function editorRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'summary' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:20000'],
            'how_to_apply' => ['nullable', 'string', 'max:5000'],
            'closes_on' => ['nullable', 'date'],
            'status' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);

        $blog = app(BlogService::class);
        $record->content = $blog->sanitize((string) $record->content);
        $record->how_to_apply = filled($record->how_to_apply) ? $blog->sanitize($record->how_to_apply) : null;
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ $vacancy ? __('Edit vacancy') : __('Add vacancy') }}</flux:heading>
        </div>
        <flux:button :href="route('admin.parish.vacancies')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to vacancies') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Parish Accountant')" />
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('One line on the role')" />
            <x-form.rich-text wire:model="form.content" name="form.content" :label="__('Role and requirements')" :placeholder="__('e.g. What the role involves, the hours and the qualifications needed…')" />
            <x-form.rich-text wire:model="form.how_to_apply" name="form.how_to_apply" :label="__('How to apply')" :placeholder="__('e.g. Send a CV and cover letter to the parish office…')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="date" wire:model="form.closes_on" :min="$vacancy ? null : kParishNow()->toDateString()" :label="__('Closing date')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Published')" /></div>
            </div>
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$vacancy ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save vacancy') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>
</div>
