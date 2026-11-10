<?php

use App\Enums\PaymentVendorEnum;
use App\Enums\TransactionGroupEnum;
use App\Models\BankAccount;
use App\Models\Project;
use App\Models\Transaction;
use App\Services\ParishContentService;
use App\Services\ParishPaymentService;
use App\Traits\WithFormResponseMessage;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Give: a tithe, thanksgiving, free-will gift or a gift to a named project.
 * One ledger - this writes the same kind of row a Mass offering does. A Mass
 * offering itself is never taken here; it belongs to the booking it pays for.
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

    public function mount(): void
    {
        kSetSiteTitle('support-us', 'give');

        if ($this->project_id) {
            $this->purpose = TransactionGroupEnum::PROJECT->value;
        }
    }

    #[Computed]
    public function projects(): Collection
    {
        return app(ParishContentService::class)->projects()->filter(fn (Project $project) => $project->isCollecting())->values();
    }

    #[Computed]
    public function vendors(): array
    {
        return PaymentVendorEnum::checkoutOptions();
    }

    #[Computed]
    public function transferAccount(): ?BankAccount
    {
        $group = TransactionGroupEnum::tryFrom($this->purpose) ?? TransactionGroupEnum::DONATION;
        $project = $group->isProject() ? $this->projects->firstWhere('id', $this->project_id) : null;

        return app(ParishPaymentService::class)->transferAccountFor($group, [['allocatable' => $project]]);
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
        ];
    }

    protected function validationAttributes(): array
    {
        return ['project_id' => 'project', 'evidence' => 'transfer slip'];
    }

    public function give(): mixed
    {
        if (! auth()->check()) {
            session()->put('url.intended', route('give', ['purpose' => $this->purpose, 'project_id' => $this->project_id]));

            return $this->redirectRoute('login', navigate: true);
        }

        $this->validate();

        $group = TransactionGroupEnum::from($this->purpose);
        $project = $group->isProject() ? $this->projects->firstWhere('id', $this->project_id) : null;

        $result = app(ParishPaymentService::class)->give(
            auth()->user(),
            (float) $this->amount,
            [['group' => $group, 'amount' => (float) $this->amount, 'allocatable' => $project]],
            $this->method,
            $this->evidence,
            ['date' => $this->transfer_date ?: null, 'reference' => $this->transfer_reference ?: null],
            $project,
            $project ? "Gift to {$project->title}" : $group->label(),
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
    <x-parish.page-intro :eyebrow="__('Support Us')" :title="__('Give to the parish')">
        {{ __('Thank you for supporting the life and mission of :parish. Every gift is recorded and receipted once it is verified.', ['parish' => data_get($_configs, 'name')]) }}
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

            <flux:input type="number" step="0.01" wire:model.live.debounce.400ms="amount" :label="__('Amount')" class="max-w-xs" badge="required" />

            <x-parish.payment-fields :vendors="$this->vendors" :account="$this->transferAccount" :amount="(float) $amount" :method="$method" />

            <div class="flex justify-end border-t border-slate-100 pt-5 dark:border-white/5">
                <flux:button type="submit" variant="primary" icon="heart" wire:loading.attr="disabled" wire:target="give, evidence">
                    {{ $method === 'transfer' ? __('Submit transfer') : __('Give') }}
                </flux:button>
            </div>
        </form>

        <p class="mt-6 text-sm text-slate-500">{{ __('Booking a Mass? The offering is taken on the booking itself.') }} <a href="{{ route('mass.book') }}" class="font-medium text-lime-700 underline dark:text-lime-300">{{ __('Book a Mass') }}</a></p>
    </div>
</div>
