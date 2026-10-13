<?php

namespace App\Services;

use App\Enums\StatusActivity;
use App\Enums\StatusTransaction;
use App\Enums\StatusYes;
use App\Enums\TransactionGroupEnum;
use App\Models\HarvestActivity;
use App\Models\HarvestYear;
use App\Models\LevyAssessment;
use App\Models\PaymentAllocation;
use App\Models\Zone;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The annual harvest: which year is current, what comes next in its programme,
 * and how levies stand.
 *
 * A balance is never stored. It is the assessment less the verified levy money
 * allocated to the same subject in the same year, read fresh every time, so a
 * pending transfer cannot reduce it and a refund puts it back on its own.
 */
#[Singleton]
class HarvestService
{
    /**
     * The year an administrator has marked current, if it is published.
     */
    public function current(): ?HarvestYear
    {
        return HarvestYear::query()->current()->active()->first();
    }

    /**
     * Make one year current and every other year not. Done in one transaction so
     * there is never a moment with two current years, or none.
     */
    public function makeCurrent(HarvestYear $year): void
    {
        DB::transaction(function () use ($year) {
            HarvestYear::query()->whereKeyNot($year->id)->update(['is_current' => StatusYes::NO]);

            $year->is_current = StatusYes::YES;
            $year->save();
        });
    }

    /**
     * The next activity still to happen - by its actual date and status, not by
     * its place in the list. Postponed activities without a new date are skipped.
     */
    public function nextActivity(HarvestYear $year): ?HarvestActivity
    {
        return $year->activities()
            ->whereIn('activity_status', [StatusActivity::SCHEDULED, StatusActivity::POSTPONED])
            ->whereDate('activity_date', '>=', kParishNow()->toDateString())
            ->orderBy('activity_date')
            ->orderBy('start_time')
            ->first();
    }

    /**
     * Verified levy money for one assessed subject in one year.
     */
    public function paidAgainst(LevyAssessment $assessment): float
    {
        $column = match ($assessment->assessable_type) {
            (new Zone)->getMorphClass() => 'zone_id',
            default => 'society_id',
        };

        return (int) PaymentAllocation::query()
            ->where('harvest_year_id', $assessment->harvest_year_id)
            ->where('allocation_group', TransactionGroupEnum::HARVEST_LEVY)
            ->where($column, $assessment->assessable_id)
            ->whereHas('transaction', fn ($query) => $query->where('status', StatusTransaction::CONFIRMED))
            ->sum('amount') / 100;
    }

    /**
     * Every assessment for a year with what has been paid and what is left.
     * Staff-only: individual balances are never published.
     *
     * @return Collection<int, array{assessment: LevyAssessment, paid: float, balance: float}>
     */
    public function balances(HarvestYear $year): Collection
    {
        return $year->assessments()->with('assessable')->get()->map(function (LevyAssessment $assessment) {
            $paid = $this->paidAgainst($assessment);

            return [
                'assessment' => $assessment,
                'paid' => $paid,
                'balance' => round((float) $assessment->amount - $paid, 2),
            ];
        });
    }

    /**
     * The aggregate verified total for a year - levies and contributions - for
     * the public progress figure, when an administrator has chosen to show it.
     */
    public function verifiedTotal(HarvestYear $year): float
    {
        return (int) PaymentAllocation::query()
            ->where('harvest_year_id', $year->id)
            ->whereHas('transaction', fn ($query) => $query->where('status', StatusTransaction::CONFIRMED))
            ->sum('amount') / 100;
    }
}
