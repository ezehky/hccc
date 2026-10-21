<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\SocietyGroupEnum;
use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusDefault;
use App\Models\Society;
use App\Models\SocietyOfficer;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Traits\WithRecordEditor;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Societies and their officers. Assigning an officer here is the only way an
 * account gains society access; it is scoped to one society and logged.
 */
new class extends Component
{
    use WithRecordEditor;

    public ?int $officersFor = null;

    public string $officerEmail = '';

    public string $officerRole = 'secretary';

    public function mount(): void
    {
        kSetSiteTitle('societies', 'societies-list');
        $this->setPageGate('societies.societies-list');
    }

    #[Computed]
    public function societies(): Collection
    {
        return Society::query()->withCount('members')->with('officers.user:id,name,email')->inFlowOrder()->orderBy('name')->get();
    }

    #[Computed]
    public function officerSociety(): ?Society
    {
        return $this->officersFor ? $this->societies->firstWhere('id', $this->officersFor) : null;
    }

    protected function editorModel(): string
    {
        return Society::class;
    }

    protected function editorSubject(): string
    {
        return 'society';
    }

    protected function editorDefaults(): array
    {
        return [
            'name' => '', 'society_group' => SocietyGroupEnum::SOCIETY->value, 'summary' => '', 'description' => '',
            'meeting_schedule' => '', 'public_contact' => '', 'image' => null, 'flow_order' => 0, 'status' => true,
        ];
    }

    protected function editorRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:190'],
            'society_group' => ['required', Rule::enum(SocietyGroupEnum::class)],
            'summary' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'meeting_schedule' => ['nullable', 'string', 'max:255'],
            'public_contact' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'string', 'max:500'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
        ];
    }

    protected function editorBeforeSave(Model $record, bool $creating): void
    {
        $record->slug = $record->slug ?: kSlug($record->name).'-'.substr(md5(uniqid()), 0, 4);
    }

    protected function afterEditorChange(): void
    {
        unset($this->societies);
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // OFFICERS

    public function manageOfficers(int $societyId): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->officersFor = $societyId;
        $this->reset('officerEmail');
        $this->resetValidation();

        Flux::modal('officersModal')->show();
    }

    public function addOfficer(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->validate([
            'officerEmail' => ['required', 'email'],
            'officerRole' => ['required', Rule::enum(SocietyOfficerEnum::class)],
        ], [], ['officerEmail' => 'email']);

        // Officers are member accounts. A staff account already has its own
        // workspace and roles; a society office is not how staff get access.
        $user = User::query()->where('email', $this->officerEmail)->first();

        $this->respondError(__('No member account uses that email. Ask them to create an account first.'), ! $user || ! $user->isUser(), field: 'officerEmail');

        $officer = SocietyOfficer::query()->updateOrCreate(
            ['society_id' => $this->officersFor, 'user_id' => $user->id],
            ['officer_role' => SocietyOfficerEnum::from($this->officerRole), 'status' => StatusDefault::ACTIVE],
        );

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::USER_ROLE_ASSIGN, " society office: {$user->email} as {$officer->officer_role->label()} of {$this->officerSociety->name}", model: $officer);

        $this->reset('officerEmail');
        unset($this->societies);

        return $this->respondSuccess(__('Officer assigned.'));
    }

    public function removeOfficer(int $officerId): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $officer = SocietyOfficer::query()->where('society_id', $this->officersFor)->findOrFail($officerId);
        $description = " society office: {$officer->user?->email} from {$this->officerSociety->name}";
        $officer->delete();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::USER_ROLE_CLEAR, $description);

        unset($this->societies);

        return $this->respondSuccess(__('Officer removed.'));
    }
};
?>

<div class="space-y-6">
    <flux:card class="space-y-4">
        <div class="flex justify-end">
            <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="create">{{ __('Add society') }}</x-dashboard.gate.button>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Society') }}</flux:table.column>
                <flux:table.column>{{ __('Officers') }}</flux:table.column>
                <flux:table.column>{{ __('Members') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->societies as $society)
                    <flux:table.row wire:key="society-{{ $society->id }}">
                        <flux:table.cell class="font-medium">{{ $society->name }}<span class="block text-xs text-slate-500">{{ $society->society_group->label() }}</span></flux:table.cell>
                        <flux:table.cell class="text-sm">{{ $society->officers->map(fn ($officer) => $officer->user?->name.' ('.$officer->officer_role->label().')')->implode(', ') ?: '—' }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $society->members_count }}</flux:table.cell>
                        <flux:table.cell><x-parish.status :enum="$society->status" /></flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="pencil-square" wire:click="edit({{ $society->id }})">{{ __('Edit') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="user-plus" wire:click="manageOfficers({{ $society->id }})">{{ __('Officers') }}</x-dashboard.gate.menu-item>
                                    <x-dashboard.gate.menu-item :gate="$pageGate" :level="$gateModify" icon="eye" wire:click="toggleStatus({{ $society->id }})">{{ $society->status->isActive() ? __('Deactivate') : __('Activate') }}</x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5" class="text-center text-slate-500">{{ __('No societies yet.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="recordModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit society') : __('Add society') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Name')" badge="required" :placeholder="__('e.g. Catholic Women Organisation')" />
                <flux:select wire:model="form.society_group" :label="__('Category')">
                    @foreach (SocietyGroupEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
            </div>
            <flux:input wire:model="form.summary" :label="__('Summary')" :placeholder="__('One line on what the society does')" />
            <flux:textarea wire:model="form.description" :label="__('Approved description')" rows="4" :placeholder="__('The approved description')" />
            <flux:input wire:model="form.meeting_schedule" :label="__('Meeting schedule')" :placeholder="__('e.g. First Sunday, after the 10am Mass')" />
            <flux:textarea wire:model="form.public_contact" :label="__('Public contact / how to join')" rows="2" :description="__('Never a private phone number.')" :placeholder="__('How to join, or a society office email')" />
            <x-parish.image-pick key="image" :value="$form['image'] ?? null" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number-field wire:model.number="form.flow_order" :label="__('Order')" />
                <div class="pt-6"><flux:switch wire:model="form.status" :label="__('Active')" /></div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="officersModal" class="modal-md">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Officers of :society', ['society' => $this->officerSociety?->name]) }}</flux:heading>
            <ul class="divide-y divide-slate-100 dark:divide-white/5">
                @forelse ($this->officerSociety?->officers ?? [] as $officer)
                    <li class="flex items-center justify-between gap-3 py-2 text-sm">
                        <span>{{ $officer->user?->name }} <span class="text-slate-500">· {{ $officer->officer_role->label() }}</span></span>
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeOfficer({{ $officer->id }})" />
                    </li>
                @empty
                    <li class="py-2 text-sm text-slate-500">{{ __('No officers assigned.') }}</li>
                @endforelse
            </ul>
            <form wire:submit="addOfficer" class="space-y-3 border-t border-slate-100 pt-4 dark:border-white/5">
                <flux:input type="email" wire:model="officerEmail" :label="__('Member account email')" :placeholder="__('member@example.com')" />
                <flux:select wire:model="officerRole" :label="__('Office')">
                    @foreach (SocietyOfficerEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <div class="flex justify-end"><flux:button type="submit" variant="primary">{{ __('Assign') }}</flux:button></div>
            </form>
        </div>
    </flux:modal>

    <livewire:livewire.library.image-picker />
</div>
