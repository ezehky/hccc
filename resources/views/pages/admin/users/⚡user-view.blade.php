<?php

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusMembership;
use App\Enums\StatusUser;
use App\Enums\VocationEnum;
use App\Models\HarvestCommitteeMember;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Zone;
use App\Rules\PhoneRule;
use App\Services\ActivityLogService;
use App\Services\GateService;
use App\Services\ImpersonationService;
use App\Services\MemberService;
use App\Services\PasswordSecurityService;
use App\Services\UserService;
use App\Traits\WithGateManager;
use App\Traits\WithGateProps;
use App\Traits\WithUserRoleManager;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    use WithGateManager, WithGateProps, WithUserRoleManager;

    public User $user;

    public string $name = '';

    public ?string $email = null;

    // The person's place in the parish. Not sign-in details, but kept on the
    // same form because the parish office corrects them at the same time.
    public string $vocation = 'laity';

    public ?int $zone_id = null;

    public bool $sent_forth = false;

    public ?string $sent_forth_to = null;

    public ?string $phone_number = null;

    public ?string $phone_dial_code = null;

    public ?string $phone_iso2 = null;

    public bool $status = true;

    public ?string $password = null;

    /** @var array<string, bool> */
    public array $profileSettings = [];

    public function mount(): void
    {
        $this->user->load(['userProfile', 'roles', 'zone']);

        // The access modal always targets the account being viewed.
        $this->openRoleManagerState();

        kSetSiteTitle('users', $this->listKey(), $this->user->name, format: false);
        $this->setPageGate('users');
    }

    /**
     * Does this account have a gated workspace at all?
     *
     * Only an administrator does. There is nothing to override a member's access
     * over, because the member workspace is not gated.
     */
    #[Computed]
    public function isAdminAccount(): bool
    {
        return $this->user->user_type->carriesRole();
    }

    /**
     * Every gate with the level this account actually ends up at, and whether that
     * level came from the role or from an override on the account.
     *
     * @return array<int, array{label: string, child: bool, level: GateAccessEnum, overridden: bool}>
     */
    #[Computed]
    public function gateSummary(): array
    {
        if (! $this->isAdminAccount) {
            return [];
        }

        $service = app(GateService::class);
        $overrides = $this->user->gatesArray();
        $rows = [];

        foreach ($service->resources() as $key => $resource) {
            $rows[] = [
                'label' => $resource['label'],
                'child' => false,
                'level' => $service->accessFor($this->user, $key),
                'overridden' => \array_key_exists($key, $overrides),
            ];

            foreach ($resource['children'] as $childKey => $label) {
                $rows[] = [
                    'label' => $label,
                    'child' => true,
                    'level' => $service->accessFor($this->user, $childKey),
                    'overridden' => \array_key_exists($childKey, $overrides),
                ];
            }
        }

        return $rows;
    }

    protected function afterGateChange(): void
    {
        $this->user->refresh()->load(['roles', 'userProfile']);

        unset($this->gateSummary, $this->activityLogs);
    }

    /**
     * Which listing this account belongs to, used for the title and the back link.
     */
    public function listKey(): string
    {
        return $this->user->user_type->isAdmin() ? 'admins' : 'users';
    }

    /**
     * The gate this account's own screens sit behind.
     *
     * The page itself only asks for 'users', because one screen serves both listings.
     * Every write on it asks for the narrower key, so somebody granted users alone
     * cannot edit an administrator through the account view.
     */
    public function gateKey(): string
    {
        return 'users.'.$this->listKey();
    }

    /**
     * How far this account may go on the record being viewed.
     */
    #[Computed]
    public function access(): GateAccessEnum
    {
        return kGateAccess($this->gateKey());
    }

    #[Computed]
    public function activityLogs(): Collection
    {
        return app(ActivityLogService::class)->getActivityLogsForUser($this->user, limit: 12);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // PARISH LIFE

    /**
     * Every society the person is or was in, the ones on the roll first.
     */
    #[Computed]
    public function memberships(): Collection
    {
        return $this->user->memberships()->with('society:id,name', 'movedTo:id,name')
            ->get()
            ->sortBy(fn ($membership) => [$membership->membership_status === StatusMembership::ACTIVE ? 0 : 1, $membership->society?->name])
            ->values();
    }

    /**
     * Offices held, running terms first, then the most recent past ones.
     */
    #[Computed]
    public function offices(): Collection
    {
        return $this->user->societyOffices()->with('society:id,name')
            ->orderByRaw('ends_on is not null')
            ->orderByDesc('starts_on')
            ->get();
    }

    #[Computed]
    public function committeeSeats(): Collection
    {
        return HarvestCommitteeMember::query()->where('user_id', $this->user->id)
            ->with('harvestYear:id,year')
            ->get()
            ->sortByDesc(fn ($seat) => $seat->harvestYear?->year)
            ->values();
    }

    #[Computed]
    public function recentBookings(): Collection
    {
        return $this->user->massBookings()->with('intentionType:id,name')->latest()->limit(5)->get();
    }

    /**
     * The permission switches held on the account's profile, with their copy.
     *
     * Mirrors UserService::profileDefaultSettings() — add a key in both places.
     *
     * @return array<string, array{label: string, description: string}>
     */
    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->active()->inFlowOrder()->get(['id', 'name', 'display_name']);
    }

    #[Computed]
    public function settingsCopy(): array
    {
        return [
            'can-delete-account' => [
                'label' => 'Can delete account',
                'description' => 'Remove their own account from the platform.',
            ],
        ];
    }

    public function editAccount(): void
    {
        $this->respondError(
            'You do not have access to edit this account.',
            if: ! $this->access->covers(GateAccessEnum::MODIFY),
        );

        $this->resetValidation();

        $this->name = $this->user->name;
        $this->email = $this->user->email;
        $this->vocation = $this->user->vocation->value;
        $this->zone_id = $this->user->zone_id;
        $this->sent_forth = $this->user->sent_forth_at !== null;
        $this->sent_forth_to = $this->user->sent_forth_to;
        $this->phone_number = $this->user->phone_number;
        $this->phone_dial_code = $this->user->phone_dial_code;
        $this->phone_iso2 = $this->user->phone_iso2;
        $this->status = $this->user->status->boolValue();
        $this->password = null;

        Flux::modal('accountModal')->show();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Optional for a parishioner - a child need not have one - but every
            // staff account signs in to the admin workspace by its address.
            'email' => [Rule::requiredIf($this->user->isAdmin()), 'nullable', 'email', 'max:50', Rule::unique(User::class, 'email')->ignore($this->user->id)],
            'vocation' => ['required', Rule::enum(VocationEnum::class)],
            'zone_id' => ['nullable', 'integer', Rule::exists('zones', 'id')],
            'sent_forth' => ['boolean'],
            'sent_forth_to' => ['nullable', 'string', 'max:190'],
            'phone_number' => ['nullable', 'string', 'max:20', new PhoneRule($this->phone_dial_code)],
            'phone_dial_code' => ['nullable', 'required_with:phone_number', 'string', 'max:8', 'regex:/^\+\d{1,4}$/'],
            'phone_iso2' => ['nullable', 'required_with:phone_number', 'string', 'size:2', Rule::exists('countries', 'iso2')],
            'status' => ['boolean'],
            'password' => ['nullable', 'string', 'min:5'],
        ];
    }

    public function save(): bool
    {
        $this->respondError(
            'You do not have access to edit this account.',
            if: ! $this->access->covers(GateAccessEnum::MODIFY),
        );

        $this->validate();

        // One phone, one person: told who has it rather than failing on the
        // unique index.
        $taken = app(MemberService::class)->phoneTaken($this->phone_number, $this->phone_dial_code);
        $this->respondError(
            "That phone already belongs to {$taken?->name} ({$taken?->member_number}).",
            if: $taken && $taken->id !== $this->user->id,
            field: 'phone_number',
        );

        $this->user->name = $this->name;
        $this->user->email = filled($this->email) ? strtolower($this->email) : null;

        // Stored the way the register looks it up, so the phone typed here is the
        // phone that signs in and finds the person.
        $phone = app(MemberService::class)->normalizePhone($this->phone_number, $this->phone_dial_code);
        $this->user->phone_number = $phone['phone_number'];
        // Cleared together with the number: a dialling code with nothing to dial
        // is a country the account never actually gave us.
        $this->user->phone_dial_code = $phone['phone_number'] ? $phone['phone_dial_code'] : null;
        $this->user->phone_iso2 = $phone['phone_number'] ? strtoupper((string) $this->phone_iso2) : null;

        $this->user->vocation = VocationEnum::from($this->vocation);
        $this->user->zone_id = $this->zone_id ?: null;
        // The date is kept when only the destination is corrected.
        $this->user->sent_forth_at = $this->sent_forth ? ($this->user->sent_forth_at ?? now()) : null;
        $this->user->sent_forth_to = $this->sent_forth ? ($this->sent_forth_to ?: null) : null;
        // A deletion in flight is not something this switch can express, so it
        // does not get to overwrite it. Without this, an administrator fixing a
        // typo in a name would silently cancel a scheduled deletion — and leave
        // deletion_scheduled_at behind for the sweep to act on anyway.
        if (! $this->user->status->inDeletionFlow()) {
            $this->user->status = StatusUser::tryFrom((int) $this->status);
        }

        // Captured before the assignment below, because that is the last moment the
        // hash being replaced is still readable.
        $previousPassword = $this->user->password;

        if ($this->password) {
            $this->user->password = $this->password;
        }

        $this->respondPrimary(if: $this->user->isClean());

        $logService = app(ActivityLogService::class);
        $affectedColumns = $logService->affectedColumns($this->user);

        $this->user->save();

        $logService->logActivity(
            ActivityActionEnum::USER_UPDATE,
            "user: {$this->user->name}",
            $affectedColumns,
            $this->user,
        );

        // An administrator-set password still closes off the one it replaced. History
        // that skips the passwords an admin set has holes an account can walk back
        // through, which is the same as not having it.
        if ($this->password) {
            app(PasswordSecurityService::class)->record($this->user, $previousPassword);
        }

        Flux::modal('accountModal')->close();

        unset($this->activityLogs);

        return $this->respondSuccess('Account has been successfully updated.');
    }

    /**
     * Sign in as this account to see what they see.
     *
     * Members only, and the service is what refuses an administrator — the button being
     * absent on an admin's record is a courtesy, not the boundary.
     */
    public function impersonate()
    {
        $this->checkGate(GateAccessEnum::FULL);

        $service = app(ImpersonationService::class);

        $reason = $service->blockedReason($this->user);
        $this->respondError($reason ?? '', if: $reason !== null);

        // A full redirect rather than a Livewire one: the session's identity changes
        // here, and every gate, nav tree and shared view binding is resolved from it.
        return redirect()->to($service->start($this->user));
    }

    public function editSettings(): void
    {
        $this->respondError(
            'You do not have access to edit this account.',
            if: ! $this->access->covers(GateAccessEnum::MODIFY),
        );

        $this->resetValidation();

        // Backfill any switch that was never written for this account.
        app(UserService::class, ['user' => $this->user])->runProfileSettingsUpdate();

        $this->user->load('userProfile');
        $stored = (array) ($this->user->userProfile?->settings ?? []);

        foreach (array_keys($this->settingsCopy) as $key) {
            $this->profileSettings[$key] = (bool) data_get($stored, $key, false);
        }

        Flux::modal('settingsModal')->show();
    }

    public function saveSettings(): bool
    {
        $this->respondError(
            'You do not have access to edit this account.',
            if: ! $this->access->covers(GateAccessEnum::MODIFY),
        );

        $this->validate(['profileSettings.*' => ['boolean']]);

        $profile = UserProfile::query()->firstOrNew(['user_id' => $this->user->id]);
        $settings = (array) ($profile->settings ?? []);

        foreach (array_keys($this->settingsCopy) as $key) {
            $settings[$key] = (bool) data_get($this->profileSettings, $key, false);
        }

        $profile->settings = $settings;

        $this->respondPrimary(if: $profile->isClean());

        $logService = app(ActivityLogService::class);
        $affectedColumns = $logService->affectedColumns($profile);

        $profile->save();

        $logService->logActivity(
            ActivityActionEnum::SETTINGS_UPDATE,
            "Updated profile permissions for {$this->user->name}.",
            $affectedColumns,
            $profile,
            prefixDescription: false,
        );

        Flux::modal('settingsModal')->close();

        $this->user->load('userProfile');
        unset($this->activityLogs);

        return $this->respondSuccess('Profile permissions have been saved.');
    }

    public function toggleStatus(): bool
    {
        $this->respondError(
            'You do not have access to suspend or reinstate this account.',
            if: ! $this->access->covers(GateAccessEnum::MODIFY),
        );

        $this->respondError(
            'You cannot suspend your own account.',
            if: $this->user->id === auth()->id(),
        );

        // Suspending an account that is already on its way out would read as a
        // status change and act as a cancellation. The account holder owns this
        // decision; an administrator who needs to intervene does it from the
        // deletion tools rather than from a lock button.
        $this->respondError(
            'This account is scheduled for deletion. Cancel the deletion before changing its status.',
            if: $this->user->status->inDeletionFlow(),
        );

        $this->user->status = $this->user->status->isActive() ? StatusUser::SUSPENDED : StatusUser::ACTIVE;
        $this->user->save();

        app(ActivityLogService::class)->logActivity(
            ActivityActionEnum::USER_STATUS_CHANGE,
            "Set {$this->user->name}'s account to {$this->user->status->label()}.",
            model: $this->user,
            prefixDescription: false,
        );

        unset($this->activityLogs);

        return $this->respondSuccess("Account is now {$this->user->status->label()}.");
    }

    protected function afterRoleChange(): void
    {
        $this->user->refresh()->load(['roles', 'userProfile']);

        // Re-pointed at the refreshed account, so the modal's boxes match what was
        // just written rather than what was there when it opened.
        $this->openRoleManagerState();

        unset(
            $this->isAdminAccount,
            $this->access,
            $this->activityLogs,
            $this->gateSummary,
        );
    }

    /**
     * Point the shared access modal at the account this page is about, without
     * opening it. The listings call openRoleManager(); here the subject never
     * changes, so only the state is seeded.
     */
    private function openRoleManagerState(): void
    {
        $this->roleUserId = $this->user->id;
        $this->accountType = $this->user->user_type->value;
        $this->accountRoles = $this->user->roles->pluck('id')->map(fn ($id) => (string) $id)->all();
    }
};
?>

<div class="space-y-6">
    <div>
        <flux:button
            variant="ghost"
            size="sm"
            icon="arrow-left"
            :href="route('admin.'.$this->listKey())"
            wire:navigate
        >
            Back to list
        </flux:button>
    </div>

    @if ($this->isAdminAccount && ! $user->hasLiveRole())
        <flux:callout icon="exclamation-triangle" variant="warning">
            <flux:callout.heading>This admin cannot reach anything</flux:callout.heading>
            <flux:callout.text>
                It holds no roles, or only ones that have been switched off, so it signs in to an
                empty workspace. Use <span class="font-medium">Manage access</span> to put it on a
                live role.
            </flux:callout.text>
        </flux:callout>
    @endif

    {{-- Identity --}}
    <flux:card class="space-y-6">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
            <div class="flex items-start gap-4">
                <x-dashboard.avatar :user="$user" size="lg" />
                <div class="min-w-0 space-y-2">
                    <flux:heading level="1" size="xl">{{ $user->name }}</flux:heading>
                    <div class="space-y-1 text-sm text-slate-500 dark:text-slate-400">
                        @if ($user->member_number)
                            <div class="font-medium text-slate-700 tabular-nums dark:text-slate-200">{{ $user->member_number }}</div>
                        @endif
                        <div>{{ $user->email ?: 'No email address' }}</div>
                        <div>{{ $user->phoneInternational() ?: 'No phone number' }}</div>
                        <div>
                            {{ $user->vocation->label() }}@if ($user->zone) · {{ $user->zone->label() }}@endif
                            @if ($user->sent_forth_at) · Sent forth{{ $user->sent_forth_to ? ' to '.$user->sent_forth_to : '' }}@endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <x-util.e-badge :enum="$user->status" />
                        <flux:badge size="sm" :color="$user->user_type->isAdmin() ? 'purple' : 'zinc'">
                            {{ $user->user_type->label() }}
                        </flux:badge>
                        <x-dashboard.role.badges :user="$user" />
                        @if ($user->hasVerifiedEmail())
                            <flux:badge size="sm" color="green">Email verified</flux:badge>
                        @else
                            <flux:badge size="sm" color="amber">Email unverified</flux:badge>
                        @endif
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <x-dashboard.gate.button
                    :gate="$this->gateKey()"
                    :level="$gateModify"
                    icon="pencil-square"
                    variant="primary"
                    wire:click="editAccount"
                >
                    Edit account
                </x-dashboard.gate.button>

                {{-- Handing out roles is handing out access, so this one asks for full
                     access to Users — the same gate the lockout guard protects. --}}
                <x-dashboard.gate.button
                    :gate="$pageGate"
                    :level="$gateFull"
                    icon="shield-check"
                    variant="filled"
                    wire:click="openRoleManager({{ $user->id }})"
                >
                    Manage access
                </x-dashboard.gate.button>

                {{-- Members only. An administrator cannot be impersonated at all, so the
                     control is absent rather than shown and refused. --}}
                @if ($user->isUser())
                    <x-dashboard.gate.button
                        :gate="$pageGate"
                        :level="$gateFull"
                        icon="eye"
                        variant="filled"
                        wire:click="impersonate"
                        wire:confirm="View the site as {{ $user->name }}? Everything you do will be recorded against your own account."
                    >
                        View as this member
                    </x-dashboard.gate.button>
                @endif

                {{-- A member's uploads never appear in the admin library or picker, so
                     this link is the only way an administrator reaches them.
                     Admins do not have a separate library of their own to look at. --}}
                @if ($user->isUser())
                    <x-dashboard.gate.button
                        gate="content.image-library"
                        level="view"
                        icon="photo"
                        variant="filled"
                        :href="route('admin.user-image-library', $user)"
                        wire:navigate
                    >
                        Image library
                    </x-dashboard.gate.button>
                @endif

                @unless ($user->status->inDeletionFlow())
                    <x-dashboard.gate.button
                        :gate="$this->gateKey()"
                        :level="$gateModify"
                        :icon="$user->status->isActive() ? 'lock-closed' : 'lock-open'"
                        :variant="$user->status->isActive() ? 'danger' : 'filled'"
                        x-on:click="$flux.modal('statusModal').show()"
                    >
                        {{ $user->status->isActive() ? 'Suspend' : 'Activate' }}
                    </x-dashboard.gate.button>
                @endunless
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-dashboard.mini-stat :value="$user->createdAtHuman()" label="Joined" />
            <x-dashboard.mini-stat :value="$user->last_seen_at ? $user->lastSeenAtDiffForHumans() : 'Never'" label="Last seen" />
            <x-dashboard.mini-stat :value="$user->timezone" label="Timezone" />
            <x-dashboard.mini-stat :value="$user->profileCompletion().'%'" label="Profile completion" />
        </div>
    </flux:card>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(320px,0.7fr)]">
        <div class="space-y-6">
            {{-- Parish life: the same for a member and an admin, since staff are
                 parishioners too. --}}
            <flux:card class="space-y-6">
                <div>
                    <flux:heading level="2" size="lg">{{ __('Parish life') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">{{ __('Societies, offices, the harvest committee and Mass bookings.') }}</flux:text>
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-400 uppercase">{{ __('Societies') }}</p>
                        <ul class="mt-3 space-y-2.5 text-sm">
                            @forelse ($this->memberships as $membership)
                                <li class="flex items-start justify-between gap-3" wire:key="membership-{{ $membership->id }}">
                                    <div class="min-w-0">
                                        @if ($membership->society)
                                            <a href="{{ route('admin.parish.societies.members', $membership->society_id) }}" class="font-medium text-slate-900 hover:text-brand-600 dark:text-white" wire:navigate>{{ $membership->society->name }}</a>
                                        @endif
                                        <p class="text-xs text-slate-500">
                                            @if ($membership->joined_on){{ __('Joined :date', ['date' => $membership->joined_on->format('M Y')]) }}@endif
                                            @if ($membership->movedTo) · {{ __('moved to :society', ['society' => $membership->movedTo->name]) }}@endif
                                        </p>
                                    </div>
                                    <x-parish.status :enum="$membership->membership_status" />
                                </li>
                            @empty
                                <li class="text-slate-500">{{ __('Not in any society.') }}</li>
                            @endforelse
                        </ul>
                    </div>

                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-400 uppercase">{{ __('Offices held') }}</p>
                        <ul class="mt-3 space-y-2.5 text-sm">
                            @forelse ($this->offices as $office)
                                <li class="flex items-start justify-between gap-3" wire:key="office-{{ $office->id }}">
                                    <div class="min-w-0">
                                        <p class="font-medium text-slate-900 dark:text-white">{{ $office->officer_role->label() }}</p>
                                        <p class="text-xs text-slate-500">{{ $office->society?->name }} · {{ $office->starts_on->format('Y') }}–{{ $office->ends_on?->format('Y') ?? __('now') }}</p>
                                    </div>
                                    @if ($office->ends_on === null || $office->ends_on->isFuture() || $office->ends_on->isToday())
                                        <flux:badge size="sm" color="lime">{{ __('Current') }}</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc">{{ __('Past') }}</flux:badge>
                                    @endif
                                </li>
                            @empty
                                <li class="text-slate-500">{{ __('No office held.') }}</li>
                            @endforelse
                        </ul>
                    </div>

                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-400 uppercase">{{ __('Harvest committee') }}</p>
                        <ul class="mt-3 space-y-2.5 text-sm">
                            @forelse ($this->committeeSeats as $seat)
                                <li class="flex items-center justify-between gap-3" wire:key="seat-{{ $seat->id }}">
                                    <span class="font-medium text-slate-900 dark:text-white">{{ $seat->committee_role->label() }}</span>
                                    <span class="text-xs text-slate-500">{{ __('Harvest :year', ['year' => $seat->harvestYear?->year]) }}</span>
                                </li>
                            @empty
                                <li class="text-slate-500">{{ __('Never on the committee.') }}</li>
                            @endforelse
                        </ul>
                    </div>

                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-400 uppercase">{{ __('Recent Mass bookings') }}</p>
                        <ul class="mt-3 space-y-2.5 text-sm">
                            @forelse ($this->recentBookings as $booking)
                                <li class="flex items-start justify-between gap-3" wire:key="booking-{{ $booking->id }}">
                                    <div class="min-w-0">
                                        <p class="font-medium text-slate-900 dark:text-white">{{ $booking->intentionType?->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $booking->reference }} · {{ $booking->createdAtHuman() }}</p>
                                    </div>
                                    <x-parish.status :enum="$booking->status" />
                                </li>
                            @empty
                                <li class="text-slate-500">{{ __('No Mass booked.') }}</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </flux:card>

            {{-- Activity --}}
            <flux:card>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:heading level="2" size="lg">Activity</flux:heading>
                        <flux:text class="mt-1 text-sm">What this account has done recently.</flux:text>
                    </div>
                    <flux:button
                        variant="ghost"
                        size="sm"
                        icon="arrow-top-right-on-square"
                        :href="route('admin.activity-logs', ['q' => $user->email ?? $user->name])"
                        wire:navigate
                        aria-label="View all activity logs"
                    />
                </div>

                <div class="mt-5 divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->activityLogs as $log)
                        <div class="py-3 first:pt-0 last:pb-0" wire:key="user-log-{{ $log->id }}">
                            <p class="text-sm leading-5 text-slate-700 dark:text-slate-200">{{ $log->description }}</p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $log->createdAtDiffForHumans() }}</p>
                        </div>
                    @empty
                        <div class="py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                            No activity has been recorded for this account.
                        </div>
                    @endforelse
                </div>
            </flux:card>
        </div>

        <div class="space-y-6">
            {{-- Profile --}}
            @php($profile = $user->userProfile)
            <flux:card class="space-y-4">
                <flux:heading level="2" size="lg">Profile</flux:heading>

                @php($details = [
                    'Gender' => $profile?->gender?->label(),
                    'Phone' => $user->phoneInternational(),
                    'Work' => $profile?->work,
                    'City' => $profile?->city,
                    'Postal code' => $profile?->postal_code,
                    'In Find Me' => $profile?->directory_listed ? __('Listed') : __('Not listed'),
                ])

                <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @foreach ($details as $label => $value)
                        <div class="flex items-start justify-between gap-4 py-2.5 first:pt-0 last:pb-0">
                            <dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                            <dd class="text-right font-medium text-slate-900 dark:text-white">{{ $value ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if ($profile?->bio)
                    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Bio</p>
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $profile->bio }}</p>
                    </div>
                @endif
            </flux:card>

            {{-- Workspace access. Only an administrator has any: a member's workspace
                 is not gated, so there would be nothing on this card to show. --}}
            @if ($this->isAdminAccount)
                <flux:card class="space-y-4">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <flux:heading level="2" size="lg">Workspace access</flux:heading>
                            <flux:text class="mt-1 text-sm">
                                Which admin screens this account reaches, and how far it may go inside them.
                            </flux:text>
                        </div>
                        <x-dashboard.gate.button
                            gate="users"
                            level="full"
                            variant="ghost"
                            size="sm"
                            icon="pencil-square"
                            wire:click="openAdminGates({{ $user->id }})"
                            aria-label="Edit workspace access"
                        />
                    </div>

                    @if ($user->roles->isEmpty())
                        <flux:text class="text-xs">
                            No roles, so nothing is reachable beyond the dashboard and this account's
                            own profile.
                        </flux:text>
                    @elseif (! $user->gates)
                        <flux:text class="text-xs">
                            Following {{ $user->roles->pluck('name')->join(', ', ' and ') }}
                            {{ kPluralize('role', $user->roles->count(), prepend: false) }} throughout.
                        </flux:text>
                    @endif

                    <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        @foreach ($this->gateSummary as $row)
                            <div @class([
                                'flex items-center justify-between gap-4 py-2 first:pt-0 last:pb-0',
                                'ps-4' => $row['child'],
                            ])>
                                <dt @class([
                                    'truncate',
                                    'font-medium text-slate-700 dark:text-slate-200' => ! $row['child'],
                                    'text-slate-500 dark:text-slate-400' => $row['child'],
                                ])>
                                    {{ $row['label'] }}
                                </dt>
                                <dd class="flex shrink-0 items-center gap-1.5">
                                    @if ($row['overridden'])
                                        <flux:badge size="sm" color="purple">Override</flux:badge>
                                    @endif

                                    @if ($row['level']->isNone())
                                        <flux:badge size="sm" color="zinc">No access</flux:badge>
                                    @else
                                        <flux:badge size="sm" :color="$row['level']->isFull() ? 'green' : 'blue'">
                                            {{ $row['level']->label() }}
                                        </flux:badge>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </flux:card>
            @endif

            {{-- Permissions --}}
            <flux:card class="space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:heading level="2" size="lg">Permissions</flux:heading>
                        <flux:text class="mt-1 text-sm">What this account is allowed to do.</flux:text>
                    </div>
                    <x-dashboard.gate.button
                        :gate="$this->gateKey()"
                        level="modify"
                        variant="ghost"
                        size="sm"
                        icon="pencil-square"
                        wire:click="editSettings"
                        aria-label="Edit permissions"
                    />
                </div>

                <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @foreach ($this->settingsCopy as $key => $copy)
                        <div class="flex items-center justify-between gap-4 py-2.5 first:pt-0 last:pb-0">
                            <dt class="text-slate-500 dark:text-slate-400">{{ $copy['label'] }}</dt>
                            <dd>
                                @if (data_get($profile?->settings, $key, false))
                                    <flux:badge size="sm" color="green">Allowed</flux:badge>
                                @else
                                    <flux:badge size="sm" color="red">Blocked</flux:badge>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </flux:card>
        </div>
    </div>

    <flux:modal name="accountModal" class="md:w-150">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">Edit account</flux:heading>
                <flux:text class="mt-1">Update this account's sign-in details.</flux:text>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input label="Name" wire:model="name" autofocus badge="required" />
                <flux:input type="email" label="Email" wire:model="email" :badge="$user->isAdmin() ? 'required' : null" :placeholder="$user->isAdmin() ? 'name@example.com' : 'Optional - a child need not have one'" />
                <x-form.phone-field label="Phone number" wire:model="phone_number" dial-code="phone_dial_code" iso2="phone_iso2" />
                <flux:input
                    type="password"
                    label="Password"
                    wire:model="password"
                    placeholder="Leave blank to keep current"
                    viewable
                />
            </div>

            <flux:separator text="In the parish" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select label="Vocation" wire:model="vocation">
                    @foreach (VocationEnum::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select label="Zone" wire:model="zone_id">
                    <flux:select.option value="">Not known</flux:select.option>
                    @foreach ($this->zones as $zone)
                        <flux:select.option :value="$zone->id">{{ $zone->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:switch wire:model.live="sent_forth" label="Sent forth from the parish" description="A seminarian to formation, or a member on mission. The account stays; the parish stops counting them as resident." />
            @if ($sent_forth)
                <flux:input label="Sent to" wire:model="sent_forth_to" placeholder="e.g. Seat of Wisdom Seminary, Owerri" />
            @endif

            @if ($user->status->inDeletionFlow())
                <flux:callout color="amber" icon="clock" class="text-sm">
                    <flux:callout.text>
                        This account is {{ $user->status->label(lowercase: true) }}
                        @if ($user->deletion_scheduled_at)
                            and is removed on {{ $user->deletion_scheduled_at->format('M d, Y') }}
                        @endif
                        , so its sign-in status is not editable here.
                    </flux:callout.text>
                </flux:callout>
            @else
                <flux:switch wire:model="status" label="Active account" description="Allow this account to sign in." />
            @endif

            <div class="flex justify-end gap-3">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">Save account</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="settingsModal" class="md:w-135">
        <form wire:submit="saveSettings" class="space-y-6">
            <div>
                <flux:heading size="lg">Profile permissions</flux:heading>
                <flux:text class="mt-1">
                    Control what <span class="font-medium">{{ $user->name }}</span> can do from their own dashboard.
                </flux:text>
            </div>

            <div class="space-y-4">
                @foreach ($this->settingsCopy as $key => $copy)
                    <flux:switch
                        wire:key="setting-{{ $key }}"
                        wire:model="profileSettings.{{ $key }}"
                        :label="$copy['label']"
                        :description="$copy['description']"
                    />
                @endforeach
            </div>

            <div class="flex justify-end gap-3">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">Save permissions</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-dashboard.role.modal
        :user="$this->roleUser"
        :roles="$this->assignableRoles"
        :type="$this->pendingAccountType"
        :blocked="$this->accessBlockedReason"
    />

    <x-dashboard.gate.modal
        admin
        :rows="$gateRows"
        :inheritance="$this->gateInheritance"
        :subject="$user->name"
    />

    <x-dashboard.confirm-modal
        name="statusModal"
        :title="$user->status->isActive() ? 'Suspend this account?' : 'Reactivate this account?'"
        :icon="$user->status->isActive() ? 'lock-closed' : 'lock-open'"
        :variant="$user->status->isActive() ? 'danger' : 'primary'"
        :tone="$user->status->isActive() ? 'rose' : 'emerald'"
        :confirm="$user->status->isActive() ? 'Suspend account' : 'Reactivate account'"
        wire:click="toggleStatus"
    >
        @if ($user->status->isActive())
            {{ $user->name }} is signed out of every workspace and cannot sign back in until the
            account is reactivated.
        @else
            {{ $user->name }} can sign in again with whatever access the account still carries.
        @endif
    </x-dashboard.confirm-modal>
</div>
