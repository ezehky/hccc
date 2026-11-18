<?php

use App\Enums\GateAccessEnum;
use App\Enums\StatusRegistration;
use App\Models\ParishRegistration;
use App\Services\OutstationService;
use App\Services\ParishRegistrationService;
use App\Traits\WithGateProps;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Registrations from the public "Register with the parish" form. Approving makes
 * the account and puts the person on their outstation's roll; rejecting deletes
 * the registration. An outstation's own officers review the ones naming it from
 * My outstation, through the same service.
 */
new class extends Component
{
    use WithGateProps, WithPagination;

    #[Url]
    public string $status = 'pending';

    /** "all", "parish" for the parish church, or an outstation's id. */
    #[Url]
    public string $church = 'all';

    #[Url]
    public string $search = '';

    public ?int $rejectId = null;

    public function mount(): void
    {
        kSetSiteTitle('societies', 'registrations');
        $this->setPageGate(ParishRegistrationService::GATE);
    }

    #[Computed]
    public function registrations()
    {
        $search = trim($this->search);

        return ParishRegistration::query()
            ->with('outstation:id,name', 'zone:id,name,display_name', 'user:id,member_number', 'reviewer:id,name')
            ->when($this->status === 'pending', fn (Builder $query) => $query->pending())
            ->when($this->status === 'approved', fn (Builder $query) => $query->where('registration_status', StatusRegistration::APPROVED))
            ->when($this->church === 'parish', fn (Builder $query) => $query->whereNull('outstation_id'))
            ->when(ctype_digit($this->church), fn (Builder $query) => $query->where('outstation_id', (int) $this->church))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone_number', 'like', '%'.ltrim(preg_replace('/\D/', '', $search) ?: $search, '0').'%')))
            ->latest('id')
            ->paginate(25);
    }

    #[Computed]
    public function pendingCount(): int
    {
        return ParishRegistration::query()->pending()->count();
    }

    #[Computed]
    public function outstations(): Collection
    {
        return app(OutstationService::class)->all();
    }

    #[Computed]
    public function parishChurch(): string
    {
        return app(OutstationService::class)->parishChurchLabel();
    }

    public function updated(string $property): void
    {
        if (\in_array($property, ['status', 'church', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function approve(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $result = app(ParishRegistrationService::class)->approve(ParishRegistration::query()->findOrFail($id), auth()->user());

        $this->respondError(__(\is_string($result) ? $result : ''), \is_string($result));

        unset($this->registrations, $this->pendingCount);

        return $this->respondSuccess(__(':name approved as :number.', ['name' => $result->name, 'number' => $result->member_number]));
    }

    public function confirmReject(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->rejectId = $id;
        Flux::modal('rejectModal')->show();
    }

    public function reject(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $reason = app(ParishRegistrationService::class)->reject(ParishRegistration::query()->findOrFail($this->rejectId), auth()->user());

        $this->reset('rejectId');
        Flux::modal('rejectModal')->close();
        $this->respondError(__($reason ?? ''), $reason !== null);

        unset($this->registrations, $this->pendingCount);

        return $this->respondSuccess(__('Registration rejected and deleted.'));
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <flux:radio.group wire:model.live="status" variant="segmented" class="w-fit">
            <flux:radio value="pending" :label="__('Approval pending').' ('.$this->pendingCount.')'" />
            <flux:radio value="approved" :label="__('Approved')" />
            <flux:radio value="all" :label="__('All')" />
        </flux:radio.group>
        <flux:button :href="route('parish-register')" target="_blank" variant="ghost" icon="arrow-top-right-on-square">{{ __('Public form') }}</flux:button>
    </div>

    <flux:card class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row">
            <flux:input class="sm:min-w-60" wire:model.live.debounce.350ms="search" :placeholder="__('Search name, email or phone')" icon="magnifying-glass" />
            @if ($this->outstations->isNotEmpty())
                <flux:select wire:model.live="church" class="sm:max-w-56">
                    <flux:select.option value="all">{{ __('Every church') }}</flux:select.option>
                    <flux:select.option value="parish">{{ $this->parishChurch }}</flux:select.option>
                    @foreach ($this->outstations as $outstation)
                        <flux:select.option :value="(string) $outstation->id">{{ $outstation->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>

        <flux:table :paginate="$this->registrations">
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Contact') }}</flux:table.column>
                <flux:table.column>{{ __('Church') }}</flux:table.column>
                <flux:table.column>{{ __('Submitted') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->registrations as $registration)
                    <flux:table.row wire:key="registration-{{ $registration->id }}">
                        <flux:table.cell>
                            <p class="font-medium">{{ $registration->name }}</p>
                            @if ($registration->zone)
                                <p class="text-xs text-slate-500">{{ $registration->zone->label() }}</p>
                            @endif
                            @if ($registration->note)
                                <p class="max-w-64 truncate text-xs text-slate-500" title="{{ $registration->note }}">{{ $registration->note }}</p>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-sm">
                            @if ($registration->email)<span class="block">{{ $registration->email }}</span>@endif
                            @if ($registration->phoneLabel())<span class="block tabular-nums">{{ $registration->phoneLabel() }}</span>@endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $registration->outstation?->name ?? $this->parishChurch }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap text-sm">{{ $registration->created_at->format('j M Y') }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$registration->registration_status->color()">{{ __($registration->registration_status->label()) }}</flux:badge>
                            @if ($registration->user)
                                <span class="mt-1 block text-xs text-slate-500">{{ $registration->user->member_number }} · {{ $registration->reviewer?->name }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            @if ($registration->registration_status->isPending())
                                <div class="flex justify-end gap-1">
                                    <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" variant="primary" icon="check" wire:click="approve({{ $registration->id }})" wire:loading.attr="disabled">{{ __('Approve') }}</x-dashboard.gate.button>
                                    <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" variant="ghost" icon="x-mark" wire:click="confirmReject({{ $registration->id }})">{{ __('Reject') }}</x-dashboard.gate.button>
                                </div>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('No registrations.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.confirm-modal name="rejectModal" :title="__('Reject this registration?')" icon="x-mark" :confirm="__('Reject and delete')" confirm-icon="trash" :cancel="__('Keep it')" wire:click="reject">
        {{ __('The registration is deleted. The person can register again.') }}
    </x-dashboard.confirm-modal>
</div>
