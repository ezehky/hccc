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
 * Three steps: the intention, the Masses, then review and payment. Everything a
 * person types is kept as a draft in the session at every step, so signing in
 * or registering halfway does not lose it, and going back never clears it.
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

    protected function rules(): array
    {
        return match ($this->step) {
            1 => [
                'intention_type_id' => ['required', Rule::exists(IntentionType::class, 'id')],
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
        ];
    }

    public function next(): void
    {
        $this->validate();

        if ($this->step === 2 && $this->chosen->isEmpty()) {
            $this->respondError(__('Tick at least one Mass that can still be booked.'), true, field: 'selected');
        }

        $this->step = min(3, $this->step + 1);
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

        if ($property !== 'evidence') {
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

<div>
    <x-parish.page-intro :eyebrow="__('Mass & Liturgy')" :title="__('Book a Mass')" :crumbs="[__('Mass & Liturgy') => route('mass')]">
        {{ __('Offer a Mass for your intention on one date, or on chosen days across a period. You will see every Mass and the total before you submit.') }}
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            {{-- Stepper --}}
            <ol class="mb-8 flex items-center gap-2 text-sm" aria-label="{{ __('Booking steps') }}">
                @foreach ([1 => __('Intention'), 2 => __('Masses'), 3 => __('Review & pay')] as $number => $label)
                    <li class="flex items-center gap-2" @if ($step === $number) aria-current="step" @endif>
                        <span @class(['grid h-7 w-7 place-items-center rounded-full text-xs font-bold', 'bg-ink text-white dark:bg-lime-400 dark:text-lime-950' => $step >= $number, 'bg-slate-200 text-slate-600 dark:bg-white/10 dark:text-slate-300' => $step < $number])>{{ $number }}</span>
                        <span @class(['font-medium', 'text-ink dark:text-white' => $step === $number, 'text-slate-500' => $step !== $number])>{{ $label }}</span>
                        @if ($number < 3)<span class="mx-1 h-px w-6 bg-slate-300 dark:bg-white/20" aria-hidden="true"></span>@endif
                    </li>
                @endforeach
            </ol>

            @if ($this->types->isEmpty())
                <x-parish.empty icon="book-open" :title="__('Online booking is not open yet')">
                    {{ __('The parish has not yet published its intention types and offerings. Please book at the catechist office.') }}
                    <div class="mt-4"><flux:button :href="route('catechist-office')" wire:navigate>{{ __('Catechist office') }}</flux:button></div>
                </x-parish.empty>
            @else
                <form wire:submit="{{ $step === 3 ? 'submit' : 'next' }}" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
                    @if ($step === 1)
                        <flux:radio.group wire:model.live="intention_type_id" :label="__('Intention type')" variant="cards" class="grid gap-3 sm:grid-cols-2">
                            @foreach ($this->types as $type)
                                <flux:radio :value="$type->id" :label="$type->name" :description="$type->pricing_mode->isFree() ? __('No offering') : ($type->pricing_mode->isVoluntary() ? __('Voluntary offering') : html_entity_decode(kMoneyFormat($type->amount, convert: false)).($type->pricing_mode->isPerMass() ? ' '.__('per Mass') : ' '.__('per booking')))" />
                            @endforeach
                        </flux:radio.group>

                        @if ($this->type?->guidance)
                            <flux:callout icon="information-circle" class="text-sm">{{ $this->type->guidance }}</flux:callout>
                        @endif

                        <flux:textarea wire:model.blur="intention" :label="__('Intention, as it should be read')" rows="3" :placeholder="__('e.g. For the repose of the soul of …')" badge="required" />
                        <flux:textarea wire:model.blur="private_note" :label="__('Private note for the catechist (optional)')" rows="2" :description="__('Never read out or published.')" />
                        <flux:checkbox wire:model="publish_consent" :label="__('The intention wording may be listed publicly')" :description="__('Leave unticked to keep it to the Mass itself.')" />
                    @endif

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
                                <flux:heading size="md">{{ __('Masses found') }}</flux:heading>
                                @if ($this->candidates->isNotEmpty())
                                    <flux:button size="sm" variant="ghost" wire:click="selectAll" type="button">{{ __('Tick all available') }}</flux:button>
                                @endif
                            </div>

                            <div wire:loading.delay wire:target="mode, single_date, range_from, range_until, weekdays, times" class="text-sm text-slate-500">{{ __('Finding Masses…') }}</div>

                            <flux:error name="selected" />

                            @if ($this->candidates->isEmpty())
                                <p class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-500 dark:bg-white/5">
                                    {{ $mode === 'range' && ! $weekdays ? __('Choose at least one day of the week.') : __('No Masses match. The schedule may not be published that far ahead.') }}
                                </p>
                            @else
                                <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-white/5 dark:border-white/10">
                                    @foreach ($this->candidates as $row)
                                        @php($occurrence = $row['occurrence'])
                                        <li class="flex items-start gap-3 px-4 py-3" wire:key="occ-{{ $occurrence->id }}">
                                            <flux:checkbox wire:model.live="selected" :value="(string) $occurrence->id" :disabled="$row['reason'] !== null" :aria-label="$occurrence->label()" />
                                            <div class="min-w-0 flex-1 text-sm">
                                                <p class="font-medium text-ink dark:text-white">{{ $occurrence->mass_date->format('l j F Y') }}, {{ $occurrence->timeLabel() }}</p>
                                                @if ($row['reason'])
                                                    <p class="text-red-700 dark:text-red-300">{{ $row['reason'] }} @if ($occurrence->note) — {{ $occurrence->note }} @endif</p>
                                                @elseif ($occurrence->isMoved())
                                                    <p class="text-amber-700 dark:text-amber-300">{{ __('Moved from :time. Tick to include it at the new time.', ['time' => kParishTime($occurrence->original_time)]) }}</p>
                                                @elseif ($occurrence->is_special)
                                                    <p class="text-lime-700 dark:text-lime-300">{{ $occurrence->title ?: __('Additional Mass') }}</p>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300" aria-live="polite">{{ trans_choice(':count Mass selected|:count Masses selected', $this->chosen->count()) }}</p>
                            @endif
                        </div>
                    @endif

                    @if ($step === 3)
                        <div class="space-y-1 text-sm">
                            <p class="text-slate-500">{{ $this->type?->name }}</p>
                            <p class="font-heading text-lg text-ink dark:text-white">“{{ $intention }}”</p>
                        </div>

                        <ul class="space-y-1 text-sm text-slate-700 dark:text-slate-300">
                            @foreach ($this->chosen as $occurrence)
                                <li>· {{ $occurrence->mass_date->format('D j M Y') }}, {{ $occurrence->timeLabel() }} @if ($occurrence->isMoved())<span class="text-amber-700">({{ __('moved') }})</span>@endif</li>
                            @endforeach
                        </ul>

                        @if ($this->type?->pricing_mode->isVoluntary())
                            <flux:input type="number" step="0.01" wire:model.live.debounce.400ms="voluntary_amount" :label="__('Your offering')" :description="(float) $this->type->amount > 0 ? __('At least :amount', ['amount' => html_entity_decode(kMoneyFormat($this->type->amount, convert: false))]) : null" class="max-w-xs" />
                        @endif

                        @if (\is_string($this->quote))
                            <flux:callout variant="warning" icon="exclamation-triangle">{{ $this->quote }}</flux:callout>
                        @elseif (\is_array($this->quote) && $this->quote['amount'] > 0)
                            <flux:radio.group wire:model.live="method" :label="__('How will you pay the offering?')" variant="cards" class="grid gap-3 sm:grid-cols-2">
                                @foreach ($this->vendors as $vendor)
                                    <flux:radio :value="$vendor->value" :label="__('Card — :vendor', ['vendor' => $vendor->label()])" :description="__('Pay securely online. Your booking is confirmed once the payment is verified.')" />
                                @endforeach
                                @if ($this->transfersEnabled)
                                    <flux:radio value="transfer" :label="__('Bank transfer')" :description="__('Transfer, then attach the slip. The catechist office verifies it against the bank statement.')" />
                                @endif
                            </flux:radio.group>

                            @if (! $this->vendors && ! $this->transfersEnabled)
                                <flux:callout variant="warning" icon="exclamation-triangle">{{ __('Online payment is not available yet. Please book and pay at the catechist office.') }}</flux:callout>
                            @endif

                            @if ($method === 'transfer')
                                <div class="space-y-4 rounded-xl bg-slate-50 p-4 dark:bg-white/5">
                                    <dl class="grid gap-2 text-sm sm:grid-cols-2">
                                        <div><dt class="text-slate-500">{{ __('Bank') }}</dt><dd class="font-medium">{{ data_get($_configs, 'parish.bank.bank_name') }}</dd></div>
                                        <div><dt class="text-slate-500">{{ __('Account name') }}</dt><dd class="font-medium">{{ data_get($_configs, 'parish.bank.account_name') }}</dd></div>
                                        <div><dt class="text-slate-500">{{ __('Account number') }}</dt><dd class="font-medium tabular-nums">{{ data_get($_configs, 'parish.bank.account_number') }}</dd></div>
                                        <div><dt class="text-slate-500">{{ __('Amount') }}</dt><dd class="font-medium">{!! kMoneyFormat($this->quote['amount'], convert: false) !!}</dd></div>
                                    </dl>
                                    <x-form.file-field wire:model="evidence" :label="__('Transfer slip')" formats="JPG, PNG or PDF" maxSize="5 MB" accept=".jpg,.jpeg,.png,.pdf" />
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        <flux:input type="date" wire:model="transfer_date" :label="__('Date of transfer')" />
                                        <flux:input wire:model="transfer_reference" :label="__('Bank reference (optional)')" />
                                    </div>
                                    <p class="text-xs text-slate-500">{{ __('Your slip is private: only you and the parish finance staff can see it.') }}</p>
                                </div>
                            @endif
                        @endif

                        <flux:callout icon="building-office-2" class="text-sm">
                            {{ __('Paid at the catechist office? Your booking is entered by the catechist. Sign in to see it once linked to your account.') }}
                        </flux:callout>
                    @endif

                    <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-5 dark:border-white/5">
                        @if ($step > 1)
                            <flux:button type="button" variant="ghost" icon="arrow-left" wire:click="back">{{ __('Back') }}</flux:button>
                        @else
                            <span></span>
                        @endif

                        @if ($step < 3)
                            <flux:button type="submit" variant="primary" icon:trailing="arrow-right">{{ __('Continue') }}</flux:button>
                        @else
                            <flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled" wire:target="submit, evidence">
                                @guest
                                    {{ __('Sign in to submit') }}
                                @else
                                    {{ \is_array($this->quote) && $this->quote['amount'] > 0 && $method !== 'transfer' ? __('Continue to payment') : __('Submit booking') }}
                                @endguest
                            </flux:button>
                        @endif
                    </div>
                </form>
            @endif
        </div>

        {{-- The running summary. Always the server's figures. --}}
        <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-slate-900">
                <h2 class="font-heading text-lg font-bold text-ink dark:text-white">{{ __('Summary') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Intention type') }}</dt><dd class="font-medium">{{ $this->type?->name ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('Masses') }}</dt><dd class="font-medium tabular-nums">{{ $this->chosen->count() }}</dd></div>
                </dl>
                @if (\is_array($this->quote))
                    <x-parish.money-summary class="mt-4" :total="$this->quote['amount']" :label="__('Offering')" :lines="$this->quote['mode'] === 'per-mass' ? [['label' => $this->quote['count'].' × '.html_entity_decode(kMoneyFormat($this->quote['rate'], convert: false)), 'amount' => $this->quote['amount']]] : []" />
                @endif
            </div>
            <p class="px-1 text-xs text-slate-500">{{ __('A booking is confirmed only once its offering is verified. A card redirect or an uploaded slip on its own does not confirm it.') }}</p>
        </aside>
    </div>
</div>
