<?php

use App\Enums\PaymentVendorEnum;
use App\Models\IntentionType;
use App\Models\MassOccurrence;
use App\Services\MassBookingService;
use App\Services\MassScheduleService;
use App\Traits\WithFormResponseMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Book a Mass.
 *
 * Five steps, as in the approved design: the kind of Mass, the dates, the
 * intention, the payment method, then review and confirm. Everything a person
 * types is kept as a draft in the session at every step, so signing in or
 * registering halfway does not lose it, and going back never clears it.
 *
 * Nothing priced here is trusted. The total on screen is the server's quote for
 * the occurrences actually selected, and the submission re-checks every one of
 * them under a lock before anything is written. A range never means "every
 * day": only the weekdays and times chosen are found, a moved Mass must be
 * ticked on purpose, and a cancelled one cannot be.
 */
new #[Layout('layouts::site')] class extends Component
{
    use WithFileUploads, WithFormResponseMessage;

    protected const DRAFT_KEY = 'mass-booking-draft';

    public int $step = 1;

    public ?int $intention_type_id = null;

    public string $intention = '';

    public string $private_note = '';

    public bool $publish_consent = false;

    public string $mode = 'single';

    public string $single_date = '';

    public string $range_from = '';

    public string $range_until = '';

    /** @var array<int, string> */
    public array $weekdays = [];

    /** @var array<int, string> */
    public array $times = [];

    /** @var array<int, string> Occurrence ids the person has ticked. */
    public array $selected = [];

    public ?string $voluntary_amount = null;

    public string $method = '';

    public $evidence = null;

    public string $transfer_date = '';

    public string $transfer_reference = '';

    /** The "information is correct" tick on the review step. Never kept in the draft. */
    public bool $confirmed = false;

    /** Generated once per draft; a second submit with the same key is the same booking. */
    public string $submissionKey = '';

    public function mount(): void
    {
        kSetSiteTitle('mass-liturgy', 'book-a-mass');

        foreach ((array) session(self::DRAFT_KEY, []) as $key => $value) {
            if (property_exists($this, $key) && $key !== 'evidence') {
                $this->{$key} = $value;
            }
        }

        $this->submissionKey = $this->submissionKey ?: (string) Str::uuid();
        $this->single_date = $this->single_date ?: kParishNow()->addDay()->toDateString();
        $this->range_from = $this->range_from ?: kParishNow()->addDay()->toDateString();
        $this->range_until = $this->range_until ?: kParishNow()->addDays(28)->toDateString();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // DATA

    #[Computed]
    public function types(): Collection
    {
        return IntentionType::query()->active()->inFlowOrder()->get();
    }

    #[Computed]
    public function type(): ?IntentionType
    {
        return $this->types->firstWhere('id', $this->intention_type_id);
    }

    /**
     * The usual times across the week, for the range filter.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function usualTimes(): array
    {
        return app(MassScheduleService::class)->weeklyTemplate()->flatten()->pluck('start_time')->unique()->sort()->values()->all();
    }

    /**
     * The real occurrences matching the current choice, each with whether it
     * can be booked.
     *
     * @return Collection<int, array{occurrence: MassOccurrence, reason: ?string}>
     */
    #[Computed]
    public function candidates(): Collection
    {
        $schedule = app(MassScheduleService::class);

        $occurrences = $this->mode === 'single'
            ? ($this->single_date ? $schedule->forDate($this->single_date) : collect())
            : ($this->validRange() ? $schedule->inRange($this->range_from, $this->range_until, array_map('intval', $this->weekdays), $this->times) : collect());

        return $occurrences->map(fn (MassOccurrence $occurrence) => [
            'occurrence' => $occurrence,
            'reason' => $schedule->unavailableReason($occurrence),
        ]);
    }

    #[Computed]
    public function chosen(): Collection
    {
        $ids = array_map('intval', $this->selected);

        return $this->candidates
            ->filter(fn ($row) => $row['reason'] === null && \in_array($row['occurrence']->id, $ids, true))
            ->pluck('occurrence')
            ->values();
    }

    /**
     * @return string|array<string, mixed>|null
     */
    #[Computed]
    public function quote(): string|array|null
    {
        if (! $this->type || $this->chosen->isEmpty()) {
            return null;
        }

        return app(MassBookingService::class)->quote($this->type, $this->chosen->count(), filled($this->voluntary_amount) ? (float) $this->voluntary_amount : null);
    }

    /**
     * @return array<int, PaymentVendorEnum>
     */
    #[Computed]
    public function vendors(): array
    {
        return PaymentVendorEnum::checkoutOptions();
    }

    #[Computed]
    public function transfersEnabled(): bool
    {
        return app(MassBookingService::class)->transfersEnabled();
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // STEPS

    /**
     * The fields each step checks. The review step checks every one of them
     * again, since a draft restored from the session never passed through here.
     */
    protected function rules(): array
    {
        if ($this->step >= 5) {
            return [...$this->rulesFor(1), ...$this->rulesFor(2), ...$this->rulesFor(3), ...$this->rulesFor(4), 'confirmed' => ['accepted']];
        }

        return $this->rulesFor($this->step);
    }

    protected function rulesFor(int $step): array
    {
        return match ($step) {
            1 => [
                'intention_type_id' => ['required', Rule::exists(IntentionType::class, 'id')],
            ],
            3 => [
                'intention' => ['required', 'string', 'min:3', 'max:500'],
                'private_note' => ['nullable', 'string', 'max:1000'],
                'publish_consent' => ['boolean'],
            ],
            2 => $this->mode === 'single'
                ? ['single_date' => ['required', 'date']]
                : [
                    'range_from' => ['required', 'date'],
                    'range_until' => ['required', 'date', 'after_or_equal:range_from'],
                    'weekdays' => ['required', 'array', 'min:1'],
                ],
            default => [
                'method' => [Rule::requiredIf(fn () => \is_array($this->quote) && $this->quote['amount'] > 0)],
                'voluntary_amount' => [Rule::requiredIf(fn () => $this->type?->pricing_mode->isVoluntary()), 'nullable', 'numeric', 'min:0'],
                'evidence' => [Rule::requiredIf(fn () => $this->method === 'transfer'), 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
                'transfer_date' => ['nullable', 'date'],
                'transfer_reference' => ['nullable', 'string', 'max:120'],
            ],
        };
    }

    protected function validationAttributes(): array
    {
        return [
            'intention_type_id' => 'intention type',
            'weekdays' => 'weekday',
            'evidence' => 'transfer slip',
            'confirmed' => 'confirmation',
        ];
    }

    public function next(): void
    {
        $this->validate();

        if ($this->step === 2 && $this->chosen->isEmpty()) {
            $this->respondError(__('Tick at least one Mass that can still be booked.'), true, field: 'selected');
        }

        $this->step = min(5, $this->step + 1);
        $this->keepDraft();
    }

    /**
     * Jump back to a finished step - the review's "Edit" link and the stepper.
     * Never forward: a later step is only reached through next() and its checks.
     */
    public function goTo(int $step): void
    {
        $this->step = max(1, min($step, $this->step));
        $this->keepDraft();
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
        $this->keepDraft();
    }

    /**
     * Tick every bookable Mass in the preview that has not moved. Moved ones are
     * left for the person to include deliberately.
     */
    public function selectAll(): void
    {
        $this->selected = $this->candidates
            ->filter(fn ($row) => $row['reason'] === null && ! $row['occurrence']->isMoved())
            ->map(fn ($row) => (string) $row['occurrence']->id)
            ->values()->all();
    }

    public function updated(string $property): void
    {
        // Changing what is being searched for invalidates the ticks that came from
        // the old search; carrying them over would book Masses no longer on screen.
        if (\in_array($property, ['mode', 'single_date', 'range_from', 'range_until'], true) || str_starts_with($property, 'weekdays') || str_starts_with($property, 'times')) {
            $this->selected = [];
        }

        if (! \in_array($property, ['evidence', 'confirmed'], true)) {
            $this->keepDraft();
        }
    }

    public function submit(): mixed
    {
        // A guest keeps everything and comes back here after signing in.
        if (! auth()->check()) {
            $this->keepDraft();
            session()->put('url.intended', route('mass.book'));

            return $this->redirectRoute('login', navigate: true);
        }

        abort_unless(auth()->user()->isUser(), 403, __('Staff enter bookings from the dashboard.'));

        // The same submission twice - a double click, a retried request - is the
        // same booking, not two.
        if ($existing = cache()->get("mass-booking-submission:{$this->submissionKey}")) {
            return $this->redirectRoute('user.mass-booking', $existing, navigate: true);
        }

        $this->validate();

        $this->respondError(\is_string($this->quote) ? $this->quote : __('Choose at least one Mass.'), ! \is_array($this->quote));

        $result = app(MassBookingService::class)->submit(
            auth()->user(),
            $this->type,
            $this->chosen->pluck('id')->all(),
            $this->intention,
            $this->private_note ?: null,
            $this->publish_consent,
            $this->quote['amount'] > 0 ? $this->method : null,
            filled($this->voluntary_amount) ? (float) $this->voluntary_amount : null,
            $this->evidence,
            ['date' => $this->transfer_date ?: null, 'reference' => $this->transfer_reference ?: null],
        );

        if (\is_string($result)) {
            // The selection changed under us: back to the Masses, with the reason.
            unset($this->candidates, $this->chosen, $this->quote);
            $this->step = 2;

            return $this->respondError($result, true, field: 'selected');
        }

        cache()->put("mass-booking-submission:{$this->submissionKey}", $result['booking']->reference, now()->addDay());
        session()->forget(self::DRAFT_KEY);

        if ($result['redirect']) {
            return $this->redirect($result['redirect']);
        }

        return $this->redirectRoute('user.mass-booking', $result['booking'], navigate: true);
    }

    protected function validRange(): bool
    {
        try {
            $from = \Carbon\CarbonImmutable::parse($this->range_from);
            $until = \Carbon\CarbonImmutable::parse($this->range_until);
        } catch (\Throwable) {
            return false;
        }

        return $until->gte($from) && $from->diffInDays($until) <= 366;
    }

    protected function keepDraft(): void
    {
        session()->put(self::DRAFT_KEY, collect(get_object_vars($this))
            ->only(['step', 'intention_type_id', 'intention', 'private_note', 'publish_consent', 'mode', 'single_date', 'range_from', 'range_until', 'weekdays', 'times', 'selected', 'voluntary_amount', 'method', 'transfer_date', 'transfer_reference', 'submissionKey'])
            ->all());
    }
};
?>

@php($steps = [1 => __('Mass Details'), 2 => __('Date & Time'), 3 => __('Intention & Details'), 4 => __('Payment'), 5 => __('Review & Confirm')])
@php($nextLabels = [1 => __('Next: Select Date & Time'), 2 => __('Next: Intention & Details'), 3 => __('Next: Payment'), 4 => __('Next: Review')])
@php($needsPayment = \is_array($this->quote) && $this->quote['amount'] > 0)
@php($helpPhone = data_get($_configs, 'parish.catechist_phone') ?: (data_get($_configs, 'parish.phone') ?: ($_configs['phone'] ?? null)))
@php($helpWhatsapp = $_configs['whatsapp-support'] ?? null)

<div>
    <x-parish.page-intro :title="__('Book a Mass')" :crumbs="[__('Mass & Liturgy') => route('mass')]" :image="data_get($_configs, 'parish.hero_image') ? kSafeImage(data_get($_configs, 'parish.hero_image')) : null">
        {{ __('Offer a Holy Mass for your loved ones, special intentions or thanksgiving.') }}
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-5xl px-4 pb-10 sm:px-6">
        {{-- Stepper. A finished step can be clicked to go back to it. --}}
        <ol class="relative mb-8 grid grid-cols-5" aria-label="{{ __('Booking steps') }}">
            <span class="absolute top-4 right-[10%] left-[10%] h-px bg-slate-200" aria-hidden="true"></span>
            <span class="absolute top-4 left-[10%] h-px bg-navy-900 transition-[width] duration-300 ease-out-strong" style="width: {{ ($step - 1) * 20 }}%" aria-hidden="true"></span>
            @foreach ($steps as $number => $label)
                <li class="relative flex flex-col items-center gap-2 text-center" @if ($step === $number) aria-current="step" @endif>
                    <button
                        type="button"
                        @if ($number < $step) wire:click="goTo({{ $number }})" @else disabled @endif
                        @class([
                            'grid h-8 w-8 place-items-center rounded-full text-xs font-bold ring-4 ring-white transition-colors',
                            'bg-navy-900 text-white' => $number <= $step,
                            'cursor-pointer hover:bg-lime-500' => $number < $step,
                            'border border-slate-300 bg-white text-slate-500' => $number > $step,
                        ])
                        aria-label="{{ $label }}"
                    >
                        @if ($number < $step)
                            <flux:icon.check variant="micro" />
                        @else
                            {{ $number }}
                        @endif
                    </button>
                    <span @class(['hidden text-xs sm:block', 'font-semibold text-navy-900' => $step === $number, 'text-slate-500' => $step !== $number])>{{ $label }}</span>
                </li>
            @endforeach
        </ol>

        @if ($this->types->isEmpty())
            <x-parish.empty icon="book-open" :title="__('Online booking is not open yet')">
                {{ __('The parish has not yet published its intention types and offerings. Please book at the catechist office.') }}
                <div class="mt-4"><flux:button :href="route('catechist-office')">{{ __('Catechist office') }}</flux:button></div>
            </x-parish.empty>
        @else
            <div class="grid gap-6 lg:grid-cols-[1fr_18rem]">
                <form wire:submit="{{ $step === 5 ? 'submit' : 'next' }}" class="rounded-xl border border-slate-200/70 bg-white p-5 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:p-7">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-heading text-2xl font-semibold text-navy-900">{{ $step }}. {{ $steps[$step] }}</h2>
                        @if ($step === 5)
                            <button type="button" wire:click="goTo(1)" class="inline-flex items-center gap-1 text-sm font-medium text-lime-600 hover:text-lime-700"><flux:icon.pencil-square variant="micro" /> {{ __('Edit') }}</button>
                        @endif
                    </div>

                    <div class="mt-5 space-y-6">
                        {{-- 1. Mass details --}}
                        @if ($step === 1)
                            <fieldset>
                                <legend class="mb-3 text-sm font-medium text-slate-700">{{ __('Select Mass Type') }}</legend>
                                <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                                    @foreach ($this->types as $type)
                                        @php($name = str($type->name)->lower())
                                        @php($icon = match (true) {
                                            $name->contains(['repose', 'soul', 'dead', 'departed']) => 'fire',
                                            $name->contains('thanksgiving') => 'hand-raised',
                                            $name->contains(['birthday', 'anniversary']) => 'cake',
                                            $name->contains('private') => 'lock-closed',
                                            $name->contains('special') => 'sparkles',
                                            $name->contains('general') => 'user-group',
                                            default => 'book-open',
                                        })
                                        <label wire:key="type-{{ $type->id }}" class="relative flex cursor-pointer flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 text-center transition-colors hover:border-lime-300 has-checked:border-lime-500 has-checked:bg-lime-50/70 has-focus-visible:outline-2 has-focus-visible:outline-lime-500">
                                            <input type="radio" wire:model.live="intention_type_id" value="{{ $type->id }}" class="peer sr-only">
                                            <span class="absolute top-2.5 left-2.5 hidden h-5 w-5 place-items-center rounded-full bg-navy-900 text-white peer-checked:grid" aria-hidden="true"><flux:icon.check variant="micro" class="size-3.5" /></span>
                                            <flux:icon :icon="$icon" class="size-7 text-lime-500" />
                                            <span class="text-sm font-semibold text-navy-900">{{ $type->name }}</span>
                                            <span class="text-xs leading-snug text-slate-500">
                                                @if ($type->guidance)
                                                    {{ str($type->guidance)->limit(70) }}
                                                @endif
                                                <span class="mt-1 block font-medium text-lime-700">{{ $type->pricing_mode->isFree() ? __('No offering') : ($type->pricing_mode->isVoluntary() ? __('Voluntary offering') : html_entity_decode(kMoneyFormat($type->amount, convert: false)).($type->pricing_mode->isPerMass() ? ' '.__('per Mass') : ' '.__('per booking'))) }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                <flux:error name="intention_type_id" class="mt-2" />
                            </fieldset>

                            <div class="flex gap-3 rounded-lg bg-navy-50 px-4 py-3 text-xs leading-relaxed text-navy-800">
                                <flux:icon.information-circle variant="solid" class="size-5 shrink-0 text-navy-600" />
                                <p>{{ __('Mass offerings help support the mission of the Church. Your intention will be remembered in prayer by our priests.') }}</p>
                            </div>
                        @endif

                        {{-- 2. Date & time --}}
                        @if ($step === 2)
                            <flux:radio.group wire:model.live="mode" :label="__('How many Masses?')" variant="segmented">
                                <flux:radio value="single" :label="__('One date')" />
                                <flux:radio value="range" :label="__('Several dates')" />
                            </flux:radio.group>

                            @if ($mode === 'single')
                                <flux:input type="date" wire:model.live="single_date" :label="__('Date')" :min="kParishNow()->toDateString()" class="max-w-xs" />
                            @else
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <flux:input type="date" wire:model.live="range_from" :label="__('From (inclusive)')" />
                                    <flux:input type="date" wire:model.live="range_until" :label="__('Until (inclusive)')" />
                                </div>
                                <flux:checkbox.group wire:model.live="weekdays" :label="__('On these days')" variant="buttons" class="flex flex-wrap gap-2">
                                    @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                                        <flux:checkbox :value="(string) $weekday" :label="kWeekdayName($weekday, short: true)" />
                                    @endforeach
                                </flux:checkbox.group>
                                @if ($this->usualTimes)
                                    <flux:checkbox.group wire:model.live="times" :label="__('At these usual times (leave empty for any)')" variant="buttons" class="flex flex-wrap gap-2">
                                        @foreach ($this->usualTimes as $time)
                                            <flux:checkbox :value="$time" :label="kParishTime($time)" />
                                        @endforeach
                                    </flux:checkbox.group>
                                @endif
                            @endif

                            <div>
                                <div class="mb-2 flex items-center justify-between">
                                    <p class="text-sm font-medium text-slate-700">{{ __('Available Masses') }}</p>
                                    @if ($this->candidates->isNotEmpty())
                                        <flux:button size="sm" variant="ghost" wire:click="selectAll" type="button">{{ __('Tick all available') }}</flux:button>
                                    @endif
                                </div>

                                <div wire:loading.delay wire:target="mode, single_date, range_from, range_until, weekdays, times" class="text-sm text-slate-500">{{ __('Finding Masses…') }}</div>

                                <flux:error name="selected" />

                                @if ($this->candidates->isEmpty())
                                    <p class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-500">
                                        {{ $mode === 'range' && ! $weekdays ? __('Choose at least one day of the week.') : __('No Masses match. The schedule may not be published that far ahead.') }}
                                    </p>
                                @else
                                    <ul class="grid gap-2 sm:grid-cols-2">
                                        @foreach ($this->candidates as $row)
                                            @php($occurrence = $row['occurrence'])
                                            <li wire:key="occ-{{ $occurrence->id }}">
                                                <label @class([
                                                    'flex items-start gap-3 rounded-lg border px-3.5 py-3 transition-colors',
                                                    'cursor-pointer border-slate-200 hover:border-lime-300 has-checked:border-lime-500 has-checked:bg-lime-50/70' => $row['reason'] === null,
                                                    'cursor-not-allowed border-slate-100 bg-slate-50 opacity-70' => $row['reason'] !== null,
                                                ])>
                                                    <flux:checkbox wire:model.live="selected" :value="(string) $occurrence->id" :disabled="$row['reason'] !== null" :aria-label="$occurrence->label()" />
                                                    <span class="min-w-0 flex-1 text-sm">
                                                        <span class="block font-medium text-navy-900">{{ $occurrence->mass_date->format('D, j M Y') }} · {{ $occurrence->timeLabel() }}</span>
                                                        @if ($row['reason'])
                                                            <span class="block text-xs text-red-700">{{ $row['reason'] }} @if ($occurrence->note) — {{ $occurrence->note }} @endif</span>
                                                        @elseif ($occurrence->isMoved())
                                                            <span class="block text-xs text-amber-700">{{ __('Moved from :time. Tick to include it at the new time.', ['time' => kParishTime($occurrence->original_time)]) }}</span>
                                                        @elseif ($occurrence->is_special)
                                                            <span class="block text-xs text-lime-700">{{ $occurrence->title ?: __('Additional Mass') }}</span>
                                                        @endif
                                                    </span>
                                                </label>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <p class="mt-2 text-sm text-slate-600" aria-live="polite">{{ trans_choice(':count Mass selected|:count Masses selected', $this->chosen->count()) }}</p>
                                @endif
                            </div>
                        @endif

                        {{-- 3. Intention & details --}}
                        @if ($step === 3)
                            <flux:input wire:model.blur="intention" :label="__('Intention Title')" :placeholder="__('e.g. For the repose of the soul of …')" :description="__('Exactly as it should be read at Mass.')" badge="required" />
                            <div>
                                <flux:textarea wire:model.live.debounce.500ms="private_note" :label="__('Details (Optional)')" rows="4" :placeholder="__('You can provide more details about your intention…')" :description="__('A private note for the catechist. Never read out or published.')" />
                                <p class="mt-1 text-right text-xs text-slate-400 tabular-nums">{{ mb_strlen($private_note) }}/1000</p>
                            </div>
                            <flux:switch wire:model="publish_consent" :label="__('Make this intention public')" :description="__('It will appear in the parish intention list (for General Intentions). Leave off to keep it to the Mass itself.')" align="left" />
                        @endif

                        {{-- 4. Payment --}}
                        @if ($step === 4)
                            @if ($this->type?->pricing_mode->isVoluntary())
                                <flux:input type="number" step="0.01" wire:model.live.debounce.400ms="voluntary_amount" :label="__('Your offering')" :description="(float) $this->type->amount > 0 ? __('At least :amount', ['amount' => html_entity_decode(kMoneyFormat($this->type->amount, convert: false))]) : null" class="max-w-xs" />
                            @endif

                            @if (\is_string($this->quote))
                                <flux:callout variant="warning" icon="exclamation-triangle">{{ $this->quote }}</flux:callout>
                            @elseif ($needsPayment)
                                <fieldset>
                                    <legend class="mb-3 text-sm font-medium text-slate-700">{{ __('Payment Method') }}</legend>
                                    <div class="space-y-3">
                                        @foreach ($this->vendors as $vendor)
                                            <label wire:key="vendor-{{ $vendor->value }}" class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 transition-colors hover:border-lime-300 has-checked:border-lime-500 has-checked:bg-lime-50/70">
                                                <input type="radio" wire:model.live="method" value="{{ $vendor->value }}" class="mt-1 size-4 accent-navy-900">
                                                <span class="flex-1">
                                                    <span class="block text-sm font-semibold text-navy-900">{{ __('Pay Online (Card) — :vendor', ['vendor' => $vendor->label()]) }}</span>
                                                    <span class="block text-xs text-slate-500">{{ __('Pay securely with your debit/credit card. Confirmed once the payment is verified.') }}</span>
                                                </span>
                                                <flux:icon.credit-card class="size-6 text-navy-700" />
                                            </label>
                                        @endforeach
                                        @if ($this->transfersEnabled)
                                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 transition-colors hover:border-lime-300 has-checked:border-lime-500 has-checked:bg-lime-50/70">
                                                <input type="radio" wire:model.live="method" value="transfer" class="mt-1 size-4 accent-navy-900">
                                                <span class="flex-1">
                                                    <span class="block text-sm font-semibold text-navy-900">{{ __('Bank Transfer') }}</span>
                                                    <span class="block text-xs text-slate-500">{{ __('Make a transfer and upload evidence.') }}</span>
                                                </span>
                                                <flux:icon.building-library class="size-6 text-navy-700" />
                                            </label>
                                        @endif
                                    </div>
                                    <flux:error name="method" class="mt-2" />
                                </fieldset>

                                @if (! $this->vendors && ! $this->transfersEnabled)
                                    <flux:callout variant="warning" icon="exclamation-triangle">{{ __('Online payment is not available yet. Please book and pay at the catechist office.') }}</flux:callout>
                                @endif

                                @if ($method === 'transfer')
                                    <div class="space-y-4 rounded-xl bg-cream p-4">
                                        <dl class="grid gap-2 text-sm sm:grid-cols-2">
                                            <div><dt class="text-slate-500">{{ __('Bank') }}</dt><dd class="font-medium text-navy-900">{{ data_get($_configs, 'parish.bank.bank_name') }}</dd></div>
                                            <div><dt class="text-slate-500">{{ __('Account name') }}</dt><dd class="font-medium text-navy-900">{{ data_get($_configs, 'parish.bank.account_name') }}</dd></div>
                                            <div><dt class="text-slate-500">{{ __('Account number') }}</dt><dd class="font-medium text-navy-900 tabular-nums">{{ data_get($_configs, 'parish.bank.account_number') }}</dd></div>
                                            <div><dt class="text-slate-500">{{ __('Amount') }}</dt><dd class="font-medium text-navy-900">{!! kMoneyFormat($this->quote['amount'], convert: false) !!}</dd></div>
                                        </dl>
                                        <x-form.file-field wire:model="evidence" :label="__('Transfer slip')" formats="JPG, PNG or PDF" maxSize="5 MB" accept=".jpg,.jpeg,.png,.pdf" />
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <flux:input type="date" wire:model="transfer_date" :label="__('Date of transfer')" />
                                            <flux:input wire:model="transfer_reference" :label="__('Bank reference (optional)')" />
                                        </div>
                                        <p class="text-xs text-slate-500">{{ __('Your slip is private: only you and the parish finance staff can see it.') }}</p>
                                    </div>
                                @endif
                            @else
                                <div class="flex gap-3 rounded-lg bg-navy-50 px-4 py-3 text-sm text-navy-800">
                                    <flux:icon.check-circle variant="solid" class="size-5 shrink-0 text-navy-600" />
                                    <p>{{ __('No offering is required for this booking. Continue to review it.') }}</p>
                                </div>
                            @endif

                            <div class="flex gap-3 rounded-lg border border-slate-200 px-4 py-3 text-xs text-slate-600">
                                <flux:icon.user class="size-5 shrink-0 text-navy-700" />
                                <p>{{ __('Prefer to pay the catechist directly? Book at the catechist office and the booking is entered for you.') }}</p>
                            </div>
                        @endif

                        {{-- 5. Review & confirm --}}
                        @if ($step === 5)
                            <dl class="divide-y divide-slate-100">
                                @foreach ([
                                    ['icon' => 'book-open', 'label' => __('Mass Type'), 'value' => $this->type?->name],
                                    ['icon' => 'calendar-days', 'label' => trans_choice('Date & Time|Dates & Times', $this->chosen->count()), 'value' => $this->chosen->map(fn ($o) => $o->mass_date->format('l, j F Y').' · '.$o->timeLabel().($o->isMoved() ? ' ('.__('moved').')' : ''))->implode("\n")],
                                    ['icon' => 'document-text', 'label' => __('Intention Title'), 'value' => $intention],
                                    ['icon' => 'globe-alt', 'label' => __('Public Intention'), 'value' => $publish_consent ? __('Yes') : __('No')],
                                ] as $row)
                                    <div class="flex gap-4 py-3">
                                        <flux:icon :icon="$row['icon']" class="size-5 shrink-0 text-slate-400" />
                                        <div class="min-w-0">
                                            <dt class="text-xs text-slate-500">{{ $row['label'] }}</dt>
                                            <dd class="text-sm font-medium whitespace-pre-line text-navy-900">{{ $row['value'] ?: '—' }}</dd>
                                        </div>
                                    </div>
                                @endforeach
                                <div class="flex gap-4 py-3">
                                    <flux:icon.banknotes class="size-5 shrink-0 text-slate-400" />
                                    <div>
                                        <dt class="text-xs text-slate-500">{{ __('Offering Amount') }}</dt>
                                        <dd class="font-heading text-2xl font-semibold text-navy-900">{!! \is_array($this->quote) ? kMoneyFormat($this->quote['amount'], convert: false) : '—' !!}</dd>
                                    </div>
                                </div>
                            </dl>

                            <flux:checkbox wire:model="confirmed" :label="__('I confirm that the information provided is correct.')" />
                        @endif
                    </div>

                    <div class="mt-7 flex items-center justify-between gap-3">
                        @if ($step > 1)
                            <flux:button type="button" icon="arrow-left" wire:click="back">{{ __('Back') }}</flux:button>
                        @else
                            <flux:button :href="route('mass')">{{ __('Cancel') }}</flux:button>
                        @endif

                        @if ($step < 5)
                            <flux:button type="submit" variant="primary" icon:trailing="arrow-right">{{ $nextLabels[$step] }}</flux:button>
                        @else
                            <flux:button type="submit" variant="primary" icon:trailing="arrow-right" wire:loading.attr="disabled" wire:target="submit, evidence">
                                @guest
                                    {{ __('Sign in to Confirm') }}
                                @else
                                    {{ $needsPayment && $method !== 'transfer' ? __('Confirm & Proceed to Payment') : __('Confirm Booking') }}
                                @endguest
                            </flux:button>
                        @endif
                    </div>
                </form>

                {{-- The running summary. Always the server's figures. --}}
                <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                    <div class="rounded-xl border border-slate-200/70 bg-white p-5 shadow-[0_2px_14px_rgba(19,41,74,0.06)]">
                        <h2 class="font-heading text-xl font-semibold text-navy-900">{{ __('Summary') }}</h2>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('Mass type') }}</dt><dd class="text-right font-medium text-navy-900">{{ $this->type?->name ?? '—' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('Masses') }}</dt><dd class="font-medium text-navy-900 tabular-nums">{{ $this->chosen->count() }}</dd></div>
                        </dl>
                        @if (\is_array($this->quote))
                            <x-parish.money-summary class="mt-4" :total="$this->quote['amount']" :label="__('Offering')" :lines="$this->quote['mode'] === 'per-mass' ? [['label' => $this->quote['count'].' × '.html_entity_decode(kMoneyFormat($this->quote['rate'], convert: false)), 'amount' => $this->quote['amount']]] : []" />
                        @endif
                    </div>
                    <p class="px-1 text-xs text-slate-500">{{ __('A booking is confirmed only once its offering is verified. A card redirect or an uploaded slip on its own does not confirm it.') }}</p>
                </aside>
            </div>
        @endif

        {{-- Need help? Only the contacts the parish has actually supplied. --}}
        @if ($helpPhone || $helpWhatsapp)
            <div class="mt-6 flex flex-col gap-4 rounded-xl border border-slate-200/70 bg-white p-5 shadow-[0_2px_14px_rgba(19,41,74,0.06)] sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-4">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-lime-50 text-lime-600 ring-1 ring-lime-100"><flux:icon.phone class="size-6" /></span>
                    <div>
                        <p class="text-sm font-semibold text-navy-900">{{ __('Need Help?') }}</p>
                        <p class="text-xs text-slate-500">{{ __('Contact the Catechist Office for assistance.') }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4 text-sm font-semibold text-navy-900">
                    @if ($helpPhone)
                        <a href="tel:{{ $helpPhone }}" class="inline-flex items-center gap-2 hover:text-lime-600"><flux:icon.phone variant="micro" class="text-lime-600" />{{ $helpPhone }}</a>
                    @endif
                    @if ($helpWhatsapp)
                        <a href="{{ str_starts_with($helpWhatsapp, 'http') ? $helpWhatsapp : 'https://wa.me/'.preg_replace('/\D/', '', $helpWhatsapp) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 hover:text-lime-600"><img src="{{ asset('images/socials/whatsapp.png') }}" alt="" class="size-4">{{ __('WhatsApp') }}</a>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
