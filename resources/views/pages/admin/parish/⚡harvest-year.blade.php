<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\HarvestCommitteeRoleEnum;
use App\Enums\HarvestStageEnum;
use App\Enums\StatusActivity;
use App\Models\HarvestActivity;
use App\Models\HarvestCommitteeMember;
use App\Models\HarvestYear;
use App\Models\ImageFolder;
use App\Models\LevyAssessment;
use App\Models\Society;
use App\Models\User;
use App\Models\Video;
use App\Models\Zone;
use App\Services\ActivityLogService;
use App\Services\HarvestService;
use App\Traits\WithGateProps;
use Flux\Flux;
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

    /** @var array<string, mixed> */
    public array $activity = [];

    public ?int $activityId = null;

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
            'societies' => Society::query()->orderBy('name')->get(['id', 'name']),
            'zones' => Zone::query()->inFlowOrder()->get(['id', 'name']),
            'albums' => ImageFolder::query()->whereNull('user_id')->orderBy('name')->get(['id', 'name']),
            'videos' => Video::query()->latest('id')->limit(100)->get(['id', 'title']),
        ];
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // PROGRAMME

    public function newActivity(): void
    {
        $this->checkGate(GateAccessEnum::CREATE);

        $this->resetValidation();
        $this->reset('activityId');
        $this->activity = [
            'title' => '', 'activity_date' => null, 'start_time' => null, 'harvest_stage' => HarvestStageEnum::PROGRAMME->value,
            'flow_order' => (int) $this->activities->max('flow_order') + 1, 'location' => '', 'description' => '',
            'society_id' => null, 'zone_id' => null, 'image_folder_id' => null, 'video_id' => null,
            'activity_status' => StatusActivity::SCHEDULED->value,
        ];

        Flux::modal('activityModal')->show();
    }

    public function editActivity(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $record = $this->harvest->activities()->findOrFail($id);

        $this->resetValidation();
        $this->activityId = $record->id;
        $this->activity = [
            ...$record->only(['title', 'start_time', 'flow_order', 'location', 'description', 'society_id', 'zone_id', 'image_folder_id', 'video_id']),
            'activity_date' => $record->activity_date?->format('Y-m-d'),
            'harvest_stage' => $record->harvest_stage->value,
            'activity_status' => $record->activity_status->value,
        ];

        Flux::modal('activityModal')->show();
    }

    public function saveActivity(): bool
    {
        $this->checkGate($this->activityId ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);

        $this->validate([
            'activity.title' => ['required', 'string', 'max:190'],
            'activity.activity_date' => ['nullable', 'date'],
            'activity.start_time' => ['nullable', 'date_format:H:i'],
            'activity.harvest_stage' => ['required', Rule::enum(HarvestStageEnum::class)],
            'activity.flow_order' => ['required', 'integer', 'min:0'],
            'activity.location' => ['nullable', 'string', 'max:190'],
            'activity.description' => ['nullable', 'string', 'max:5000'],
            'activity.activity_status' => ['required', Rule::enum(StatusActivity::class)],
        ], [], ['activity.title' => 'title']);

        $record = $this->activityId ? $this->harvest->activities()->findOrFail($this->activityId) : new HarvestActivity(['harvest_year_id' => $this->harvest->id]);

        $record->fill(collect($this->activity)->map(fn ($value) => $value === '' ? null : $value)->all());
        $record->slug = $record->slug ?: kSlug($record->title).'-'.substr(md5(uniqid()), 0, 4);

        $serviceInstance = app(ActivityLogService::class);
        $affected = $record->exists ? $serviceInstance->affectedColumns($record) : null;
        $record->save();
        $serviceInstance->logActivity($this->activityId ? ActivityActionEnum::UPDATE : ActivityActionEnum::CREATE, " harvest {$this->harvest->year} activity: {$record->title}", $affected, model: $record);

        Flux::modal('activityModal')->close();
        unset($this->activities);

        return $this->respondSuccess(__('Activity saved.'));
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

        $subject = $this->assessSubject === 'zone' ? Zone::query()->findOrFail($this->assessId) : Society::query()->findOrFail($this->assessId);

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

    <flux:radio.group wire:model.live="tab" variant="segmented" class="max-w-md">
        <flux:radio value="programme" :label="__('Programme')" />
        <flux:radio value="committee" :label="__('Committee')" />
        <flux:radio value="levies" :label="__('Levies')" />
        <flux:radio value="accounts" :label="__('Accounts')" />
    </flux:radio.group>

    @if ($tab === 'programme')
        <flux:card class="space-y-4">
            <div class="flex justify-end">
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="plus" wire:click="newActivity">{{ __('Add activity') }}</x-dashboard.gate.button>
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
                            <flux:table.cell class="text-right"><x-dashboard.gate.button :gate="$pageGate" :level="$gateModify" size="sm" variant="ghost" icon="pencil-square" wire:click="editActivity({{ $item->id }})" /></flux:table.cell>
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

    <flux:modal name="activityModal" class="md:w-2xl">
        <form wire:submit="saveActivity" class="space-y-4">
            <flux:heading size="lg">{{ $activityId ? __('Edit activity') : __('Add activity') }}</flux:heading>
            <flux:input wire:model="activity.title" :label="__('Title')" badge="required" :placeholder="__('e.g. Bazaar Sunday')" />
            <div class="grid gap-4 sm:grid-cols-4">
                <flux:input type="date" wire:model="activity.activity_date" :label="__('Date')" />
                <flux:input type="time" wire:model="activity.start_time" :label="__('Time')" />
                <flux:select wire:model="activity.harvest_stage" :label="__('Stage')">
                    @foreach (HarvestStageEnum::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
                </flux:select>
                <x-form.number-field wire:model.number="activity.flow_order" :label="__('Order')" />
            </div>
            <flux:input wire:model="activity.location" :label="__('Location')" :placeholder="__('e.g. Church grounds')" />
            <flux:textarea wire:model="activity.description" :label="__('Description')" rows="3" :placeholder="__('What happens and who it is for')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="activity.society_id" :label="__('Responsible society')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['societies'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.zone_id" :label="__('Responsible zone')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['zones'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.image_folder_id" :label="__('Album')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['albums'] as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
                <flux:select wire:model="activity.video_id" :label="__('Video')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->options['videos'] as $item)<flux:select.option :value="$item->id">{{ $item->title }}</flux:select.option>@endforeach
                </flux:select>
            </div>
            <flux:select wire:model="activity.activity_status" :label="__('Status')" class="max-w-xs">
                @foreach (StatusActivity::cases() as $case)<flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>@endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
