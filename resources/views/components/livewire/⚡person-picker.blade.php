<?php

use App\Enums\VocationEnum;
use App\Models\User;
use App\Models\Zone;
use App\Services\MemberService;
use App\Traits\WithFormResponseMessage;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Find a person, or add them if they truly are not on the register yet.
 *
 * Dropped into any form that adds a person to something - a society roll, an
 * office, the clergy, a committee:
 *
 *     <livewire:livewire.person-picker slot="member" />
 *
 * and answered on the parent with
 *
 *     #[On('personPicked')]
 *     public function whenPersonPicked(int $id, string $slot): void
 *
 * Search comes first on purpose. A phone, an email or a member number finds the
 * one account it belongs to; a name lists candidates to choose from. The "add
 * someone new" form only opens after a search, so the CWO adding a woman who is
 * already in the Legion finds her rather than making her a second account.
 */
new class extends Component
{
    use WithFormResponseMessage;

    /** Echoed back with the answer, so one screen can hold two pickers. */
    #[Locked]
    public string $slot = 'person';

    /** Only these vocations may be chosen - the clergy picker passes the ordained. */
    #[Locked]
    public array $vocations = [];

    /**
     * Offer "add another" on the new-person form. Only a screen whose whole job
     * is adding people - the register itself - passes it; a society roll or an
     * office wants the one person it asked for.
     */
    #[Locked]
    public bool $offerAnother = false;

    public string $term = '';

    public bool $adding = false;

    public bool $another = false;

    /** @var array<string, mixed> */
    public array $person = [];

    public ?int $pickedId = null;

    #[Computed]
    public function results(): Collection
    {
        $service = app(MemberService::class);

        $exact = $service->findByIdentifier($this->term);

        return ($exact ? collect([$exact]) : $service->search($this->term))
            ->when($this->vocations !== [], fn (Collection $people) => $people->filter(fn (User $user) => \in_array($user->vocation->value, $this->vocations, true)))
            ->values();
    }

    #[Computed]
    public function picked(): ?User
    {
        return $this->pickedId ? User::query()->find($this->pickedId) : null;
    }

    #[Computed]
    public function canRegister(): bool
    {
        return app(MemberService::class)->canRegister(auth()->user());
    }

    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->active()->inFlowOrder()->get(['id', 'name']);
    }

    public function updatedTerm(): void
    {
        $this->adding = false;
        unset($this->results);
    }

    public function pick(int $id): void
    {
        $user = $this->results->firstWhere('id', $id);

        if (! $user) {
            return;
        }

        $this->pickedId = $user->id;
        $this->dispatch('personPicked', id: $user->id, slot: $this->slot);
    }

    public function clear(): void
    {
        $this->reset('pickedId', 'term', 'adding', 'person');
        $this->dispatch('personCleared', slot: $this->slot);
    }

    /**
     * Open the new-person form, carrying over what was searched for: a phone
     * goes into the phone field, an email into the email, anything else is
     * taken to be the name.
     */
    public function startAdding(): void
    {
        abort_unless($this->canRegister, 404);

        $term = trim($this->term);

        $this->person = [
            'name' => filter_var($term, FILTER_VALIDATE_EMAIL) || preg_match('/^[\d\s+()-]{7,}$/', $term) ? '' : $term,
            'email' => filter_var($term, FILTER_VALIDATE_EMAIL) ? $term : '',
            'phone_number' => preg_match('/^[\d\s+()-]{7,}$/', $term) ? $term : '',
            'phone_dial_code' => MemberService::DEFAULT_DIAL_CODE,
            'phone_iso2' => 'ng',
            'vocation' => $this->vocations[0] ?? VocationEnum::LAITY->value,
            'zone_id' => null,
        ];

        $this->resetValidation();
        $this->adding = true;
    }

    public function register(): bool
    {
        abort_unless($this->canRegister, 404);

        $service = app(MemberService::class);

        $this->validate($service->personRules(), [], ['person.name' => 'name', 'person.phone_number' => 'phone']);

        if ($this->vocations !== [] && ! \in_array($this->person['vocation'], $this->vocations, true)) {
            $this->respondError(__('Choose one of the vocations offered here.'), true, field: 'person.vocation');
        }

        $taken = $service->phoneTaken($this->person['phone_number'] ?: null, $this->person['phone_dial_code'] ?: null);
        $this->respondError(__('That phone belongs to :name (:number). Search for them instead.', ['name' => $taken?->name, 'number' => $taken?->member_number]), (bool) $taken, field: 'person.phone_number');

        $user = $service->register($this->person, auth()->user());

        // Entering a family, or a society's paper roll, is one person after
        // another: the form clears for the next instead of leaving the screen.
        // The parent hears personAdded rather than personPicked, so it can
        // refresh what it shows without going to the new account.
        if ($this->offerAnother && $this->another) {
            $this->reset('pickedId', 'term', 'adding', 'person');
            unset($this->results);
            $this->dispatch('personAdded', id: $user->id, slot: $this->slot);

            return $this->respondSuccess(__(':name added to the register as :number. Add the next person.', ['name' => $user->name, 'number' => $user->member_number]));
        }

        $this->adding = false;
        $this->pickedId = $user->id;
        $this->dispatch('personPicked', id: $user->id, slot: $this->slot);

        return $this->respondSuccess(__(':name added to the register as :number.', ['name' => $user->name, 'number' => $user->member_number]));
    }
};
?>

<div class="space-y-3">
    @if ($this->picked)
        <div class="flex items-center justify-between gap-3 rounded-lg border border-brand-300 bg-brand-50 p-3 dark:border-brand-500/30 dark:bg-brand-500/10">
            <div class="flex min-w-0 items-center gap-3">
                <x-dashboard.avatar :user="$this->picked" size="sm" />
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ $this->picked->name }}</p>
                    <p class="text-xs text-slate-500">{{ $this->picked->member_number }} · {{ $this->picked->vocation->label() }}</p>
                </div>
            </div>
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clear" :aria-label="__('Choose someone else')" />
        </div>
    @else
        <flux:input wire:model.live.debounce.400ms="term" icon="magnifying-glass" :label="__('Find the person')" :placeholder="__('Phone, email, member number or name')" :description="__('Search first - they may already be on the register.')" />

        @if (mb_strlen(trim($term)) >= 2 && ! $adding)
            <div class="divide-y divide-slate-200 rounded-lg border border-slate-200 dark:divide-white/10 dark:border-white/10">
                @forelse ($this->results as $result)
                    <button type="button" wire:click="pick({{ $result->id }})" wire:key="person-{{ $result->id }}" class="flex w-full items-center gap-3 p-3 text-left hover:bg-slate-50 dark:hover:bg-white/5">
                        <x-dashboard.avatar :user="$result" size="sm" />
                        <span class="min-w-0">
                            <span class="block truncate font-medium">{{ $result->name }}</span>
                            <span class="block text-xs text-slate-500">{{ $result->member_number }} · {{ $result->vocation->label() }}@if ($result->phone_number) · {{ $result->phoneInternational() }}@endif</span>
                        </span>
                    </button>
                @empty
                    <p class="p-3 text-sm text-slate-500">{{ __('Nobody on the register matches that.') }}</p>
                @endforelse
            </div>

            @if ($this->canRegister)
                <flux:button size="sm" icon="user-plus" wire:click="startAdding">{{ __('They are not here - add a new person') }}</flux:button>
            @endif
        @endif

        @if ($adding)
            <div class="space-y-3 rounded-lg border border-slate-200 p-4 dark:border-white/10">
                <flux:heading size="sm">{{ __('New person') }}</flux:heading>
                <flux:input wire:model="person.name" :label="__('Full name')" badge="required" :placeholder="__('e.g. Ngozi Adaeze Okeke')" />
                <x-form.phone-field wire:model="person.phone_number" dial-code="person.phone_dial_code" iso2="person.phone_iso2" :label="__('Phone')" :placeholder="__('e.g. 0803 000 0000')" />
                <flux:input type="email" wire:model="person.email" :label="__('Email (optional)')" :placeholder="__('name@example.com')" :description="__('A child need not have one.')" />
                <div class="grid gap-3 sm:grid-cols-2">
                    <flux:select wire:model="person.vocation" :label="__('Vocation')">
                        @foreach (VocationEnum::cases() as $case)
                            @if ($vocations === [] || in_array($case->value, $vocations, true))
                                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                            @endif
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="person.zone_id" :label="__('Zone')">
                        <flux:select.option value="">{{ __('Not known') }}</flux:select.option>
                        @foreach ($this->zones as $zone)
                            <flux:select.option :value="$zone->id">{{ $zone->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2">
                    @if ($offerAnother)
                        <flux:checkbox wire:model="another" :label="__('Add another person after this')" class="me-auto" />
                    @endif
                    <flux:button size="sm" variant="ghost" wire:click="$set('adding', false)">{{ __('Cancel') }}</flux:button>
                    <flux:button size="sm" variant="primary" wire:click="register">{{ __('Add to the register') }}</flux:button>
                </div>
            </div>
        @endif
    @endif
</div>
