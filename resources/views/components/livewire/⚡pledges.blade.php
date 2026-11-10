<?php

use App\Enums\TransactionViaEnum;
use App\Models\Pledge;
use App\Models\Society;
use App\Models\Zone;
use App\Services\PledgeService;
use App\Traits\WithFormResponseMessage;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The pledges towards one target - a project, a harvest, the parish - with
 * what each has redeemed and what is left.
 *
 *     <livewire:livewire.pledges :target-type="$project->getMorphClass()" :target-id="$project->id" />
 *     <livewire:livewire.pledges />                                              (the parish)
 *
 * Staff record a pledge, record money handed in against one, or cancel one.
 * The figures are read from the ledger on every render.
 */
new class extends Component
{
    use WithFormResponseMessage;

    #[Locked]
    public ?string $targetType = null;

    #[Locked]
    public ?int $targetId = null;

    /** @var array<string, mixed> */
    public array $pledge = [];

    public ?int $redeemingId = null;

    /** @var array<string, mixed> */
    public array $redemption = [];

    public ?int $cancellingId = null;

    public string $cancelReason = '';

    public function mount(): void
    {
        abort_unless($this->canManage, 404);
    }

    protected function target(): ?Model
    {
        return app(PledgeService::class)->resolveTarget($this->targetType, $this->targetId);
    }

    #[Computed]
    public function canManage(): bool
    {
        return app(PledgeService::class)->canManage(auth()->user(), $this->target());
    }

    #[Computed]
    public function rows(): Collection
    {
        return app(PledgeService::class)->ledgerFor($this->target());
    }

    #[Computed]
    public function totals(): array
    {
        return app(PledgeService::class)->totalsFor($this->target());
    }

    #[Computed]
    public function societies(): Collection
    {
        return Society::query()->societiesOnly()->active()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function zones(): Collection
    {
        return Zone::query()->active()->inFlowOrder()->get(['id', 'name']);
    }

    protected function findPledge(int $id): Pledge
    {
        return Pledge::query()->towards($this->target())->findOrFail($id);
    }

    #[On('personPicked')]
    public function whenPersonPicked(int $id, string $slot): void
    {
        if ($slot === 'pledger-'.$this->getId()) {
            $this->pledge['pledger_id'] = $id;
        }
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // PLEDGING

    public function create(): void
    {
        abort_unless($this->canManage, 404);

        $this->pledge = ['pledger_kind' => 'person', 'pledger_id' => null, 'amount' => null, 'pledged_on' => kParishNow()->toDateString(), 'due_on' => null, 'note' => ''];
        $this->resetValidation();

        Flux::modal('pledgeModal-'.$this->getId())->show();
    }

    public function updatedPledgePledgerKind(): void
    {
        $this->pledge['pledger_id'] = null;
    }

    public function save(): bool
    {
        $service = app(PledgeService::class);

        $this->validate($service->formRules(), ['pledge.pledger_id.required' => __('Choose who is making the pledge.')], ['pledge.due_on' => 'due date']);

        $result = $service->record($this->target(), $this->pledge, auth()->user());
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        Flux::modal('pledgeModal-'.$this->getId())->close();
        unset($this->rows, $this->totals);

        return $this->respondSuccess(__('Pledge recorded.'));
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // REDEEMING AT THE OFFICE

    public function startRedeem(int $id): void
    {
        $pledge = $this->findPledge($id);

        $this->redeemingId = $pledge->id;
        $this->redemption = [
            'amount' => app(PledgeService::class)->balance($pledge),
            'method' => TransactionViaEnum::CASH->value,
            'reference' => '',
            'received_at' => kParishNow()->format('Y-m-d\TH:i'),
            'verify' => true,
        ];
        $this->resetValidation();

        Flux::modal('redeemModal-'.$this->getId())->show();
    }

    public function redeem(): bool
    {
        $this->validate([
            'redemption.amount' => ['required', 'numeric', 'min:1'],
            'redemption.method' => ['required', Rule::in(array_map(fn ($method) => $method->value, TransactionViaEnum::manualMethods()))],
            'redemption.reference' => ['nullable', 'string', 'max:190'],
            // Compared on the parish clock, which the field is filled in on - "now"
            // in the app's own zone would put a payment received this minute an
            // hour in the future.
            'redemption.received_at' => ['required', 'date', 'before_or_equal:'.kParishNow()->addMinute()->format('Y-m-d H:i')],
            'redemption.verify' => ['boolean'],
        ], [], ['redemption.received_at' => 'date received']);

        $result = app(PledgeService::class)->recordRedemption(
            $this->findPledge($this->redeemingId),
            (float) $this->redemption['amount'],
            TransactionViaEnum::from($this->redemption['method']),
            auth()->user(),
            (bool) $this->redemption['verify'],
            $this->redemption['reference'] ?: null,
            $this->redemption['received_at'],
        );
        $this->respondError(\is_string($result) ? __($result) : '', \is_string($result));

        Flux::modal('redeemModal-'.$this->getId())->close();
        unset($this->rows, $this->totals);

        return $this->respondSuccess($result->status->isConfirmed() ? __('Payment recorded against the pledge.') : __('Payment recorded. It counts once verified.'));
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // CANCELLING

    public function startCancel(int $id): void
    {
        $this->cancellingId = $this->findPledge($id)->id;
        $this->reset('cancelReason');

        Flux::modal('cancelPledgeModal-'.$this->getId())->show();
    }

    public function cancel(): bool
    {
        $this->validate(['cancelReason' => ['required', 'string', 'max:255']], [], ['cancelReason' => 'reason']);

        $reason = app(PledgeService::class)->cancel($this->findPledge($this->cancellingId), $this->cancelReason, auth()->user());
        $this->respondError(__($reason ?? ''), $reason !== null);

        Flux::modal('cancelPledgeModal-'.$this->getId())->close();
        unset($this->rows, $this->totals);

        return $this->respondSuccess(__('Pledge cancelled.'));
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <dl class="grid grid-cols-3 gap-4 text-sm">
            <div><dt class="text-slate-500">{{ __('Pledged') }}</dt><dd class="font-semibold tabular-nums">{!! kMoneyFormat($this->totals['pledged'], convert: false) !!}</dd></div>
            <div><dt class="text-slate-500">{{ __('Redeemed') }}</dt><dd class="font-semibold tabular-nums text-green-700 dark:text-green-400">{!! kMoneyFormat($this->totals['redeemed'], convert: false) !!}</dd></div>
            <div><dt class="text-slate-500">{{ __('Outstanding') }}</dt><dd class="font-semibold tabular-nums text-amber-700 dark:text-amber-400">{!! kMoneyFormat($this->totals['outstanding'], convert: false) !!}</dd></div>
        </dl>
        <flux:button variant="primary" icon="plus" wire:click="create" class="shrink-0">{{ __('Record pledge') }}</flux:button>
    </div>

    @if ($this->rows->isEmpty())
        <p class="rounded-lg border border-slate-200 p-4 text-sm text-slate-500 dark:border-white/10">{{ __('No pledges yet.') }}</p>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Pledged by') }}</flux:table.column>
                <flux:table.column>{{ __('Pledged') }}</flux:table.column>
                <flux:table.column>{{ __('Redeemed') }}</flux:table.column>
                <flux:table.column>{{ __('Left') }}</flux:table.column>
                <flux:table.column>{{ __('Due') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->rows as $row)
                    @php($item = $row['pledge'])
                    <flux:table.row wire:key="pledge-{{ $item->id }}" @class(['opacity-60' => $item->isCancelled()])>
                        <flux:table.cell>
                            <span class="font-medium">{{ $item->pledgerName() }}</span>
                            <span class="block text-xs text-slate-500">{{ $item->pledged_on->format('j M Y') }}@if ($item->note) · {{ $item->note }}@endif</span>
                            @if ($item->isCancelled())<span class="block text-xs text-red-700 dark:text-red-300">{{ __('Cancelled: :reason', ['reason' => $item->cancel_reason]) }}</span>@endif
                        </flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($item->amount, convert: false) !!}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{!! kMoneyFormat($row['redeemed'], convert: false) !!}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">
                            @if ($item->isCancelled())
                                —
                            @elseif ($row['balance'] <= 0)
                                <flux:badge size="sm" color="green">{{ __('Redeemed') }}</flux:badge>
                            @else
                                {!! kMoneyFormat($row['balance'], convert: false) !!}
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $item->due_on?->format('j M Y') ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="text-right whitespace-nowrap">
                            @if (! $item->isCancelled() && $row['balance'] > 0)
                                <flux:button size="sm" wire:click="startRedeem({{ $item->id }})">{{ __('Record payment') }}</flux:button>
                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="startCancel({{ $item->id }})" :aria-label="__('Cancel pledge')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal :name="'pledgeModal-'.$this->getId()" class="md:w-xl">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ __('Record a pledge') }}</flux:heading>
            <flux:radio.group wire:model.live="pledge.pledger_kind" variant="segmented" :label="__('Pledged by')">
                <flux:radio value="person" :label="__('A person')" />
                <flux:radio value="society" :label="__('A society')" />
                <flux:radio value="zone" :label="__('A zone')" />
            </flux:radio.group>
            @if (($pledge['pledger_kind'] ?? 'person') === 'person')
                <livewire:livewire.person-picker :slot="'pledger-'.$this->getId()" wire:key="pledger-picker-{{ $this->getId() }}-{{ $pledge['pledged_on'] ?? '' }}" />
            @elseif ($pledge['pledger_kind'] === 'society')
                <flux:select wire:model="pledge.pledger_id" :label="__('Society')">
                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                    @foreach ($this->societies as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
            @else
                <flux:select wire:model="pledge.pledger_id" :label="__('Zone')">
                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                    @foreach ($this->zones as $item)<flux:select.option :value="$item->id">{{ $item->name }}</flux:select.option>@endforeach
                </flux:select>
            @endif
            <flux:error name="pledge.pledger_id" />
            <x-form.money-field wire:model="pledge.amount" :label="__('Amount pledged')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="date" wire:model="pledge.pledged_on" :max="kParishNow()->toDateString()" :label="__('Pledged on')" />
                <flux:input type="date" wire:model="pledge.due_on" :min="kParishNow()->toDateString()" :label="__('To be redeemed by (optional)')" />
            </div>
            <flux:input wire:model="pledge.note" :label="__('Note')" :placeholder="__('e.g. At the launching, 5 October')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Record pledge') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal :name="'redeemModal-'.$this->getId()" class="md:w-lg">
        <form wire:submit="redeem" class="space-y-4">
            <flux:heading size="lg">{{ __('Payment towards a pledge') }}</flux:heading>
            <x-form.money-field wire:model="redemption.amount" :label="__('Amount received')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="redemption.method" :label="__('Paid by')">
                    @foreach (TransactionViaEnum::manualMethods() as $method)
                        <flux:select.option :value="$method->value">{{ $method->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input type="datetime-local" wire:model="redemption.received_at" :max="kParishNow()->format('Y-m-d\TH:i')" :label="__('Received')" />
            </div>
            <flux:input wire:model="redemption.reference" :label="__('Slip / POS / transfer reference')" :placeholder="__('Optional, but stops it being entered twice')" />
            <flux:switch wire:model="redemption.verify" :label="__('I have counted or checked this money')" :description="__('Off leaves it for a second person to verify before it counts.')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Record payment') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal :name="'cancelPledgeModal-'.$this->getId()" class="md:w-md">
        <form wire:submit="cancel" class="space-y-4">
            <flux:heading size="lg">{{ __('Cancel this pledge') }}</flux:heading>
            <flux:input wire:model="cancelReason" :label="__('Reason')" :placeholder="__('e.g. Withdrawn by the pledger')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">{{ __('Keep it') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Cancel pledge') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
