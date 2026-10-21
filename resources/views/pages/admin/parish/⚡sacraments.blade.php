<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusDefault;
use App\Models\Sacrament;
use App\Services\ActivityLogService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The seven sacrament pages. Each row exists from install, empty and
 * unpublished: the parish office writes the requirements, and a page goes live
 * only when somebody publishes it.
 */
new class extends Component
{
    use WithGateProps;

    public ?int $editingId = null;

    public string $summary = '';

    public string $requirements = '';

    public string $preparation = '';

    public bool $published = false;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'sacraments');
        $this->setPageGate('parish.sacraments');
    }

    #[Computed]
    public function pages(): Collection
    {
        return Sacrament::query()->get()->sortBy(fn (Sacrament $page) => array_search($page->sacrament, \App\Enums\SacramentEnum::cases(), true))->values();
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

    public function edit(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $page = Sacrament::query()->findOrFail($id);
        $this->editingId = $page->id;
        $this->summary = (string) $page->summary;
        $this->requirements = (string) $page->requirements;
        $this->preparation = (string) $page->preparation;
        $this->published = $page->status->isActive();
        $this->resetValidation();

        Flux::modal('sacramentModal')->show();
    }

    public function save(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);
        $this->validate();

        $page = Sacrament::query()->findOrFail($this->editingId);
        $page->summary = $this->summary ?: null;
        $page->requirements = $this->requirements ?: null;
        $page->preparation = $this->preparation ?: null;
        $page->status = StatusDefault::from((int) $this->published);

        $this->respondPrimary(if: $page->isClean());

        // ||||||||
        // Log Service
        $serviceInstance = app(ActivityLogService::class);
        $affectedColumns = $serviceInstance->affectedColumns($page);
        // ||||||||

        $page->save();

        $serviceInstance->logActivity(ActivityActionEnum::UPDATE, " sacrament page: {$page->label()}", $affectedColumns, model: $page);

        Flux::modal('sacramentModal')->close();
        unset($this->pages);

        return $this->respondSuccess(__('Saved.'));
    }
};
?>

<div class="space-y-6">
    <flux:card>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Sacrament') }}</flux:table.column>
                <flux:table.column>{{ __('Requirements') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->pages as $page)
                    <flux:table.row wire:key="sacrament-{{ $page->id }}">
                        <flux:table.cell class="font-medium">{{ $page->label() }}</flux:table.cell>
                        <flux:table.cell>{{ $page->requirements ? __('Written') : __('Not yet supplied') }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$page->status" /></flux:table.cell>
                        <flux:table.cell class="text-right"><x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" icon="pencil-square" wire:click="edit({{ $page->id }})">{{ __('Edit') }}</x-dashboard.gate.button></flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="sacramentModal" class="md:w-3xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ __('Edit sacrament page') }}</flux:heading>
            <flux:input wire:model="summary" :label="__('Short introduction')" :placeholder="__('A sentence introducing the sacrament')" />
            <x-form.markdown-field wire:model="requirements" :label="__('Approved requirements')" rows="8" markdown />
            <x-form.markdown-field wire:model="preparation" :label="__('Preparation and timing')" rows="5" markdown />
            <flux:switch wire:model="published" :label="__('Published')" :description="__('Publish only text approved by the parish office.')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
