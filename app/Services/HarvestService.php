<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\HarvestCommitteeRoleEnum;
use App\Enums\HarvestStageEnum;
use App\Enums\StatusActivity;
use App\Enums\StatusDefault;
use App\Enums\StatusTransaction;
use App\Enums\StatusYes;
use App\Enums\TransactionGroupEnum;
use App\Models\HarvestActivity;
use App\Models\HarvestCommitteeMember;
use App\Models\HarvestYear;
use App\Models\LevyAssessment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Models\Zone;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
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
     * The current year's committee as people to contact, chairman first. Every
     * parishioner pays into the harvest, so every parishioner gets the numbers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function committeeContacts(?HarvestYear $year = null): array
    {
        $year ??= $this->current();

        if (! $year) {
            return [];
        }

        return $year->committee()
            ->active()
            ->inFlowOrder()
            ->with('user:id,name,email,phone_number,phone_dial_code,vocation,avatar')
            ->get()
            ->filter(fn (HarvestCommitteeMember $seat) => $seat->user)
            ->map(fn (HarvestCommitteeMember $seat) => $seat->user->contactCard($seat->committee_role->label()))
            ->values()
            ->all();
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

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE SUNDAYS

    /**
     * One programme item for every Sunday of the harvest season.
     *
     * Each Sunday between the year's first and final days becomes "Harvest
     * Sunday 1", "Harvest Sunday 2" and so on, ready to be given to the society
     * or zone whose Sunday it is. A Sunday that already has an activity on it is
     * left alone, so running this again after the dates move only fills gaps.
     */
    public function addSundays(HarvestYear $year): int|string
    {
        if (! $year->starts_on || ! $year->ends_on) {
            return 'Set the harvest\'s start and final day first.';
        }

        $taken = $year->activities()->whereNotNull('activity_date')->pluck('activity_date')
            ->map(fn ($date) => CarbonImmutable::parse($date)->toDateString())
            ->all();

        $sundays = collect(CarbonPeriod::create($year->starts_on, $year->ends_on))
            ->map(fn ($date) => CarbonImmutable::instance($date))
            ->filter(fn (CarbonImmutable $date) => $date->isSunday())
            ->values();

        if ($sundays->isEmpty()) {
            return 'There is no Sunday between the start and the final day.';
        }

        $order = (int) $year->activities()->max('flow_order');
        $added = 0;

        DB::transaction(function () use ($year, $sundays, $taken, &$order, &$added) {
            foreach ($sundays as $number => $sunday) {
                if (\in_array($sunday->toDateString(), $taken, true)) {
                    continue;
                }

                $title = 'Harvest Sunday '.($number + 1);

                $year->activities()->create([
                    'title' => $title,
                    'slug' => kSlug($title).'-'.$sunday->format('Ymd'),
                    'activity_date' => $sunday->toDateString(),
                    'harvest_stage' => HarvestStageEnum::PROGRAMME,
                    'activity_status' => StatusActivity::SCHEDULED,
                    'flow_order' => ++$order,
                ]);

                $added++;
            }
        });

        if ($added) {
            app(ActivityLogService::class)->logActivity(ActivityActionEnum::CREATE, " harvest {$year->year}: {$added} Harvest Sunday activities added", model: $year);
        }

        return $added;
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE COMMITTEE
    //
    // Set up afresh each year by whoever holds harvest access - there is no
    // handover from one chairman to the next as there is in a society.

    /**
     * Seat a person on the year's committee. A single seat already held is
     * refused rather than taken over, so the screen says who holds it.
     */
    public function addCommitteeMember(HarvestYear $year, User $person, HarvestCommitteeRoleEnum $role, User $by): HarvestCommitteeMember|string
    {
        if ($year->committee()->where('user_id', $person->id)->exists()) {
            return "{$person->name} is already on the {$year->year} committee.";
        }

        if ($role->isSingleSeat() && $holder = $year->committee()->where('committee_role', $role)->with('user:id,name')->first()) {
            return "{$holder->user?->name} is already {$role->label()}. Remove them first.";
        }

        $member = $year->committee()->create([
            'user_id' => $person->id,
            'committee_role' => $role,
            'flow_order' => (int) $year->committee()->max('flow_order') + 1,
            'status' => StatusDefault::ACTIVE,
            'added_by' => $by->id,
        ]);

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::CREATE, " harvest {$year->year} committee: {$person->name} as {$role->label()}", model: $member);

        return $member;
    }

    public function removeCommitteeMember(HarvestCommitteeMember $member): void
    {
        $description = " harvest {$member->harvestYear?->year} committee: {$member->user?->name} ({$member->committee_role->label()})";
        $member->delete();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::DELETE, $description);
    }
}
