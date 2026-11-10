<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusDefault;
use App\Models\Sacrament;
use App\Services\ActivityLogService;
use App\Services\BlogService;
use App\Services\MarkdownService;
use App\Traits\WithGateProps;
use Livewire\Component;

/**
 * One sacrament page. Its own screen rather than a modal: the requirements and
 * the preparation are rich text, and the editor loses its binding in a modal.
 *
 * Text written before the move to the editor is markdown. It is turned into
 * HTML when the editor opens, and the next save stores the HTML.
 */
new class extends Component
{
    use WithGateProps;

    public Sacrament $sacrament;

    public string $summary = '';

    public string $requirements = '';

    public string $preparation = '';

    public bool $published = false;

    public function mount(Sacrament $sacrament): void
    {
        kSetSiteTitle('parish', 'sacraments', $sacrament->label());
        $this->setPageGate('parish.sacraments');
        $this->checkGate(GateAccessEnum::MODIFY);

        $markdown = app(MarkdownService::class);

        $this->sacrament = $sacrament;
        $this->summary = (string) $sacrament->summary;
        $this->requirements = $markdown->richHtml($sacrament->requirements);
        $this->preparation = $markdown->richHtml($sacrament->preparation);
        $this->published = $sacrament->status->isActive();
    }

    protected function rules(): array
    {
        return [
            'summary' => ['nullable', 'string', 'max:255'],
            'requirements' => ['nullable', 'string', 'max:20000'],
            'preparation' => ['nullable', 'string', 'max:20000'],
            'published' => ['boolean'],
        ];
    }

    public function save(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate();

        $blog = app(BlogService::class);

        $page = $this->sacrament;
        $page->summary = $this->summary ?: null;
        $page->requirements = filled(strip_tags($this->requirements)) ? $blog->sanitize($this->requirements) : null;
        $page->preparation = filled(strip_tags($this->preparation)) ? $blog->sanitize($this->preparation) : null;
        $page->status = StatusDefault::from((int) $this->published);

        $this->respondPrimary(if: $page->isClean());

        // ||||||||
        // Log Service
        $serviceInstance = app(ActivityLogService::class);
        $affectedColumns = $serviceInstance->affectedColumns($page);
        // ||||||||

        $page->save();

        $serviceInstance->logActivity(ActivityActionEnum::UPDATE, " sacrament page: {$page->label()}", $affectedColumns, model: $page);

        return $this->respondSuccess(__('Saved.'));
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading level="1" size="xl">{{ $sacrament->label() }}</flux:heading>
        <flux:button :href="route('admin.parish.sacraments')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to sacraments') }}</flux:button>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:card class="space-y-4">
            <flux:input wire:model="summary" :label="__('Short introduction')" :placeholder="__('e.g. A sentence introducing the sacrament')" />
            <x-form.rich-text wire:model="requirements" :label="__('Approved requirements')" :placeholder="__('e.g. Documents to bring and who to contact')" />
            <x-form.rich-text wire:model="preparation" :label="__('Preparation and timing')" :placeholder="__('e.g. Classes, notice needed and what to prepare')" />
        </flux:card>

        <flux:card>
            <flux:switch wire:model="published" :label="__('Published')" :description="__('Publish only text approved by the parish office.')" />
        </flux:card>

        <x-util.floating-actions>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit" variant="primary">{{ __('Save') }}</x-dashboard.gate.button>
        </x-util.floating-actions>
    </form>
</div>
