<?php

use App\Enums\GateAccessEnum;
use App\Enums\StatusUser;
use App\Enums\VocationEnum;
use App\Models\Society;
use App\Models\User;
use App\Models\Zone;
use App\Services\ImpersonationService;
use App\Services\OutstationService;
use App\Traits\WithDataTable;
use App\Traits\WithUserRoleManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithDataTable, WithPagination, WithUserRoleManager;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $accountStatus = '';

    #[Url]
    public string $society = '';

    #[Url]
    public string $zone = '';

    /** "parish", an outstation's id, or "" for every church. */
    #[Url]
    public string $church = '';

    #[Url]
    public string $vocation = '';

    public function mount(): void
    {
        kSetSiteTitle('users', 'users-list');
        $this->setPageGate('users.users-list');
    }

    /**
     * Adding a parishioner starts with finding them. The picker searches the
     * register first and only then offers to add somebody new; either way the
     * answer opens that person's account, where everything else is set.
     */
    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): mixed
    {
        if ($slot !== 'register') {
            return null;
        }

        return $this->redirectRoute('admin.user', User::query()->findOrFail($id), navigate: true);
    }

    /**
     * Someone was added with "add another" ticked: the modal stays open for the
     * next person, and the listing and its counts take in the one just added.
     */
    #[On('personAdded')]
    public function whenPersonAdded(int $id, string $slot): void
    {
        if ($slot === 'register') {
            unset($this->users, $this->metrics);
        }
    }

    /**
     * The listing as a table, for WithDataTable.
     */
    protected function tableColumns(): array
    {
        return [
            'name' => $this->columnMaker('Member', locked: true, sortable: true),
            'member_number' => $this->columnMaker('Member no.', sortable: true),
            'vocation' => $this->columnMaker('Vocation'),
            'phone_number' => $this->columnMaker('Phone'),
            'user_type' => $this->columnMaker('Type'),
            'status' => $this->columnMaker('Status', sortable: true),
            'created_at' => $this->columnMaker('Joined', sortable: true),
        ];
    }

    protected function tableQuery(): Builder
    {
        $query = User::query()
            ->users()
            ->when($this->search !== '', fn (Builder $inner) => $inner->searchMacro(['name', 'member_number', 'email', 'phone_number'], $this->search))
            ->when($this->accountStatus !== '', fn (Builder $inner) => $inner->where('status', $this->accountStatus))
            // On the society's roll now - a member who left or moved on is not counted.
            ->when($this->society !== '', fn (Builder $inner) => $inner->whereHas('memberships', fn (Builder $membership) => $membership->where('society_id', $this->society)->onRoll()))
            ->when($this->zone !== '', fn (Builder $inner) => $inner->where('zone_id', $this->zone))
            ->when($this->vocation !== '', fn (Builder $inner) => $inner->where('vocation', $this->vocation))
            ->when($this->church !== '', fn (Builder $inner) => app(OutstationService::class)->whereChurch($inner, $this->church));

        return $this->applyDateRange($query);
    }

    protected function tableSubject(): string
    {
        return 'members';
    }

    /**
     * The filters, for the chips that take them off again.
     */
    protected function tableFilters(): array
    {
        return [
            'search' => $this->filterMaker('Search'),
            'accountStatus' => $this->filterMaker('Status', StatusUser::forSelect()),
            'society' => $this->filterMaker('Society', $this->societyOptions),
            'zone' => $this->filterMaker('Zone', $this->zoneOptions),
            'church' => $this->filterMaker('Church', $this->churchOptions),
            'vocation' => $this->filterMaker('Vocation', VocationEnum::forSelect()),
        ];
    }

    protected function tableDateLabel(): string
    {
        return 'Joined';
    }

    protected function tableExportValue(Model $item, string $column): mixed
    {
        return match ($column) {
            'created_at' => $item->createdAtHuman(),
            default => $this->defaultExportValue($item, $column),
        };
    }

    protected function afterBulkAction(): void
    {
        unset($this->users, $this->metrics);
    }

    protected function tablePerPage(): int
    {
        return 12;
    }

    public function updatedSearch(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updatedAccountStatus(): void
    {
        $this->clearSelection();
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (\in_array($property, ['society', 'zone', 'vocation', 'church'], true)) {
            $this->clearSelection();
            $this->resetPage();
        }
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function societyOptions(): array
    {
        return Society::query()->societiesOnly()->inFlowOrder()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function zoneOptions(): array
    {
        return Zone::query()->inFlowOrder()->get()->mapWithKeys(fn (Zone $zone) => [$zone->id => $zone->label()])->all();
    }

    /**
     * Empty while the parish has no outstations, and then no church filter shows.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function churchOptions(): array
    {
        return app(OutstationService::class)->churchOptions();
    }

    #[Computed]
    public function users()
    {
        return $this->applySort($this->tableQuery(), 'created_at')->paginate($this->tablePerPage());
    }

    /**
     * @return iterable<int, \Illuminate\Database\Eloquent\Model>
     */
    protected function tableRows(): iterable
    {
        return $this->users;
    }

    #[Computed]
    public function statusOptions(): array
    {
        return StatusUser::forSelect();
    }

    #[Computed]
    public function metrics(): array
    {
        $base = fn () => User::query()->users();

        $total = $base()->count();
        $active = $base()->where('status', StatusUser::ACTIVE)->count();
        $unverified = $base()->whereNull('email_verified_at')->count();

        return [
            $this->metricMaker('Total users', $total, 'users', tone: 'sky'),
            $this->metricMaker('Active accounts', $active, 'check-badge', tone: 'emerald'),
            $this->metricMaker('Unverified email', $unverified, 'envelope'),
        ];
    }

    /**
     * Sign in as this member to see what they see.
     *
     * Full access to the members listing, which is the same bar as deleting one: the
     * two are comparably powerful, and the button being hidden stops nobody who can
     * open a console.
     */
    public function impersonate(User $user)
    {
        $this->checkGate(GateAccessEnum::FULL);

        $service = app(ImpersonationService::class);

        $reason = $service->blockedReason($user);
        $this->respondError($reason ?? '', if: $reason !== null);

        // A full redirect rather than a Livewire one: the session's identity changes
        // here, and every gate, nav tree and shared view binding is resolved from it.
        return redirect()->to($service->start($user));
    }

    protected function afterRoleChange(): void
    {
        unset($this->users, $this->metrics);
    }
};
?>

<div class="space-y-6">
    <section class="grid gap-4 sm:grid-cols-3" aria-label="Member metrics">
        @foreach ($this->metrics as $metric)
            <x-dashboard.stat-card :metric="$metric" />
        @endforeach
    </section>

    <flux:card class="space-y-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <flux:heading level="2" size="lg">Members</flux:heading>
                <flux:text class="mt-1">Everyone on the parish register.</flux:text>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row">
                <flux:input
                    class="sm:min-w-60"
                    wire:model.live.debounce.350ms="search"
                    placeholder="Search name, member no., email or phone"
                    icon="magnifying-glass"
                />
                <x-dashboard.gate.button :gate="$pageGate" :level="$gateCreate" variant="primary" icon="user-plus" x-on:click="$flux.modal('registerModal').show()">Add parishioner</x-dashboard.gate.button>
                <flux:select wire:model.live="accountStatus">
                    <option value="">All statuses</option>
                    @foreach ($this->statusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
                <x-form.date-field
                    mode="range"
                    wire:model.live="dateFrom"
                    end-model="dateTo"
                    with-presets
                    label="Joined between"
                    class="sm:w-72"
                />
                <flux:select wire:model.live="society" :label="__('Society')" class="sm:w-56">
                    <option value="">{{ __('All societies') }}</option>
                    @foreach ($this->societyOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="zone" :label="__('Zone')" class="sm:w-40">
                    <option value="">{{ __('All zones') }}</option>
                    @foreach ($this->zoneOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </flux:select>
                @if ($this->churchOptions)
                    <flux:select wire:model.live="church" :label="__('Church')" class="sm:w-48">
                        <option value="">{{ __('Every church') }}</option>
                        @foreach ($this->churchOptions as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:select wire:model.live="vocation" :label="__('Vocation')" class="sm:w-44">
                    <option value="">{{ __('All vocations') }}</option>
                    @foreach (VocationEnum::forSelect() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </flux:select>
            </div>

            <x-table.column-manager :columns="$this->tableColumnList" />
        </div>

        <x-table.active-filters :filters="$this->tableActiveFilters" />

        <x-table.bulk-bar
            :count="$this->selectedCount"
            :total="$this->tableTotalCount"
            :matching="$selectMatching"
            :columns="$this->tableExportOptions"
            subject="members"
        />

        <flux:table :paginate="$this->users">
            <x-table.columns
                :columns="$this->tableColumnList"
                :sort="$sortColumn"
                :direction="$sortDirection"
                selectable
                actions
            />

            <x-table.rows :columns="$this->tableColumnList">
                @forelse ($this->users as $item)
                    <flux:table.row wire:key="member-{{ $item->id }}">
                        <x-table.select :id="$item->id" />

                        {{-- The member's own row opens their record, so the name is
                             the link rather than a button at the far end of it. --}}
                        <x-table.cell column="name" :href="route('admin.user', $item)">
                            <div class="flex items-center gap-3">
                                <x-dashboard.avatar :user="$item" />
                                <div class="min-w-0">
                                    <div class="font-medium">{{ $item->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $item->email }}</div>
                                </div>
                            </div>
                        </x-table.cell>

                        <x-table.cell column="member_number" class="tabular-nums"><x-util.copy :value="$item->member_number" :label="__('Copy member number')" /></x-table.cell>
                        <x-table.cell column="vocation">{{ $item->vocation->label() }}</x-table.cell>
                        <x-table.cell column="phone_number">{{ $item->phoneInternational() ?: '—' }}</x-table.cell>

                        <x-table.cell column="user_type">
                            <flux:badge size="sm" color="zinc">{{ $item->user_type->label() }}</flux:badge>
                        </x-table.cell>

                        <x-table.cell column="status">
                            <x-util.e-badge :enum="$item->status" />
                        </x-table.cell>

                        <x-table.cell column="created_at">{{ $item->createdAtHuman() }}</x-table.cell>

                        <x-table.cell>
                            <flux:dropdown position="right" align="start">
                                <flux:button icon="ellipsis-vertical" variant="ghost" size="sm" />
                                <flux:menu>
                                    <flux:menu.item
                                        icon="eye"
                                        :href="route('admin.user', $item)"
                                        wire:navigate
                                    >
                                        View profile
                                    </flux:menu.item>

                                    {{-- A member's uploads are private and absent from the
                                         admin library, so this is the only way in. --}}
                                    <x-dashboard.gate.menu-item
                                        gate="content.image-library"
                                        level="view"
                                        icon="photo"
                                        :href="route('admin.user-image-library', $item)"
                                        wire:navigate
                                    >
                                        Image library
                                    </x-dashboard.gate.menu-item>

                                    <flux:menu.separator />

                                    {{-- Signing in as somebody is the strongest thing on
                                         this menu, so it asks for full access and the
                                         method checks again behind it. --}}
                                    <x-dashboard.gate.menu-item
                                        :gate="$pageGate"
                                        :level="$gateFull"
                                        icon="eye"
                                        wire:click="impersonate({{ $item->id }})"
                                        wire:confirm="View the site as {{ $item->name }}? Everything you do will be recorded against your own account."
                                    >
                                        View as this member
                                    </x-dashboard.gate.menu-item>

                                    <flux:menu.separator />

                                    {{-- Moving an account between workspaces is handing out
                                         access, so this asks for full access to Users — the
                                         gate the lockout guard protects. --}}
                                    <x-dashboard.gate.menu-item
                                        gate="users"
                                        level="full"
                                        icon="shield-check"
                                        wire:click="openRoleManager({{ $item->id }})"
                                    >
                                        Manage access
                                    </x-dashboard.gate.menu-item>
                                </flux:menu>
                            </flux:dropdown>
                        </x-table.cell>
                    </flux:table.row>
                @empty
                    <x-table.empty
                        :columns="$this->tableColumnList"
                        selectable
                        actions
                        label="Members"
                        icon="users"
                        text="No members match the current filters."
                    />
                @endforelse
            </x-table.rows>
        </flux:table>
    </flux:card>

    <x-dashboard.role.modal
        :user="$this->roleUser"
        :roles="$this->assignableRoles"
        :type="$this->pendingAccountType"
        :blocked="$this->accessBlockedReason"
    />
    <flux:modal name="registerModal" class="md:w-xl">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Add a parishioner</flux:heading>
                <flux:text class="mt-1">Search first - they may already be on the register, perhaps through a society.</flux:text>
            </div>
            <livewire:livewire.person-picker slot="register" :offer-another="true" />
        </div>
    </flux:modal>
</div>
