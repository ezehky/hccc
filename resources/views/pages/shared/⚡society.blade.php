<?php

use App\Enums\GateAccessEnum;
use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusMembership;
use App\Enums\StatusNotice;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\SocietyOfficer;
use App\Models\User;
use App\Services\SocietyService;
use App\Traits\WithFormResponseMessage;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * A society's roll and executive, for its officers and for the parish.
 *
 * The same screen in both workspaces. A member reaches it through their own
 * current offices - the society in the URL is re-checked against them on every
 * request - and an administrator reaches it from the societies list, behind
 * the societies.societies-list gate. What either may do is SocietyService's answer,
 * never something this page decides:
 *
 *  - every current officer sees who is on the roll;
 *  - only those who manage the roster see contact details and add people;
 *  - only a president or secretary, past or present, hands the offices over.
 */
new class extends Component
{
    use WithFormResponseMessage, WithPagination;

    #[Url]
    public ?int $society = null;

    #[Url]
    public string $tab = 'members';

    #[Url]
    public string $standing = 'roll';

    public string $search = '';

    /** Opened from the admin societies list rather than from the account's own offices. */
    #[Locked]
    public bool $asParish = false;

    // Adding a member
    public ?int $newMemberId = null;

    public ?string $joinedOn = null;

    public bool $onProbation = false;

    // Changing a standing
    public ?int $standingFor = null;

    public int $newStatus = 1;

    public ?int $movedTo = null;

    public string $statusNote = '';

    // Appointing an officer
    public ?int $appointeeId = null;

    public string $appointRole = 'president';

    public ?string $appointFrom = null;

    public bool $appointManages = false;

    // Standing an officer down
    public ?int $standDownId = null;

    public ?string $standDownOn = null;

    public function mount(?Society $record = null): void
    {
        if ($record?->exists) {
            // A zone's roll and executive sit behind the zones gate.
            kPageGate($record->isZone() ? 'societies.zones' : 'societies.societies-list');

            $this->asParish = true;
            $this->society = $record->id;
            $this->tab = \in_array($this->tab, ['members', 'executive', 'accounts', 'inventory'], true) ? $this->tab : 'members';
        } else {
            $societies = app(SocietyService::class)->societiesFor(auth()->user());

            abort_if($societies->isEmpty(), 404);

            // A society unless the link asked for the zone: My zone and My
            // society are two menu items over this one screen.
            if (! $societies->contains('id', $this->society)) {
                $this->society = ($societies->first(fn (Society $item) => ! $item->isZone()) ?? $societies->first())->id;
            }
        }

        $this->joinedOn = $this->appointFrom = $this->standDownOn = kParishNow()->toDateString();

        kSetSiteTitle(Society::query()->find($this->society)?->isZone() ? 'zone' : 'society');
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // WHO IS ASKING

    #[Computed]
    public function societies(): Collection
    {
        if ($this->asParish) {
            return collect([Society::query()->findOrFail($this->society)]);
        }

        // Only the same kind as the one open - a member has one zone, and it has
        // its own menu item, so the switcher is for societies alone.
        $all = app(SocietyService::class)->societiesFor(auth()->user());
        $zone = (bool) $all->firstWhere('id', $this->society)?->isZone();

        return $all->filter(fn (Society $item) => $item->isZone() === $zone)->values();
    }

    /**
     * The active society, re-authorized on every request.
     */
    #[Computed]
    public function active(): Society
    {
        if ($this->asParish) {
            $society = Society::query()->findOrFail($this->society);
            abort_unless(auth()->user()->isAdmin() && kGate($society->isZone() ? 'societies.zones' : 'societies.societies-list'), 404);
        } else {
            app(SocietyService::class)->authorize(auth()->user(), (int) $this->society);
        }

        return $this->societies->firstWhere('id', $this->society) ?? abort(404);
    }

    #[Computed]
    public function canManageMembers(): bool
    {
        return app(SocietyService::class)->canManageMembers(auth()->user(), $this->active);
    }

    #[Computed]
    public function canAppoint(): bool
    {
        return app(SocietyService::class)->canAppoint(auth()->user(), $this->active);
    }

    /**
     * The offices this account may fill - every office for a current leader,
     * only the president and secretary for a former one handing over.
     *
     * @return array<int, SocietyOfficerEnum>
     */
    #[Computed]
    public function appointableRoles(): array
    {
        return app(SocietyService::class)->appointableRoles(auth()->user(), $this->active);
    }

    #[Computed]
    public function leads(): bool
    {
        return app(SocietyService::class)->leads(auth()->user(), $this->active);
    }

    #[Computed]
    public function previousExecutive(): Collection
    {
        return app(SocietyService::class)->previousExecutive($this->active);
    }

    #[Computed]
    public function canDelegate(): bool
    {
        return app(SocietyService::class)->canDelegate(auth()->user(), $this->active);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // LISTS

    #[Computed]
    public function members()
    {
        return $this->active->members()
            ->with('user:id,name,member_number,email,phone_number,phone_dial_code,vocation,zone_id,avatar', 'user.zone:id,name', 'movedTo:id,name')
            ->when($this->standing === 'roll', fn ($query) => $query->onRoll())
            ->when($this->standing !== 'roll' && $this->standing !== 'all', fn ($query) => $query->where('membership_status', (int) $this->standing))
            ->when($this->search, fn ($query) => $query->whereHas('user', fn ($query) => $query
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('member_number', 'like', '%'.$this->search.'%')))
            ->join('users', 'users.id', '=', 'society_members.user_id')
            ->orderBy('users.name')
            ->select('society_members.*')
            ->paginate(25);
    }

    #[Computed]
    public function executive(): Collection
    {
        return app(SocietyService::class)->currentExecutive($this->active);
    }

    #[Computed]
    public function pastOfficers(): Collection
    {
        return $this->active->officers()->past()->with('user:id,name,member_number')->orderByDesc('ends_on')->limit(50)->get();
    }

    #[Computed]
    public function notices(): Collection
    {
        return $this->active->notices()->with('original')->latest('id')->limit(30)->get();
    }

    #[Computed]
    public function otherSocieties(): Collection
    {
        // A zone member moves on to another zone, a society member to another society.
        return Society::query()->active()->whereKeyNot($this->society)
            ->when($this->active->isZone(), fn ($query) => $query->zonesOnly(), fn ($query) => $query->societiesOnly())
            ->orderBy('name')->get(['id', 'name']);
    }

    public function updatedSociety(): void
    {
        unset($this->active, $this->members, $this->executive, $this->pastOfficers, $this->previousExecutive, $this->notices, $this->canManageMembers, $this->canAppoint, $this->appointableRoles, $this->leads, $this->canDelegate);
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStanding(): void
    {
        $this->resetPage();
    }

    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        match ($slot) {
            'member' => $this->newMemberId = $id,
            'officer' => $this->appointeeId = $id,
            default => null,
        };
    }

    #[On('personCleared')]
    public function whenPersonCleared(string $slot): void
    {
        match ($slot) {
            'member' => $this->newMemberId = null,
            'officer' => $this->appointeeId = null,
            default => null,
        };
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE ROLL

    public function startAddMember(): void
    {
        $this->respondError(__('Only the officers trusted with the roster can add members.'), ! $this->canManageMembers);

        $this->reset('newMemberId', 'onProbation');
        $this->joinedOn = kParishNow()->toDateString();
        $this->resetValidation();

        Flux::modal('addMemberModal')->show();
    }

    public function addMember(): bool
    {
        $this->respondError(__('Only the officers trusted with the roster can add members.'), ! $this->canManageMembers);

        $this->validate([
            'newMemberId' => ['required', 'integer', 'exists:users,id'],
            'joinedOn' => ['nullable', 'date', 'before_or_equal:today'],
            'onProbation' => ['boolean'],
        ], ['newMemberId.required' => __('Find the person first, or add them to the register.')]);

        $result = app(SocietyService::class)->addMember($this->active, User::query()->findOrFail($this->newMemberId), auth()->user(), $this->joinedOn, probation: $this->onProbation);
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        Flux::modal('addMemberModal')->close();
        unset($this->members);

        return $this->respondSuccess(__(':name added to :society.', ['name' => $result->user->name, 'society' => $this->active->name]));
    }

    public function startStanding(int $memberId): void
    {
        $this->respondError(__('Only the officers trusted with the roster can change a member\'s standing.'), ! $this->canManageMembers);

        $member = $this->active->members()->findOrFail($memberId);

        $this->standingFor = $member->id;
        $this->newStatus = $member->membership_status->value;
        $this->movedTo = $member->moved_to_society_id;
        $this->statusNote = (string) $member->status_note;
        $this->resetValidation();

        Flux::modal('standingModal')->show();
    }

    public function saveStanding(): bool
    {
        $this->respondError(__('Only the officers trusted with the roster can change a member\'s standing.'), ! $this->canManageMembers);

        $this->validate([
            'newStatus' => ['required', Rule::enum(StatusMembership::class)],
            'movedTo' => ['nullable', 'integer', 'exists:societies,id'],
            'statusNote' => ['nullable', 'string', 'max:255'],
        ]);

        $member = $this->active->members()->findOrFail($this->standingFor);
        $status = StatusMembership::from($this->newStatus);

        $reason = app(SocietyService::class)->changeStanding($member, $status, auth()->user(), $status->isNonMember() ? $this->movedTo : null, $this->statusNote);
        $this->respondError(__($reason ?? ''), $reason !== null);

        Flux::modal('standingModal')->close();
        unset($this->members);

        return $this->respondSuccess(__('Standing updated.'));
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE EXECUTIVE

    public function startAppoint(): void
    {
        $this->respondError(__('Only the society\'s president or secretary, or the parish, can appoint its officers.'), ! $this->canAppoint);

        $this->reset('appointeeId', 'appointManages');
        $this->appointRole = $this->appointableRoles[0]->value;
        $this->appointFrom = kParishNow()->toDateString();
        $this->resetValidation();

        Flux::modal('appointModal')->show();
    }

    public function appoint(): bool
    {
        $this->validate([
            'appointeeId' => ['required', 'integer', 'exists:users,id'],
            'appointRole' => ['required', Rule::enum(SocietyOfficerEnum::class)],
            'appointFrom' => ['required', 'date'],
        ], ['appointeeId.required' => __('Find the person first, or add them to the register.')]);

        $result = app(SocietyService::class)->appoint(
            $this->active,
            User::query()->findOrFail($this->appointeeId),
            SocietyOfficerEnum::from($this->appointRole),
            $this->appointFrom,
            auth()->user(),
            $this->appointManages,
        );
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        Flux::modal('appointModal')->close();
        unset($this->executive, $this->pastOfficers, $this->previousExecutive, $this->members, $this->appointableRoles, $this->leads, $this->canDelegate);

        return $this->respondSuccess(__(':name appointed :role.', ['name' => $result->user->name, 'role' => $result->officer_role->label()]));
    }

    public function startStandDown(int $officerId): void
    {
        $this->active->officers()->findOrFail($officerId);

        $this->standDownId = $officerId;
        $this->standDownOn = kParishNow()->toDateString();

        Flux::modal('standDownModal')->show();
    }

    public function standDown(): bool
    {
        $this->validate(['standDownOn' => ['required', 'date']]);

        $office = $this->active->officers()->findOrFail($this->standDownId);

        $reason = app(SocietyService::class)->endTerm($office, $this->standDownOn, auth()->user());
        $this->respondError(__($reason ?? ''), $reason !== null);

        Flux::modal('standDownModal')->close();
        unset($this->executive, $this->pastOfficers, $this->previousExecutive);

        return $this->respondSuccess(__('Term ended.'));
    }

    public function retirePrevious(): bool
    {
        $result = app(SocietyService::class)->retirePreviousExecutive($this->active, auth()->user());
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        unset($this->executive, $this->pastOfficers, $this->previousExecutive);

        return $this->respondSuccess(trans_choice(':count officer of the previous executive retired.|:count officers of the previous executive retired.', $result));
    }

    public function toggleManages(int $officerId): bool
    {
        $office = $this->active->officers()->current()->findOrFail($officerId);

        $reason = app(SocietyService::class)->setManagesMembers($office, ! $office->can_manage_members, auth()->user());
        $this->respondError(__($reason ?? ''), $reason !== null);

        unset($this->executive);

        return $this->respondSuccess($office->can_manage_members ? __(':name can now manage the roster.', ['name' => $office->user->name]) : __(':name no longer manages the roster.', ['name' => $office->user->name]));
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // NOTICES

    public function submitNotice(int $id): bool
    {
        abort_if($this->asParish, 404);

        $record = $this->active->notices()->findOrFail($id);

        $this->respondError(__('Only a draft or a returned notice can be submitted.'), ! \in_array($record->status, [StatusNotice::DRAFT, StatusNotice::REJECTED], true));

        $record->status = StatusNotice::SUBMITTED;
        $record->save();

        unset($this->notices);

        return $this->respondSuccess(__('Submitted for review.'));
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-heading font-bold">{{ $this->active->name }}</flux:heading>
        </div>
        @if ($asParish)
            @if ($this->active->isZone())
                <flux:button :href="route('admin.parish.zones')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to zones') }}</flux:button>
            @else
                <flux:button :href="route('admin.parish.societies')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('Back to societies') }}</flux:button>
            @endif
        @elseif ($this->societies->count() > 1)
            <div class="w-full max-w-xs">
                <flux:select wire:model.live="society" :label="__('Society')">
                    @foreach ($this->societies as $item)
                        <flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    <flux:radio.group wire:model.live="tab" variant="segmented" class="w-fit max-w-full overflow-x-auto">
        <flux:radio value="members" :label="__('Members')" />
        <flux:radio value="executive" :label="__('Executive')" />
        <flux:radio value="accounts" :label="__('Accounts')" />
        <flux:radio value="inventory" :label="__('Inventory')" />
        @unless ($asParish)
            <flux:radio value="notices" :label="__('Announcements')" />
        @endunless
    </flux:radio.group>

    @if ($tab === 'members')
        <flux:card class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div class="grid flex-1 gap-3 sm:grid-cols-2 sm:max-w-xl">
                    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name or member number')" />
                    <flux:select wire:model.live="standing">
                        <flux:select.option value="roll">{{ __('On the roll') }}</flux:select.option>
                        @foreach (StatusMembership::ordered() as $case)
                            <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                        @endforeach
                        <flux:select.option value="all">{{ __('Everyone, ever') }}</flux:select.option>
                    </flux:select>
                </div>
                @if ($this->canManageMembers)
                    <flux:button variant="primary" icon="plus" wire:click="startAddMember">{{ __('Add member') }}</flux:button>
                @endif
            </div>

            @if ($this->members->isEmpty())
                <x-parish.empty icon="user-group" :title="__('Nobody matches')" class="border-none bg-transparent" />
            @else
                <flux:table :paginate="$this->members">
                    <flux:table.columns>
                        <flux:table.column>{{ __('Name') }}</flux:table.column>
                        @if ($this->canManageMembers)
                            <flux:table.column>{{ __('Phone') }}</flux:table.column>
                            <flux:table.column>{{ __('Zone') }}</flux:table.column>
                        @endif
                        <flux:table.column>{{ __('Joined') }}</flux:table.column>
                        <flux:table.column>{{ __('Standing') }}</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->members as $row)
                            <flux:table.row wire:key="member-{{ $row->id }}">
                                <flux:table.cell>
                                    <span class="font-medium">{{ $row->user->name }}</span>
                                    <span class="block text-xs text-slate-500">{{ $row->user->member_number }}@unless ($row->user->vocation->isLaity()) · {{ $row->user->vocation->label() }}@endunless</span>
                                </flux:table.cell>
                                @if ($this->canManageMembers)
                                    <flux:table.cell>{{ $row->user->phoneInternational() ?? '—' }}</flux:table.cell>
                                    <flux:table.cell>{{ $row->user->zone?->name ?? '—' }}</flux:table.cell>
                                @endif
                                <flux:table.cell class="whitespace-nowrap">{{ $row->joined_on?->format('M Y') ?? '—' }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$row->membership_status->color()">{{ $row->membership_status->label() }}</flux:badge>
                                    @if ($row->movedTo)<span class="block text-xs text-slate-500">{{ __('to :society', ['society' => $row->movedTo->name]) }}</span>@endif
                                </flux:table.cell>
                                <flux:table.cell class="text-right">
                                    @if ($this->canManageMembers)
                                        <flux:button size="sm" variant="ghost" icon="adjustments-horizontal" wire:click="startStanding({{ $row->id }})" :aria-label="__('Change standing')" />
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>
    @elseif ($tab === 'executive')
        <flux:card class="space-y-4">
            {{-- The handover rules (who appoints whom) are SocietyService's; the
                 page only offers what it allows. --}}
            @if ($this->canAppoint)
                <div class="flex justify-end">
                    <flux:button variant="primary" icon="user-plus" wire:click="startAppoint">{{ __('Appoint officer') }}</flux:button>
                </div>
            @endif

            @if ($this->leads && $this->previousExecutive->isNotEmpty())
                <flux:callout icon="arrow-path" color="amber">
                    <flux:callout.heading>{{ __('The previous executive is still serving') }}</flux:callout.heading>
                    <flux:callout.text>{{ $this->previousExecutive->map(fn ($office) => $office->user?->name.' ('.$office->officer_role->label().')')->implode(', ') }}</flux:callout.text>
                    <x-slot name="actions">
                        <flux:button size="sm" wire:click="retirePrevious" wire:confirm="{{ __('End the terms of everybody who served before the current president? They stay on the record as past officers.') }}">{{ __('Retire previous executive') }}</flux:button>
                    </x-slot>
                </flux:callout>
            @endif

            @if ($this->executive->isEmpty())
                <flux:text>{{ __('No officers are serving at the moment.') }}</flux:text>
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($this->executive as $office)
                        @php($roster = $office->officer_role->carriesSociety() || $office->can_manage_members)
                        <div class="space-y-2" wire:key="office-{{ $office->id }}">
                            <x-parish.contact-card :contact="$office->user->contactCard($office->officer_role->label().' · '.$office->termLabel())" />
                            @if ($roster || $this->canDelegate || $this->leads)
                                <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                                    @if ($this->canDelegate && ! $office->officer_role->carriesSociety())
                                        <flux:switch :checked="$office->can_manage_members" wire:click="toggleManages({{ $office->id }})" :label="__('Manages the roster')" />
                                    @elseif ($roster)
                                        <flux:badge size="sm" color="lime">{{ __('Manages the roster') }}</flux:badge>
                                    @else
                                        <span></span>
                                    @endif
                                    @if ($this->leads)
                                        <flux:button size="sm" variant="ghost" wire:click="startStandDown({{ $office->id }})">{{ __('End term') }}</flux:button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($this->pastOfficers->isNotEmpty())
                <flux:heading size="sm" class="pt-2">{{ __('Past officers') }}</flux:heading>
                <div class="divide-y divide-slate-200 text-sm dark:divide-white/10">
                    @foreach ($this->pastOfficers as $office)
                        <div class="flex justify-between gap-3 py-2" wire:key="past-{{ $office->id }}">
                            <span>{{ $office->user?->name }} <span class="text-slate-500">· {{ $office->officer_role->label() }}</span></span>
                            <span class="whitespace-nowrap text-slate-500">{{ $office->termLabel() }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </flux:card>
    @elseif ($tab === 'accounts')
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Bank accounts') }}</flux:heading>
            <livewire:livewire.bank-accounts :owner-type="$this->active->getMorphClass()" :owner-id="$this->active->id" wire:key="society-accounts-{{ $society }}" />
        </flux:card>
    @elseif ($tab === 'inventory')
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Inventory') }}</flux:heading>
            <livewire:livewire.inventory :owner-type="$this->active->getMorphClass()" :owner-id="$this->active->id" wire:key="society-inventory-{{ $society }}" />
        </flux:card>
    @else
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between gap-3">
                <flux:text>{{ __('Announcements go live once the parish approves them.') }}</flux:text>
                <flux:button variant="primary" icon="plus" :href="route('user.society.notice.create', $this->active->id)" wire:navigate class="shrink-0">{{ __('New announcement') }}</flux:button>
            </div>
            @forelse ($this->notices as $row)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 dark:border-white/10" wire:key="notice-{{ $row->id }}">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $row->title }} @if ($row->revision_of)<span class="text-xs text-slate-500">({{ __('revision') }})</span>@endif</p>
                        @if ($row->status->isRejected() && $row->review_note)<p class="text-sm text-red-700 dark:text-red-300">{{ __('Returned:') }} {{ $row->review_note }}</p>@endif
                    </div>
                    <div class="flex items-center gap-2">
                        <x-parish.status :enum="$row->status" />
                        @if (! $row->status->isSubmitted() && ! $row->status->isArchived())
                            <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('user.society.notice.edit', [$this->active->id, $row->id])" wire:navigate :aria-label="__('Edit')" />
                        @endif
                        @if ($row->status->isDraft() || $row->status->isRejected())
                            <flux:button size="sm" wire:click="submitNotice({{ $row->id }})">{{ __('Submit') }}</flux:button>
                        @endif
                    </div>
                </div>
            @empty
                <x-parish.empty icon="megaphone" :title="__('No announcements yet')" class="border-none bg-transparent" />
            @endforelse
        </flux:card>
    @endif

    <flux:modal name="addMemberModal" class="md:w-xl">
        <form wire:submit="addMember" class="space-y-4">
            <flux:heading size="lg">{{ __('Add a member to :society', ['society' => $this->active->name]) }}</flux:heading>
            @if ($this->active->isZone())
                <flux:callout icon="information-circle" variant="secondary">
                    <flux:callout.text>{{ __('A person lives in one zone. Adding them here moves them out of the zone they are in now.') }}</flux:callout.text>
                </flux:callout>
            @endif
            <livewire:livewire.person-picker slot="member" wire:key="picker-member-{{ $society }}" />
            <flux:error name="newMemberId" />
            @unless ($this->active->isZone())
                <flux:input type="date" wire:model="joinedOn" :max="kParishNow()->toDateString()" :label="__('Joined on')" />
            @endunless
            <flux:checkbox wire:model="onProbation" :label="__('Start on probation')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Add member') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="standingModal" class="md:w-lg">
        <form wire:submit="saveStanding" class="space-y-4">
            <flux:heading size="lg">{{ __('Change standing') }}</flux:heading>
            <flux:select wire:model.live="newStatus" :label="__('Standing')">
                @foreach (StatusMembership::ordered() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            @if (StatusMembership::tryFrom((int) $newStatus)?->isNonMember())
                <flux:select wire:model="movedTo" :label="__('Moved on to (optional)')" :description="__('They are added to that society\'s roll at the same time.')">
                    <flux:select.option value="">{{ __('Not to another society') }}</flux:select.option>
                    @foreach ($this->otherSocieties as $item)
                        <flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:input wire:model="statusNote" :label="__('Note')" :placeholder="__('e.g. Turned 40; moved on to the CMO')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="appointModal" class="md:w-xl">
        <form wire:submit="appoint" class="space-y-4">
            <flux:heading size="lg">{{ __('Appoint an officer') }}</flux:heading>
            <livewire:livewire.person-picker slot="officer" wire:key="picker-officer-{{ $society }}" />
            <flux:error name="appointeeId" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="appointRole" :label="__('Office')">
                    @foreach ($this->appointableRoles as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="date" wire:model="appointFrom" :label="__('From')" />
            </div>
            @unless (SocietyOfficerEnum::tryFrom($appointRole)?->carriesSociety())
                <flux:switch wire:model="appointManages" :label="__('May manage the roster')" :description="__('See contact details and add members.')" />
            @endunless
            <flux:text size="sm">{{ __('Whoever holds this office now has their term ended the day before.') }}</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Appoint') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="standDownModal" class="md:w-md">
        <form wire:submit="standDown" class="space-y-4">
            <flux:heading size="lg">{{ __('End this term') }}</flux:heading>
            <flux:input type="date" wire:model="standDownOn" :label="__('Last day in office')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('End term') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
