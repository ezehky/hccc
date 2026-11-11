<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\HarvestCommitteeRoleEnum;
use App\Models\HarvestYear;
use App\Models\LevyAssessment;
use App\Models\Society;
use App\Models\User;
use App\Models\Zone;
use App\Services\ActivityLogService;
use App\Services\HarvestService;
use App\Traits\WithGateProps;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One harvest year: its committee, its programme and its levy assessments.
 *
 * Balances are shown here and nowhere public. Each is the assessment less the
 * verified levy money attributed to the same society or zone for this year,
 * read fresh - a pending transfer does not reduce it, a refund puts it back.
 */
new class extends Component
{
    use WithGateProps;

    public HarvestYear $harvest;

    #[Url]
    public string $tab = 'programme';

    public ?int $memberId = null;

    public string $memberRole = 'member';

    public string $assessSubject = 'society';

    public ?int $assessId = null;

    public ?string $assessAmount = null;

    public ?string $assessDue = null;

    public function mount(HarvestYear $harvestYear): void
    {
        $this->harvest = $harvestYear;

        kSetSiteTitle('harvest', (string) $harvestYear->year);
        $this->setPageGate('harvest');
    }

    #[Computed]
    public function activities(): Collection
    {
        return $this->harvest->activities()->with('society', 'zone')->inProgrammeOrder()->get();
    }

    #[Computed]
    public function committee(): Collection
    {
        return $this->harvest->committee()->with('user:id,name,member_number')->inFlowOrder()->get();
    }

    #[Computed]
    public function balances(): Collection
    {
        return app(HarvestService::class)->balances($this->harvest);
    }

    #[Computed]
    public function options(): array
    {
        return [
            'societies' => Society::query()->societiesOnly()->orderBy('name')->get(['id', 'name']),
            'zones' => Zone::query()->inFlowOrder()->get(['id', 'name']),
        ];
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // PROGRAMME

    /**
     * A programme item for each Sunday of the season not already covered.
     */
    public function addSundays(): bool
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $result = app(HarvestService::class)->addSundays($this->harvest);
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        unset($this->activities);

        return $this->respondSuccess($result
            ? trans_choice(':count Harvest Sunday added.|:count Harvest Sundays added.', $result)
            : __('Every Sunday already has an activity.'));
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // COMMITTEE

    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        if ($slot === 'committee') {
            $this->memberId = $id;
        }
    }

    #[On('personCleared')]
    public function whenPersonCleared(string $slot): void
    {
        if ($slot === 'committee') {
            $this->memberId = null;
        }
    }

    /**
     * Seat somebody on this year's committee. Whoever holds harvest access may
     * do it; the person is found on the register, or added to it, first.
     */
    public function addMember(): bool
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->validate([
            'memberId' => ['required', 'integer', 'exists:users,id'],
            'memberRole' => ['required', Rule::enum(HarvestCommitteeRoleEnum::class)],
        ], ['memberId.required' => __('Find the person first, or add them to the register.')], ['memberRole' => 'seat']);

        $result = app(HarvestService::class)->addCommitteeMember($this->harvest, User::query()->findOrFail($this->memberId), HarvestCommitteeRoleEnum::from($this->memberRole), auth()->user());
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        $this->reset('memberId', 'memberRole');
        unset($this->committee);

        return $this->respondSuccess(__(':name added to the committee.', ['name' => $result->user->name]));
    }

    public function removeMember(int $id): bool
    {
        $this->checkGate(GateAccessEnum::FULL);

        app(HarvestService::class)->removeCommitteeMember($this->harvest->committee()->findOrFail($id));
        unset($this->committee);

        return $this->respondSuccess(__('Removed.'));
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // ASSESSMENTS

    public function saveAssessment(): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $this->validate([
            'assessSubject' => ['required', Rule::in(['society', 'zone'])],
            'assessId' => ['required', 'integer'],
            'assessAmount' => ['required', 'numeric', 'min:0.01'],
            'assessDue' => ['nullable', 'date'],
        ], [], ['assessId' => $this->assessSubject, 'assessAmount' => 'amount']);

        $subject = $this->assessSubject === 'zone' ? Zone::query()->findOrFail($this->assessId) : Society::query()->societiesOnly()->findOrFail($this->assessId);

        $assessment = LevyAssessment::query()->updateOrCreate(
            ['harvest_year_id' => $this->harvest->id, 'assessable_type' => $subject->getMorphClass(), 'assessable_id' => $subject->id],
            ['amount' => (float) $this->assessAmount, 'currency' => config('parish.currency', 'NGN'), 'due_on' => $this->assessDue ?: null],
        );

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::UPDATE, " harvest {$this->harvest->year} levy assessment: {$subject->name}", model: $assessment);

        $this->reset('assessId', 'assessAmount', 'assessDue');
        unset($this->balances);

        return $this->respondSuccess(__('Assessment saved.'));
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" class="font-heading font-bold">{{ __('Harvest :year', ['year' => $harvest->year]) }}</flux:heading>
            <flux:text>{{ $harvest->theme }}</flux:text>
        </div>
        <flux:button :href="route('harvest.year', $harvest->year)" icon="arrow-top-right-on-square" target="_blank">{{ __('Public page') }}</flux:button>
    </div>

    <flux:radio.group wire:model.live="tab" variant="segmented" class="w-fit max-w-full overflow-x-auto">
        <flux:radio value="programme" :label="__('Programme')" />
        <flux:radio value="committee" :label="__('Committee')" />
        <flux:radio value="levies" :label="__('Levies')" />
        <flux:radio value="accounts" :label="__('Accounts')" />
        <flux:radio value="inventory" :label="__('Inventory')" />
        <flux:radio value="pledges" :label="__('Pledges')" />
    </flux:radio.group>

    @if ($tab === 'programme')
        <flux:card class="space-y-4">
            <div class="flex flex-wrap justify-end gap-2">
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" icon="calendar-days" wire:click="addSundays" :disabled="! $harvest->starts_on || ! $harvest->ends_on">{{ __('Add the Sundays') }}</x-dashboard.gate.button>
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" :href="route('admin.harvest.activities.create', $harvest)" wire:navigate>{{ __('Add activity') }}</x-dashboard.gate.button>
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>#</flux:table.column>
                    <flux:table.column>{{ __('Activity') }}</flux:table.column>
                    <flux:table.column>{{ __('Date') }}</flux:table.column>
                    <flux:table.column>{{ __('Stage') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->activities as $item)
                        <flux:table.row wire:key="activity-{{ $item->id }}">
                            <flux:table.cell class="tabular-nums">{{ $item->flow_order }}</flux:table.cell>
                            <flux:table.cell class="font-medium">{{ $item->title }}<span class="block text-xs text-slate-500">{{ collect([$item->society?->name, $item->zone?->name])->filter()->implode(' · ') }}</span></flux:table.cell>
                            <flux:table.cell>{{ $item->activity_date?->format('D j M') ?? __('TBA') }}</flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$item->harvest_stage" /></flux:table.cell>
                            <flux:table.cell><x-parish.status :enum="$item->activity_status" /></flux:table.cell>
                            <flux:table.cell class="text-right"><x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" variant="ghost" icon="pencil-square" :href="route('admin.harvest.activities.edit', [$harvest, $item->id])" wire:navigate /></flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="6" class="text-center text-slate-500">{{ __('No activities yet. Start with the committee appointment.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @elseif ($tab === 'committee')
        <flux:card class="space-y-4">
            <form wire:submit="addMember" class="space-y-3">
                <livewire:livewire.person-picker slot="committee" wire:key="committee-picker-{{ $harvest->id }}-{{ $this->committee->count() }}" />
                <flux:error name="memberId" />
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <flux:select wire:model="memberRole" :label="__('Seat')" class="sm:max-w-xs">
                        @foreach (HarvestCommitteeRoleEnum::cases() as $case)
                            <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" type="submit" icon="plus">{{ __('Add to committee') }}</x-dashboard.gate.button>
                </div>
            </form>
            <ul class="divide-y divide-slate-100 dark:divide-white/5">
                @forelse ($this->committee as $member)
                    <li class="flex items-center justify-between py-2 text-sm" wire:key="committee-{{ $member->id }}"><span>{{ $member->user?->name }} <span class="text-slate-500">· {{ $member->committee_role->label() }}</span></span><x-dashboard.gate.button :gate="$pageGate" :level="$gateFull" size="sm" variant="ghost" icon="x-mark" wire:click="removeMember({{ $member->id }})" /></li>
                @empty
                    <li class="py-2 text-sm text-slate-500">{{ __('No committee members yet.') }}</li>
                @endforelse
            </ul>
        </flux:card>
    @elseif ($tab === 'pledges')
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Harvest pledges') }}</flux:heading>
            <livewire:livewire.pledges :target-type="$harvest->getMorphClass()" :target-id="$harvest->id" wire:key="harvest-pledges-{{ $harvest->id }}" />
        </flux:card>
    @elseif ($tab === 'inventory')
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Harvest inventory') }}</flux:heading>
            <livewire:livewire.inventory :owner-type="$harvest->getMorphClass()" :owner-id="$harvest->id" wire:key="harvest-inventory-{{ $harvest->id }}" />
        </flux:card>
    @elseif ($tab === 'accounts')
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Harvest bank accounts') }}</flux:heading>
            <flux:text>{{ __('Levies and harvest donations are paid into these. With none, payers are shown the parish account.') }}</flux:text>
            <livewire:livewire.bank-accounts :owner-type="$harvest->getMorphClass()" :owner-id="$harvest->id" wire:key="harvest-accounts-{{ $harvest->id }}" />
        </flux:card>
    @else
        <flux:card class="space-y-4">
            <flux:text>{{ __('Nobody owes a levy until it is assessed here. Balances are internal — they are never published.') }}</flux:text>
            <form wire:submit="saveAssessment" class="grid gap-3 sm:grid-cols-5">
                <flux:select wire:model.live="assessSubject">
                    <flux:select.option value="society">{{ __('Society') }}</flux:select.option>
                    <flux:select.option value="zone">{{ __('Zone') }}</flux:select.option>
                </flux:select>
                <flux:select wire:model="assessId" class="sm:col-span-2">
                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                    @foreach ($this->options[$assessSubject === 'zone' ? 'zones' : 'societies'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.money-field wire:model="assessAmount" :placeholder="__('Amount')" />
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" type="submit">{{ __('Assess') }}</x-dashboard.gate.button>
            </form>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Subject') }}</flux:table.column>
                    <flux:table.column>{{ __('Assessed') }}</flux:table.column>
                    <flux:table.column>{{ __('Verified paid') }}</flux:table.column>
                    <flux:table.column>{{ __('Balance') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->balances as $row)
                        <flux:table.row>
                            <flux:table.cell class="font-medium">{{ $row['assessment']->assessable?->name }}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{!! kMoneyFormat($row['assessment']->amount, convert: false) !!}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{!! kMoneyFormat($row['paid'], convert: false) !!}</flux:table.cell>
                            <flux:table.cell @class(['tabular-nums font-medium', 'text-green-700' => $row['balance'] <= 0])>{!! kMoneyFormat(max(0, $row['balance']), convert: false) !!}@if ($row['balance'] < 0) <span class="text-xs text-amber-700">({{ __('overpaid — resolve') }})</span>@endif</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="4" class="text-center text-slate-500">{{ __('No assessments.') }}</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif

</div>
