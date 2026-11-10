<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusTransaction;
use App\Enums\TransactionGroupEnum;
use App\Enums\TransactionViaEnum;
use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Models\ParishEvent;
use App\Models\PaymentAllocation;
use App\Models\Pledge;
use App\Models\PledgeAppeal;
use App\Models\Project;
use App\Models\Society;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Pledges and their redemption.
 *
 * A pledge is made at a launching, a thanksgiving or a harvest: a person, a
 * society or a zone promising an amount towards something. It is redeemed by
 * ordinary payments - at the office, by card, by transfer - each allocated to
 * the pledge's own target with the pledge's id beside it. So a project's
 * progress counts redeemed pledges without knowing they were pledges, and what
 * is left on a pledge is always the ledger's answer, never a stored figure.
 */
#[Singleton]
class PledgeService
{
    /**
     * The holders a pledge may be made by, keyed as the form names them.
     *
     * @var array<string, class-string<Model>>
     */
    public const PLEDGERS = ['person' => User::class, 'society' => Society::class, 'zone' => Zone::class];

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // WHAT IS LEFT

    /**
     * Confirmed money redeeming this pledge.
     */
    public function redeemed(Pledge $pledge): float
    {
        return (int) PaymentAllocation::query()
            ->where('pledge_id', $pledge->id)
            ->whereHas('transaction', fn ($query) => $query->where('status', StatusTransaction::CONFIRMED))
            ->sum('amount') / 100;
    }

    public function balance(Pledge $pledge): float
    {
        return max(0, round($pledge->amount - $this->redeemed($pledge), 2));
    }

    /**
     * Every pledge towards a target, with what has been redeemed and what is
     * left. Cancelled pledges come last and count for nothing.
     *
     * @return Collection<int, array{pledge: Pledge, redeemed: float, balance: float}>
     */
    public function ledgerFor(?Model $target): Collection
    {
        return Pledge::query()->towards($target)->with('pledger')->orderByRaw('cancelled_at is not null')->latest('pledged_on')->get()
            ->map(fn (Pledge $pledge) => [
                'pledge' => $pledge,
                'redeemed' => $redeemed = $this->redeemed($pledge),
                'balance' => $pledge->isCancelled() ? 0.0 : max(0, round($pledge->amount - $redeemed, 2)),
            ]);
    }

    /**
     * Pledged, redeemed and outstanding for a target, over standing pledges.
     *
     * @return array{pledged: float, redeemed: float, outstanding: float}
     */
    public function totalsFor(?Model $target): array
    {
        $rows = $this->ledgerFor($target)->reject(fn (array $row) => $row['pledge']->isCancelled());

        return [
            'pledged' => (float) $rows->sum(fn (array $row) => $row['pledge']->amount),
            'redeemed' => (float) $rows->sum('redeemed'),
            'outstanding' => (float) $rows->sum('balance'),
        ];
    }

    /**
     * A person's own pledges that still have something left on them.
     *
     * @return Collection<int, array{pledge: Pledge, redeemed: float, balance: float}>
     */
    public function openFor(User $user): Collection
    {
        return Pledge::query()->standing()
            ->where('pledger_type', $user->getMorphClass())->where('pledger_id', $user->id)
            ->with('pledgeable')->latest('pledged_on')->get()
            ->map(fn (Pledge $pledge) => ['pledge' => $pledge, 'redeemed' => $this->redeemed($pledge), 'balance' => $this->balance($pledge)])
            ->filter(fn (array $row) => $row['balance'] > 0)
            ->values();
    }

    /**
     * A person's open pledges towards one target - what the redemption form
     * offers once they have chosen what they are paying towards.
     *
     * @return Collection<int, array{pledge: Pledge, redeemed: float, balance: float}>
     */
    public function openForTarget(User $user, ?Model $target): Collection
    {
        return $this->openFor($user)
            ->filter(fn (array $row) => $target === null
                ? $row['pledge']->pledgeable_id === null
                : $row['pledge']->pledgeable_type === $target->getMorphClass() && (int) $row['pledge']->pledgeable_id === (int) $target->getKey())
            ->values();
    }

    /**
     * What a payer can redeem a pledge towards: the open appeals, then the
     * projects still collecting. Keyed "appeal:3" / "project:7", the way the
     * form's dropdown names them.
     *
     * @return Collection<string, Model>
     */
    public function redemptionTargets(): Collection
    {
        // Plain collections: an Eloquent one merges by model id and would
        // drop the 'appeal:' / 'project:' keys the dropdown is built on.
        $appeals = PledgeAppeal::query()->active()->inFlowOrder()->get()->toBase()
            ->mapWithKeys(fn (PledgeAppeal $appeal) => ['appeal:'.$appeal->id => $appeal]);

        $projects = app(ParishContentService::class)->projects()->toBase()
            ->filter(fn (Project $project) => $project->isCollecting())
            ->mapWithKeys(fn (Project $project) => ['project:'.$project->id => $project]);

        return $appeals->merge($projects);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // WHO KEEPS THEM

    /**
     * Whoever looks after the target looks after its pledges: harvest staff a
     * harvest's, whoever edits projects a project's, finance the parish's own.
     */
    public function canManage(User $user, ?Model $target): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        return match (true) {
            $target === null => kGate('finance', GateAccessEnum::MODIFY, $user),
            $target instanceof HarvestYear, $target instanceof HarvestActivity => kGate('harvest', GateAccessEnum::MODIFY, $user),
            $target instanceof Project => kGate('parish.projects', GateAccessEnum::MODIFY, $user),
            $target instanceof ParishEvent => kGate('parish.events', GateAccessEnum::MODIFY, $user),
            $target instanceof PledgeAppeal => kGate('finance', GateAccessEnum::MODIFY, $user),
            default => false,
        };
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // RECORDING

    public function formRules(): array
    {
        return [
            'pledge.pledger_kind' => ['required', 'in:'.implode(',', array_keys(self::PLEDGERS))],
            'pledge.pledger_id' => ['required', 'integer'],
            'pledge.amount' => ['required', 'numeric', 'min:1'],
            'pledge.pledged_on' => ['required', 'date', 'before_or_equal:today'],
            // A pledge falls due on or after the day it is made.
            'pledge.due_on' => ['nullable', 'date', 'after_or_equal:pledge.pledged_on'],
            'pledge.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array{pledger_kind: string, pledger_id: int, amount: float|string, pledged_on: string, due_on?: ?string, note?: ?string}  $data
     */
    public function record(?Model $target, array $data, User $by): Pledge|string
    {
        if (! $this->canManage($by, $target)) {
            return 'You cannot record pledges here.';
        }

        $class = self::PLEDGERS[$data['pledger_kind']] ?? null;
        $pledger = $class ? $class::query()->find($data['pledger_id']) : null;

        if (! $pledger) {
            return 'Choose who is making the pledge.';
        }

        $pledge = new Pledge([
            'amount' => (float) $data['amount'],
            'currency' => config('parish.currency', 'NGN'),
            'pledged_on' => $data['pledged_on'],
            'due_on' => ($data['due_on'] ?? null) ?: null,
            'note' => ($data['note'] ?? null) ?: null,
            'recorded_by' => $by->id,
        ]);
        $pledge->pledger()->associate($pledger);
        $pledge->pledgeable()->associate($target);
        $pledge->save();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::CREATE, " pledge: {$pledge->label()} towards {$this->targetLabel($target)}", model: $pledge);

        return $pledge;
    }

    public function cancel(Pledge $pledge, string $reason, User $by): ?string
    {
        if (! $this->canManage($by, $pledge->pledgeable)) {
            return 'You cannot change pledges here.';
        }

        $pledge->cancelled_at = now();
        $pledge->cancel_reason = $reason;
        $pledge->save();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::UPDATE, " pledge cancelled: {$pledge->label()} - {$reason}", model: $pledge);

        return null;
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // REDEEMING

    /**
     * What a payment towards this pledge is, as a ledger allocation. The share
     * goes to the pledge's target under the target's own purpose, so it lands in
     * the project's or the harvest's figures; the pledge id rides along.
     */
    public function allocationFor(Pledge $pledge, float $amount): array
    {
        $target = $pledge->pledgeable;
        $pledger = $pledge->pledger;

        return [
            'group' => $this->groupFor($target),
            'amount' => $amount,
            'allocatable' => $target,
            'harvest_year_id' => match (true) {
                $target instanceof HarvestYear => $target->id,
                $target instanceof HarvestActivity => $target->harvest_year_id,
                default => null,
            },
            'society_id' => $pledger instanceof Society ? $pledger->id : null,
            'zone_id' => $pledger instanceof Zone ? $pledger->id : null,
            'pledge_id' => $pledge->id,
            'note' => 'Pledge: '.$this->targetLabel($target),
        ];
    }

    public function groupFor(?Model $target): TransactionGroupEnum
    {
        return match (true) {
            $target instanceof Project => TransactionGroupEnum::PROJECT,
            $target instanceof HarvestYear, $target instanceof HarvestActivity => TransactionGroupEnum::HARVEST_LEVY,
            $target instanceof PledgeAppeal => TransactionGroupEnum::PLEDGE,
            default => TransactionGroupEnum::DONATION,
        };
    }

    /**
     * Why this amount cannot go towards this pledge, or null when it can. A
     * payment larger than what is left is refused rather than half-applied.
     */
    public function redemptionProblem(Pledge $pledge, float $amount): ?string
    {
        if ($pledge->isCancelled()) {
            return 'This pledge was cancelled.';
        }

        $balance = $this->balance($pledge);

        if ($balance <= 0) {
            return 'This pledge has been fully redeemed.';
        }

        if (round($amount, 2) > $balance) {
            return 'That is more than is left on the pledge ('.kMoneyFormat($balance, convert: false, decodeHtml: true).').';
        }

        return null;
    }

    /**
     * Money handed in at the office against a pledge.
     */
    public function recordRedemption(Pledge $pledge, float $amount, TransactionViaEnum $method, User $by, bool $verify, ?string $reference = null, ?string $receivedAt = null): Transaction|string
    {
        if (! $this->canManage($by, $pledge->pledgeable)) {
            return 'You cannot record payments for these pledges.';
        }

        if ($reason = $this->redemptionProblem($pledge, $amount)) {
            return $reason;
        }

        $pledger = $pledge->pledger;

        return app(ParishPaymentService::class)->recordManual(
            ['name' => $pledge->pledgerName(), 'email' => $pledger instanceof User ? $pledger->email : null, 'phone' => $pledger instanceof User ? $pledger->phoneInternational() : null],
            $method,
            $amount,
            [$this->allocationFor($pledge, $amount)],
            $by,
            $verify,
            $receivedAt,
            $reference,
            owner: $pledger instanceof User ? $pledger : null,
            against: $pledge,
            description: 'Pledge redemption - '.$pledge->targetLabel(),
        );
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // TOOLS

    public function targetLabel(?Model $target): string
    {
        return match (true) {
            $target === null => 'the parish',
            $target instanceof HarvestYear => "harvest {$target->year}",
            method_exists($target, 'label') => (string) $target->label(),
            default => class_basename($target),
        };
    }

    /**
     * The target named by a locked morph pair on a component, or null for the
     * parish. A pair naming nothing real is a 404.
     */
    public function resolveTarget(?string $type, ?int $id): ?Model
    {
        if (! $type) {
            return null;
        }

        $class = Relation::getMorphedModel($type) ?? $type;

        abort_unless(class_exists($class) && is_subclass_of($class, Model::class), 404);

        return $class::query()->findOrFail($id);
    }
}
