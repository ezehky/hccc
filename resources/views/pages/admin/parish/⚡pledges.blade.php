<?php

use App\Models\PaymentAllocation;
use App\Models\PledgeAppeal;
use App\Services\PledgeService;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pledges made to the parish itself rather than to a project or a harvest:
 * the parish's general pledges, and the appeals - a launching, a
 * thanksgiving, "the parish bus" - that people pledge towards by name.
 *
 * Open appeals are what the public Redeem a pledge form offers in its
 * dropdown, alongside the projects still collecting. A project's and a
 * harvest's pledges are kept on their own screens.
 */
new class extends Component
{
    use WithRecordEditor;

    /** The appeal whose pledges are shown; null is the parish in general. */
    #[Url(as: 'appeal')]
    public ?int $appealId = null;

    public function mount(): void
    {
        kSetSiteTitle('finance', 'pledges');
        $this->setPageGate('finance.pledges');

        if ($this->appealId && ! PledgeAppeal::query()->whereKey($this->appealId)->exists()) {
            $this->appealId = null;
        }
    }

    /**
     * Every appeal with its pledged, redeemed and outstanding totals.
     *
     * @return Collection<int, array{appeal: PledgeAppeal, totals: array{pledged: float, redeemed: float, outstanding: float}}>
     */
    #[Computed]
    public function appeals(): Collection
    {
        $service = app(PledgeService::class);

        return PledgeAppeal::query()->inFlowOrder()->get()
            ->map(fn (PledgeAppeal $appeal) => ['appeal' => $appeal, 'totals' => $service->totalsFor($appeal)]);
    }

    #[Computed]
    public function appeal(): ?PledgeAppeal
    {
        return $this->appealId ? PledgeAppeal::query()->find($this->appealId) : null;
    }

    public function showAppeal(?int $id): void
    {
        $this->appealId = $id;
        unset($this->appeal);
    }

    protected function editorModel(): string
    {
        return PledgeAppeal::class;
    }

    protected function editorSubject(): string
    {
        return 'pledge appeal';
    }

    protected function editorDefaults(): array
    {
        return ['title' => '', 'summary' => '', 'flow_order' => 0, 'status' => true];
    }

    protected function editorRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:190'],
            'summary' => ['nullable', 'string', 'max:255'],
            'flow_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'status' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 5);
    }

    /**
     * Pledges and payments point at an appeal by a morph, which no foreign key
     * guards, so deleting one that has either would orphan them. Closing it is
     * the answer.
     */
    protected function editorBeforeDelete(Model $record): void
    {
        $inUse = $record->pledges()->exists()
            || PaymentAllocation::query()->where('allocatable_type', $record->getMorphClass())->where('allocatable_id', $record->getKey())->exists();

        $this->respondError(__('This appeal has pledges or payments. Close it instead of deleting it.'), $inUse);
    }

    protected function afterEditorChange(): void
    {
        unset($this->appeals, $this->appeal);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Pledge appeals') }}</flux:heading>
                <flux:text>{{ __('What people pledge towards by name. Open ones appear in the Redeem a pledge dropdown on the website, with the projects still collecting.') }}</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:button :href="route('give', ['purpose' => 'pledge'])" variant="ghost" icon="arrow-top-right-on-square" target="_blank">{{ __('View public form') }}</flux:button>
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add appeal') }}</x-dashboard.gate.button>
            </div>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Appeal') }}</flux:table.column>
                <flux:table.column>{{ __('Pledged') }}</flux:table.column>
                <flux:table.column>{{ __('Redeemed') }}</flux:table.column>
                <flux:table.column>{{ __('Outstanding') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->appeals as $row)
                    @php($appealRow = $row['appeal'])
                    <flux:table.row wire:key="appeal-{{ $appealRow->id }}" @class(['bg-brand-50/60 dark:bg-brand-500/5' => $appealRow->id === $appealId])>
                        <flux:table.cell>
                            <span class="font-medium">{{ $appealRow->title }}</span>
                            @if ($appealRow->summary)<span class="block text-xs text-slate-500">{{ $appealRow->summary }}</span>@endif
                        </flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($row['totals']['pledged'], convert: false) !!}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($row['totals']['redeemed'], convert: false) !!}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($row['totals']['outstanding'], convert: false) !!}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$appealRow->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <flux:menu.item icon="banknotes" wire:click="showAppeal({{ $appealRow->id }})">{{ __('Pledges') }}</flux:menu.item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $appealRow->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $appealRow->id }})">{{ $appealRow->status->isActive() ? __('Close') : __('Reopen') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $appealRow->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('No appeals yet. Add one for the next launching or thanksgiving.') }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:card class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="lg" class="font-heading font-bold">{{ $this->appeal ? __('Pledges: :appeal', ['appeal' => $this->appeal->title]) : __('Pledges to the parish') }}</flux:heading>
                <flux:text>{{ $this->appeal ? __('Record who pledged towards this appeal, and money handed in against it.') : __('General pledges to the parish. Pledges towards a project or a harvest are kept on that project or harvest.') }}</flux:text>
            </div>
            @if ($this->appeal)
                <flux:button size="sm" variant="ghost" icon="arrow-left" wire:click="showAppeal(null)">{{ __('General parish pledges') }}</flux:button>
            @endif
        </div>

        @if ($this->appeal)
            <livewire:livewire.pledges :target-type="$this->appeal->getMorphClass()" :target-id="$this->appeal->id" wire:key="appeal-pledges-{{ $this->appeal->id }}" />
        @else
            <livewire:livewire.pledges wire:key="parish-pledges" />
        @endif
    </flux:card>

    <flux:modal name="recordModal" class="modal-md">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit appeal') : __('Add appeal') }}</flux:heading>
            <flux:input wire:model="form.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Church building launching 2026')" />
            <flux:input wire:model="form.summary" :label="__('Short description')" :placeholder="__('e.g. Pledges made at the launching on 12 July')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order in the dropdown')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Open for redemption')" /></div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <x-dashboard.gate.button :gate="$pageGate" :level="$editingId ? $gateModify : $gateCreate" type="submit" variant="primary">{{ __('Save appeal') }}</x-dashboard.gate.button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this appeal?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('An appeal with pledges or payments should be closed instead, so its history is kept.') }}
    </x-dashboard.confirm-modal>
</div>
