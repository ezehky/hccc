<?php

use App\Enums\TransactionGroupEnum;
use App\Models\BankAccount;
use App\Models\Pledge;
use App\Models\Project;
use App\Models\Transaction;
use App\Services\ParishContentService;
use App\Services\ParishPaymentService;
use App\Services\PledgeService;
use App\Traits\WithFormResponseMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Give: a tithe, thanksgiving, free-will gift, a gift to a named project, or
 * a pledge being redeemed. One ledger - this writes the same kind of row a
 * Mass offering does. A Mass offering itself is never taken here; it belongs
 * to the booking it pays for.
 *
 * The menu's Tithe and Pledge redemption links open this page with their
 * purpose chosen, so each has its own address and heading but one payment
 * road. A tithe says which months it covers, and a redemption which appeal or
 * project it is for - both printed on the receipt. A member who has a pledge
 * on record towards the chosen appeal sees it with its balance, and the
 * payment comes off it.
 */
new #[Layout('layouts::site')] class extends Component
{
    use WithFileUploads, WithFormResponseMessage;

    #[Url]
    public string $purpose = 'donation';

    #[Url]
    public ?int $project_id = null;

    public ?string $amount = null;

    public string $method = '';

    public $evidence = null;

    public string $transfer_date = '';

    public string $transfer_reference = '';

    /** First and last month a tithe covers, "2026-10". */
    public string $tithe_from = '';

    public string $tithe_to = '';

    /** What a pledge is redeemed towards: "appeal:3", "project:7" or "other". */
    #[Url(as: 'towards')]
    public string $target = '';

    /** The payer's own recorded pledge it comes off, when they have one. */
    public ?int $pledge_id = null;

    /** For "other": what the pledge was. */
    public string $pledge_note = '';

    public function mount(): void
    {
        kSetSiteTitle('support-us', match ($this->purpose) {
            TransactionGroupEnum::TITHE->value => 'tithe',
            TransactionGroupEnum::PLEDGE->value => 'pledge-redemption',
            default => 'give',
        });

        if ($this->project_id) {
            $this->purpose = TransactionGroupEnum::PROJECT->value;
        }

        $this->tithe_from = $this->tithe_to = kParishNow()->format('Y-m');

        if ($this->target !== '' && $this->target !== 'other' && ! $this->redemptionTargets->has($this->target)) {
            $this->target = '';
        }

        $this->pickPledge();
    }

    #[Computed]
    public function projects(): Collection
    {
        return app(ParishContentService::class)->projects()->filter(fn (Project $project) => $project->isCollecting())->values();
    }

    /**
     * @return Collection<string, Model>
     */
    #[Computed]
    public function redemptionTargets(): Collection
    {
        return app(PledgeService::class)->redemptionTargets();
    }

    /**
     * The signed-in payer's open pledges towards the chosen target.
     */
    #[Computed]
    public function myPledges(): Collection
    {
        if (! auth()->check() || ! $this->isPledge() || $this->target === '' || $this->target === 'other') {
            return collect();
        }

        return app(PledgeService::class)->openForTarget(auth()->user(), $this->pledgeTarget());
    }

    #[Computed]
    public function vendors(): array
    {
        // Only the vendors holding this collection's split account, when it
        // keeps one.
        [$group, $holder] = $this->collection();

        return app(ParishPaymentService::class)->vendorsFor($group, [['allocatable' => $holder]]);
    }

    #[Computed]
    public function transferAccount(): ?BankAccount
    {
        [$group, $holder] = $this->collection();

        return app(ParishPaymentService::class)->transferAccountFor($group, [['allocatable' => $holder]]);
    }

    /**
     * The purpose and holder the chosen gift is collected under - what both a
     * transfer account and a split account are looked up by.
     *
     * @return array{0: TransactionGroupEnum, 1: ?Model}
     */
    protected function collection(): array
    {
        $group = TransactionGroupEnum::tryFrom($this->purpose) ?? TransactionGroupEnum::DONATION;

        $holder = match (true) {
            $group->isProject() => $this->projects->firstWhere('id', $this->project_id),
            $this->isPledge() => $this->pledgeTarget(),
            default => null,
        };

        // A redemption is recorded under the purpose share() gives it: its
        // pledge's own when one is on record, else a project gift or a plain
        // redemption - so the split looked up here is the one give() takes.
        if ($this->isPledge()) {
            $pledge = $this->chosenPledge();

            $group = match (true) {
                $pledge !== null => app(PledgeService::class)->groupFor($pledge->pledgeable),
                $holder instanceof Project => TransactionGroupEnum::PROJECT,
                default => TransactionGroupEnum::PLEDGE,
            };
        }

        return [$group, $holder];
    }

    public function isPledge(): bool
    {
        return $this->purpose === TransactionGroupEnum::PLEDGE->value;
    }

    protected function pledgeTarget(): ?Model
    {
        return $this->redemptionTargets->get($this->target);
    }

    protected function chosenPledge(): ?Pledge
    {
        return $this->myPledges->first(fn (array $row) => $row['pledge']->id === $this->pledge_id)['pledge'] ?? null;
    }

    /**
     * Choosing what the pledge was for puts the payer's own pledge towards it
     * in place, so the balance shows without another click.
     */
    public function updatedTarget(): void
    {
        unset($this->myPledges, $this->transferAccount, $this->vendors);
        $this->pickPledge();
    }

    public function updatedPurpose(): void
    {
        unset($this->myPledges, $this->transferAccount, $this->vendors);
        $this->pickPledge();
    }

    protected function pickPledge(): void
    {
        $this->pledge_id = $this->myPledges->first()['pledge']->id ?? null;
    }

    protected function rules(): array
    {
        return [
            'purpose' => ['required', Rule::in(array_map(fn ($case) => $case->value, TransactionGroupEnum::givingPurposes()))],
            'project_id' => [Rule::requiredIf(fn () => $this->purpose === TransactionGroupEnum::PROJECT->value), 'nullable', Rule::in($this->projects->pluck('id')->all())],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'method' => ['required', 'string'],
            'evidence' => [Rule::requiredIf(fn () => $this->method === 'transfer'), 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'transfer_date' => ['nullable', 'date'],
            'transfer_reference' => ['nullable', 'string', 'max:120'],
            // A tithe may be paid ahead or to catch up, so any month will do -
            // as long as the range runs forwards.
            'tithe_from' => [Rule::requiredIf(fn () => $this->purpose === TransactionGroupEnum::TITHE->value), 'nullable', 'date_format:Y-m'],
            'tithe_to' => [Rule::requiredIf(fn () => $this->purpose === TransactionGroupEnum::TITHE->value), 'nullable', 'date_format:Y-m', 'after_or_equal:tithe_from'],
            'target' => [Rule::requiredIf(fn () => $this->isPledge()), 'nullable', Rule::in([...$this->redemptionTargets->keys()->all(), 'other'])],
            'pledge_id' => ['nullable', 'integer'],
            'pledge_note' => [Rule::requiredIf(fn () => $this->isPledge() && $this->target === 'other'), 'nullable', 'string', 'max:150'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'project_id' => 'project', 'evidence' => 'transfer slip', 'tithe_from' => 'first month', 'tithe_to' => 'last month',
            'target' => 'what the pledge was for', 'pledge_note' => 'pledge description',
        ];
    }

    /**
     * "October 2026", "October - December 2026" or "December 2026 - January 2027".
     */
    protected function titheMonths(): string
    {
        $from = CarbonImmutable::createFromFormat('Y-m', $this->tithe_from)->startOfMonth();
        $to = CarbonImmutable::createFromFormat('Y-m', $this->tithe_to)->startOfMonth();

        return match (true) {
            $from->equalTo($to) => $from->format('F Y'),
            $from->year === $to->year => $from->format('F').' - '.$to->format('F Y'),
            default => $from->format('F Y').' - '.$to->format('F Y'),
        };
    }

    /**
     * The one share this payment is, its description and what it is "against",
     * or the reason it cannot be taken.
     *
     * @return array{0: array<string, mixed>, 1: string, 2: ?Model}|string
     */
    protected function share(float $amount): array|string
    {
        $group = TransactionGroupEnum::from($this->purpose);

        if ($group === TransactionGroupEnum::TITHE) {
            $months = $this->titheMonths();

            return [['group' => $group, 'amount' => $amount, 'allocatable' => null, 'note' => $months], "Tithe - {$months}", null];
        }

        if ($this->isPledge()) {
            $pledges = app(PledgeService::class);

            if ($pledge = $this->chosenPledge()) {
                if ($problem = $pledges->redemptionProblem($pledge, $amount)) {
                    return $problem;
                }

                return [$pledges->allocationFor($pledge, $amount), 'Pledge redemption - '.$pledge->targetLabel(), $pledge];
            }

            // No pledge on record: still a redemption, towards the appeal or
            // project chosen, or the payer's own description of it.
            $target = $this->pledgeTarget();
            $label = $target ? $pledges->targetLabel($target) : trim($this->pledge_note);

            return [[
                'group' => $target instanceof Project ? TransactionGroupEnum::PROJECT : TransactionGroupEnum::PLEDGE,
                'amount' => $amount,
                'allocatable' => $target,
                'note' => 'Pledge: '.$label,
            ], "Pledge redemption - {$label}", $target];
        }

        $project = $group->isProject() ? $this->projects->firstWhere('id', $this->project_id) : null;

        return [['group' => $group, 'amount' => $amount, 'allocatable' => $project], $project ? "Gift to {$project->title}" : $group->label(), $project];
    }

    public function give(): mixed
    {
        if (! auth()->check()) {
            session()->put('url.intended', route('give', array_filter(['purpose' => $this->purpose, 'project_id' => $this->project_id, 'towards' => $this->target ?: null])));

            return $this->redirectRoute('login', navigate: true);
        }

        $this->validate();

        $share = $this->share((float) $this->amount);

        $this->respondError(\is_string($share) ? $share : '', \is_string($share));

        [$allocation, $description, $against] = $share;

        $result = app(ParishPaymentService::class)->give(
            auth()->user(),
            (float) $this->amount,
            [$allocation],
            $this->method,
            $this->evidence,
            ['date' => $this->transfer_date ?: null, 'reference' => $this->transfer_reference ?: null],
            $against,
            $description,
        );

        $this->respondError(\is_string($result) ? $result : '', \is_string($result));

        /** @var Transaction $result */
        if ($result->gateway?->gateway_url) {
            return $this->redirect($result->gateway->gateway_url);
        }

        session()->flash('status', __('Transfer submitted — awaiting verification. Your receipt will be issued once the parish confirms the money has arrived.'));

        return $this->redirectRoute('user.transactions', navigate: true);
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('Support Us')" :title="match ($purpose) { 'tithe' => __('Pay your tithe'), 'pledge' => __('Redeem a pledge'), default => __('Give to the parish') }">
        {{ match ($purpose) {
            'tithe' => __('Your tithe supports the life and mission of :parish. Say which months it covers and they are printed on your receipt.', ['parish' => data_get($_configs, 'name')]),
            'pledge' => __('Pay towards a pledge you made to :parish. If your pledge is on record, you will see what is left on it.', ['parish' => data_get($_configs, 'name')]),
            default => __('Thank you for supporting the life and mission of :parish. Every gift is recorded and receipted once it is verified.', ['parish' => data_get($_configs, 'name')]),
        } }}
        @auth
            <x-slot:actions>
                @if ($purpose === 'pledge')
                    <flux:button :href="route('user.pledges')" icon="hand-raised" wire:navigate>{{ __('My pledges') }}</flux:button>
                @endif
                <flux:button :href="route('user.transactions')" icon="receipt-percent" wire:navigate>{{ __('My giving') }}</flux:button>
            </x-slot:actions>
        @endauth
    </x-parish.page-intro>

    <div class="mx-auto w-full max-w-3xl px-4 py-12 sm:px-6">
        <form wire:submit="give" class="space-y-6 rounded-2xl border border-slate-200 bg-white p-6 dark:border-white/10 dark:bg-slate-900">
            @guest
                <flux:callout icon="user-circle">{{ __('You will be asked to sign in before paying, so your receipt can be kept on your account.') }}</flux:callout>
            @endguest

            <flux:radio.group wire:model.live="purpose" :label="__('What is your gift for?')" variant="cards" class="grid gap-3 sm:grid-cols-2">
                @foreach (TransactionGroupEnum::givingPurposes() as $case)
                    @continue($case->isProject() && $this->projects->isEmpty())
                    <flux:radio :value="$case->value" :label="$case->label()" />
                @endforeach
            </flux:radio.group>

            @if ($purpose === 'project')
                <flux:select wire:model="project_id" :label="__('Project')" badge="required">
                    <flux:select.option value="">{{ __('Choose a project') }}</flux:select.option>
                    @foreach ($this->projects as $project)
                        <flux:select.option :value="$project->id">{{ $project->title }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($purpose === 'tithe')
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input type="month" wire:model="tithe_from" :label="__('From month')" badge="required" />
                    <flux:input type="month" wire:model="tithe_to" :label="__('To month')" badge="required" :description="__('The same month if it is for one month.')" />
                </div>
            @endif

            @if ($this->isPledge())
                <flux:select wire:model.live="target" :label="__('What was your pledge for?')" badge="required">
                    <flux:select.option value="">{{ __('Choose one') }}</flux:select.option>
                    @foreach ($this->redemptionTargets as $key => $option)
                        <flux:select.option :value="$key">{{ $option->label() }}</flux:select.option>
                    @endforeach
                    <flux:select.option value="other">{{ __('Something else - I will describe it') }}</flux:select.option>
                </flux:select>

                @if ($target === 'other')
                    <flux:input wire:model="pledge_note" :label="__('Describe the pledge')" badge="required" :placeholder="__('e.g. Thanksgiving pledge, August 2026')" />
                @endif

                @if ($this->myPledges->isNotEmpty())
                    <flux:radio.group wire:model.live="pledge_id" :label="__('Your pledge on record')" variant="cards" class="grid gap-3">
                        @foreach ($this->myPledges as $row)
                            <flux:radio :value="$row['pledge']->id"
                                :label="__('Pledged :amount on :date', ['amount' => kMoneyFormat($row['pledge']->amount, convert: false, decodeHtml: true), 'date' => $row['pledge']->pledged_on->format('j M Y')])"
                                :description="__(':paid paid - :left left', ['paid' => kMoneyFormat($row['redeemed'], convert: false, decodeHtml: true), 'left' => kMoneyFormat($row['balance'], convert: false, decodeHtml: true)])" />
                        @endforeach
                        <flux:radio value="" :label="__('Not one of these')" :description="__('Recorded as a redemption, without changing a pledge balance.')" />
                    </flux:radio.group>
                @endif
            @endif

            <div class="max-w-xs">
                <x-form.money-field wire:model.live="amount" :label="__('Amount')" badge="required" />
            </div>

            <x-parish.payment-fields :vendors="$this->vendors" :account="$this->transferAccount" :amount="(float) $amount" :method="$method" />

            <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-white/5">
                <flux:button type="submit" variant="primary" icon="heart" wire:loading.attr="disabled" wire:target="give, evidence">
                    {{ $method === 'transfer' ? __('Submit transfer') : match ($purpose) { 'tithe' => __('Pay tithe'), 'pledge' => __('Pay pledge'), default => __('Give') } }}
                </flux:button>
            </div>
        </form>

        <p class="mt-6 text-sm text-slate-500">{{ __('Booking a Mass? The offering is taken on the booking itself.') }} <a href="{{ route('mass.book') }}" class="font-medium text-brand-700 underline dark:text-brand-300">{{ __('Book a Mass') }}</a></p>
    </div>
</div>
