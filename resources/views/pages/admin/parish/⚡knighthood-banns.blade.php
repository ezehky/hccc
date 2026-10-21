<?php

use App\Enums\SocietyGroupEnum;
use App\Models\KnighthoodBann;
use App\Models\Society;
use App\Models\User;
use App\Traits\WithRecordEditor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Knighthood banns: candidates for investiture, published before the day so
 * anybody who knows a reason against it can tell the parish priest. Names,
 * the order and the parish only; publishing records the approver, and a bann
 * shows only inside its publication window - as a marriage bann does.
 */
new class extends Component
{
    use WithRecordEditor;

    public function mount(): void
    {
        kSetSiteTitle('parish', 'knighthood-banns');
        $this->setPageGate('parish.knighthood-banns');
    }

    #[Computed]
    public function banns(): Collection
    {
        return KnighthoodBann::query()->with('user:id,name', 'order:id,name', 'approvedBy:id,name')->orderByDesc('publish_from')->get();
    }

    /**
     * The orders a candidate can be invested into - the societies kept as
     * confraternities, which is where the knighthoods are seeded.
     */
    #[Computed]
    public function orders(): Collection
    {
        return Society::query()->where('society_group', SocietyGroupEnum::CONFRATERNITY)->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function linked(): ?User
    {
        return filled($this->form['user_id'] ?? null) ? User::query()->find($this->form['user_id']) : null;
    }

    protected function editorModel(): string
    {
        return KnighthoodBann::class;
    }

    protected function editorSubject(): string
    {
        return 'knighthood bann';
    }

    protected function editorDefaults(): array
    {
        return [
            'user_id' => null, 'candidate_name' => '', 'candidate_parish' => '', 'society_id' => null, 'knighthood_rank' => '',
            'investiture_on' => null,
            'publish_from' => kParishNow()->toDateString(), 'publish_until' => kParishNow()->addWeeks(3)->toDateString(),
            'rounds' => 3, 'status' => false,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'candidate_name' => ['required_without:form.user_id', 'nullable', 'string', 'max:190'],
            'candidate_parish' => ['nullable', 'string', 'max:190'],
            'society_id' => ['required', 'integer', 'exists:societies,id'],
            'knighthood_rank' => ['nullable', 'string', 'max:120'],
            'investiture_on' => ['nullable', 'date', 'after_or_equal:form.publish_until'],
            'publish_from' => ['required', 'date', ...($this->editingId ? [] : ['after_or_equal:'.kParishNow()->toDateString()])],
            'publish_until' => ['required', 'date', 'after_or_equal:form.publish_from'],
            'rounds' => ['required', 'integer', 'min:1', 'max:5'],
            'status' => ['boolean'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'form.society_id' => 'order', 'form.candidate_name' => 'candidate',
            'form.investiture_on' => 'investiture date', 'form.publish_until' => 'last day of publication',
        ];
    }

    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        if ($slot === 'candidate') {
            $this->form['user_id'] = $id;
            unset($this->linked);
        }
    }

    #[On('personCleared')]
    public function whenPersonCleared(string $slot): void
    {
        if ($slot === 'candidate') {
            $this->form['user_id'] = null;
            unset($this->linked);
        }
    }

    /**
     * A linked candidate keeps no typed name - it is read from the account.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        if ($record->user_id) {
            $record->candidate_name = null;
        }

        $record->slug = $record->slug ?: kSlug(($this->linked?->name ?? $record->candidate_name).' knighthood').'-'.substr(md5(uniqid()), 0, 5);

        if ($record->status->isActive() && $record->isDirty('status')) {
            $record->approved_by = auth()->id();
        }
    }

    protected function afterEditorChange(): void
    {
        unset($this->banns);
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:text>{{ __('Publish once the parish priest has approved. Each bann shows on the public banns page only between its dates, ahead of the investiture.') }}</flux:text>
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Add bann') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Candidate') }}</flux:table.column>
                <flux:table.column>{{ __('Order') }}</flux:table.column>
                <flux:table.column>{{ __('Published') }}</flux:table.column>
                <flux:table.column>{{ __('Investiture') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->banns as $bann)
                    <flux:table.row wire:key="kbann-{{ $bann->id }}">
                        <flux:table.cell class="font-medium">{{ $bann->candidateName() }}@if ($bann->knighthood_rank)<span class="block text-xs text-slate-500">{{ $bann->knighthood_rank }}</span>@endif</flux:table.cell>
                        <flux:table.cell>{{ $bann->order?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $bann->publish_from->format('j M') }} – {{ $bann->publish_until->format('j M Y') }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $bann->investiture_on?->format('j M Y') ?? '—' }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$bann->status" />@if ($bann->approvedBy)<span class="block text-xs text-slate-500">{{ $bann->approvedBy->name }}</span>@endif</flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $bann->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $bann->id }})">{{ $bann->status->isActive() ? __('Unpublish') : __('Publish') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateFull" icon="trash" variant="danger" wire:click="confirmDelete({{ $bann->id }})">{{ __('Delete') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('No knighthood banns yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit knighthood bann') : __('Add knighthood bann') }}</flux:heading>
            <livewire:livewire.person-picker slot="candidate" :picked-id="$form['user_id'] ?? null" wire:key="candidate-picker-{{ $editingId ?? 'new' }}-{{ $form['publish_from'] ?? '' }}" />
            @unless ($this->linked)
                <flux:input wire:model="form.candidate_name" :label="__('Or, a candidate without an account: full name')" :placeholder="__('e.g. Emeka John Obi')" />
            @endunless
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="form.society_id" :label="__('Order')" badge="required">
                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                    @foreach ($this->orders as $order)
                        <flux:select.option :value="$order->id">{{ $order->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.knighthood_rank" :label="__('Rank')" :placeholder="__('e.g. Knight, Lady, Knight Commander')" />
            </div>
            <flux:input wire:model="form.candidate_parish" :label="__('Parish')" :placeholder="__('e.g. Holy Cross, Gwarinpa')" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input type="date" wire:model="form.publish_from" :min="$editingId ? null : kParishNow()->toDateString()" :label="__('Publish from')" />
                <flux:input type="date" wire:model="form.publish_until" :min="$form['publish_from'] ?? kParishNow()->toDateString()" :label="__('Until')" />
                <flux:input type="date" wire:model="form.investiture_on" :min="$form['publish_until'] ?? kParishNow()->toDateString()" :label="__('Investiture')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.rounds" :label="__('Rounds')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Published (approved by the parish priest)')" /></div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.confirm-modal name="deleteModal" :title="__('Delete this bann?')" icon="trash" :confirm="__('Delete it')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="delete">
        {{ __('To keep the record without showing it, unpublish it instead.') }}
    </x-dashboard.confirm-modal>
</div>
