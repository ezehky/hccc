<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusMembership;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\SocietyOfficer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may act for which society, and every change to its roll and executive.
 *
 * A society officer is an ordinary member account with a current term in
 * society_officers - nothing else grants society access, and certainly not a
 * society chosen on somebody's own profile. Every society screen asks this
 * service, with the society taken from the record being touched, never from a
 * value the browser could change.
 *
 * The questions, and their answers:
 *
 *  - may open the society dashboard: any current officer;
 *  - may see the roster's contact details and add members: the president and
 *    the secretary, and whichever other current officers the president names;
 *  - may appoint officers: see appointableRoles(). A change of executive is a
 *    handover in three steps - the outgoing president or secretary appoints
 *    the new president and secretary, those two appoint everybody else, and
 *    then they retire the previous executive.
 *
 * Nobody here gives a staff role. A role opens the admin workspace, and only
 * an administrator - who may be the parish priest - hands one out.
 */
#[Singleton]
class SocietyService
{
    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // ACCESS

    /**
     * The active societies this account currently holds an office in.
     *
     * @return Collection<int, Society>
     */
    public function societiesFor(User $user): Collection
    {
        return Society::query()
            ->active()
            ->whereHas('officers', fn ($query) => $query->current()->where('user_id', $user->id))
            ->orderBy('name')
            ->get();
    }

    /**
     * The account's current office in the society - its senior one, if it
     * holds two.
     */
    public function currentOffice(User $user, Society|int $society): ?SocietyOfficer
    {
        return SocietyOfficer::query()
            ->current()
            ->where('society_id', $society instanceof Society ? $society->id : $society)
            ->where('user_id', $user->id)
            ->get()
            ->sortBy(fn (SocietyOfficer $office) => $office->officer_role->rank())
            ->first();
    }

    public function isOfficer(User $user, Society|int $society): bool
    {
        return $this->currentOffice($user, $society) !== null;
    }

    /**
     * Stop here unless the account holds an office in this society. A 404 rather
     * than a 403, so a guessed id says nothing about what exists.
     */
    public function authorize(User $user, Society|int $society): void
    {
        abort_unless($this->isOfficer($user, $society), 404);
    }

    /**
     * Whether the account may read the roster's contact details and add people
     * to it.
     */
    public function canManageMembers(User $user, Society|int $society): bool
    {
        if ($user->isAdmin()) {
            return kGate('societies.societies-list', GateAccessEnum::MODIFY, $user);
        }

        return SocietyOfficer::query()
            ->current()
            ->where('society_id', $society instanceof Society ? $society->id : $society)
            ->where('user_id', $user->id)
            ->get()
            ->contains(fn (SocietyOfficer $office) => $office->managesMembers());
    }

    /**
     * The offices this account may appoint to.
     *
     *  - an administrator, and the current president or secretary: any office;
     *  - a former president or secretary: only the president and the secretary
     *    of the executive that follows. That is the handover - the outgoing
     *    leaders know who was elected, and once the new president and secretary
     *    are in, choosing the rest is theirs, not their predecessors'.
     *
     * @return array<int, SocietyOfficerEnum>
     */
    public function appointableRoles(User $user, Society|int $society): array
    {
        if ($this->leads($user, $society)) {
            return SocietyOfficerEnum::cases();
        }

        $wasLeader = SocietyOfficer::query()
            ->past()
            ->where('society_id', $society instanceof Society ? $society->id : $society)
            ->where('user_id', $user->id)
            ->whereIn('officer_role', [SocietyOfficerEnum::PRESIDENT, SocietyOfficerEnum::SECRETARY])
            ->exists();

        return $wasLeader ? [SocietyOfficerEnum::PRESIDENT, SocietyOfficerEnum::SECRETARY] : [];
    }

    public function canAppoint(User $user, Society|int $society, ?SocietyOfficerEnum $role = null): bool
    {
        $roles = $this->appointableRoles($user, $society);

        return $role ? \in_array($role, $roles, true) : $roles !== [];
    }

    /**
     * Whether the account leads the society today: an administrator, or its
     * current president or secretary. Ending a term, retiring the previous
     * executive and banning a member are theirs alone - a former leader's part
     * in a handover ends with naming their successors.
     */
    public function leads(User $user, Society|int $society): bool
    {
        if ($user->isAdmin()) {
            return kGate('societies.societies-list', GateAccessEnum::CREATE, $user);
        }

        return (bool) $this->currentOffice($user, $society)?->officer_role->carriesSociety();
    }

    /**
     * Whether the account may decide which other officers manage the roster:
     * the current president, or an administrator.
     */
    public function canDelegate(User $user, Society|int $society): bool
    {
        if ($user->isAdmin()) {
            return kGate('societies.societies-list', GateAccessEnum::MODIFY, $user);
        }

        return (bool) $this->currentOffice($user, $society)?->officer_role->isPresident();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE EXECUTIVE

    /**
     * Appoint a person to an office from a date.
     *
     * The holder of a single-seat office has their term ended the day before;
     * a person who is not yet a member of the society is added to it, because
     * an officer of a society is always one of its members.
     */
    public function appoint(Society $society, User $person, SocietyOfficerEnum $role, string $startsOn, User $by, bool $canManageMembers = false): SocietyOfficer|string
    {
        if (! $this->canAppoint($by, $society, $role)) {
            return $this->canAppoint($by, $society)
                ? 'As a former president or secretary you can appoint only the new president and secretary. They appoint the rest of the executive.'
                : 'Only the society\'s president or secretary, or the parish, can appoint its officers.';
        }

        if (! $person->isUser()) {
            return 'Officers are member accounts. A staff account already has its own workspace.';
        }

        $starts = CarbonImmutable::parse($startsOn);

        return DB::transaction(function () use ($society, $person, $role, $starts, $by, $canManageMembers) {
            if ($role->isSingleSeat()) {
                SocietyOfficer::query()
                    ->current()
                    ->where('society_id', $society->id)
                    ->where('officer_role', $role)
                    ->get()
                    ->each(function (SocietyOfficer $office) use ($starts) {
                        $office->ends_on = $starts->subDay()->max($office->starts_on);
                        $office->save();
                    });
            }

            $this->addMember($society, $person, $by, $starts->toDateString(), quiet: true);

            $office = SocietyOfficer::query()->create([
                'society_id' => $society->id,
                'user_id' => $person->id,
                'officer_role' => $role,
                'starts_on' => $starts->toDateString(),
                'can_manage_members' => $canManageMembers,
                'appointed_by' => $by->id,
            ]);

            $this->log(ActivityActionEnum::USER_ROLE_ASSIGN, "{$person->name} as {$role->label()} of {$society->name} from {$starts->format('j M Y')}", $office);

            return $office;
        });
    }

    /**
     * End a term. It stays on the record as a past office.
     */
    public function endTerm(SocietyOfficer $office, string $endsOn, User $by): ?string
    {
        if (! $this->leads($by, $office->society_id)) {
            return 'Only the society\'s current president or secretary, or the parish, can end an officer\'s term.';
        }

        $office->ends_on = CarbonImmutable::parse($endsOn)->max($office->starts_on);
        $office->save();

        $this->log(ActivityActionEnum::USER_ROLE_CLEAR, "{$office->user?->name} stood down as {$office->officer_role->label()} of {$office->society?->name}", $office);

        return null;
    }

    /**
     * Name an officer as one who may manage the roster, or take it back. The
     * president and the secretary always may, so the switch means nothing on
     * their own rows.
     */
    public function setManagesMembers(SocietyOfficer $office, bool $allowed, User $by): ?string
    {
        if (! $this->canDelegate($by, $office->society_id)) {
            return 'Only the current president can decide who manages the roster.';
        }

        $office->can_manage_members = $allowed;
        $office->save();

        $this->log(ActivityActionEnum::UPDATE, "{$office->user?->name} ".($allowed ? 'may now' : 'may no longer').' manage the roster of '.$office->society?->name, $office);

        return null;
    }

    /**
     * The officers still serving from before the current president took office:
     * the previous executive, once its president has been replaced.
     *
     * @return Collection<int, SocietyOfficer>
     */
    public function previousExecutive(Society $society): Collection
    {
        $president = $society->officers()->current()->where('officer_role', SocietyOfficerEnum::PRESIDENT)->first();

        if (! $president) {
            return collect();
        }

        return $society->officers()->current()
            ->whereDate('starts_on', '<', $president->starts_on->toDateString())
            ->with('user:id,name')
            ->get();
    }

    /**
     * Retire the previous executive in one step: every term still running from
     * before the current president took office ends the day before it began.
     * The terms stay on the record as past offices.
     */
    public function retirePreviousExecutive(Society $society, User $by): int|string
    {
        if (! $this->leads($by, $society)) {
            return 'Only the society\'s current president or secretary, or the parish, can retire the previous executive.';
        }

        $previous = $this->previousExecutive($society);

        if ($previous->isEmpty()) {
            return 'Nobody from the previous executive is still serving.';
        }

        $president = $society->officers()->current()->where('officer_role', SocietyOfficerEnum::PRESIDENT)->first();
        $endsOn = $president->starts_on->subDay();

        DB::transaction(fn () => $previous->each(function (SocietyOfficer $office) use ($endsOn) {
            $office->ends_on = $endsOn->max($office->starts_on);
            $office->save();
        }));

        $this->log(ActivityActionEnum::USER_ROLE_CLEAR, "previous executive of {$society->name} retired ({$previous->count()} officer(s))", $society);

        return $previous->count();
    }

    /**
     * The executive as it stands today, senior office first.
     *
     * @return Collection<int, SocietyOfficer>
     */
    public function currentExecutive(Society $society): Collection
    {
        return $society->officers()->current()->with('user:id,name,member_number,avatar')->get()
            ->sortBy(fn (SocietyOfficer $office) => $office->officer_role->rank())
            ->values();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE ROLL

    /**
     * Put a person on the society's roll. A person who was on it before and
     * left comes back on their old row, so the society has one history of them.
     */
    public function addMember(Society $society, User $person, User $by, ?string $joinedOn = null, bool $quiet = false): SocietyMember|string
    {
        $member = SocietyMember::query()->firstOrNew(['society_id' => $society->id, 'user_id' => $person->id]);

        if ($member->exists && $member->membership_status->isOnRoll()) {
            return $quiet ? $member : "{$person->name} is already a member of {$society->name}.";
        }

        if ($member->exists && $member->membership_status->isBanned() && ! $by->isAdmin()) {
            return "{$person->name} was banned from {$society->name}. Only the parish can lift that.";
        }

        $member->fill([
            'membership_status' => StatusMembership::ACTIVE,
            'moved_to_society_id' => null,
            'left_on' => null,
            'status_note' => null,
            'joined_on' => $member->joined_on ?? ($joinedOn ?: kParishNow()->toDateString()),
        ]);
        $member->added_by ??= $by->id;
        $member->save();

        if (! $quiet) {
            $this->log(ActivityActionEnum::CREATE, "{$person->name} added to {$society->name}", $member);
        }

        return $member;
    }

    /**
     * Change a member's standing: suspend, ban, retire, send forth, or record
     * that they are no longer a member - moving them, where they moved on to
     * another society, onto that society's roll in the same step.
     */
    public function changeStanding(SocietyMember $member, StatusMembership $status, User $by, ?int $movedToSocietyId = null, ?string $note = null): ?string
    {
        if ($status->isBanned() && ! $this->leads($by, $member->society_id)) {
            return 'Only the president or secretary, or the parish, can ban a member.';
        }

        if ($movedToSocietyId === $member->society_id) {
            return 'A member cannot move to the society they are leaving.';
        }

        return DB::transaction(function () use ($member, $status, $by, $movedToSocietyId, $note) {
            $member->membership_status = $status;
            $member->status_note = $note ?: null;
            $member->left_on = $status->isOnRoll() ? null : ($member->left_on ?? kParishNow()->toDateString());
            $member->moved_to_society_id = $status->isNonMember() ? $movedToSocietyId : null;
            $member->save();

            if ($status->isNonMember() && $movedToSocietyId && $to = Society::query()->find($movedToSocietyId)) {
                $this->addMember($to, $member->user, $by, quiet: true);
            }

            $this->log(ActivityActionEnum::UPDATE, "{$member->user?->name} in {$member->society?->name}: {$status->label(true)}".($note ? " - {$note}" : ''), $member);

            return null;
        });
    }

    protected function log(ActivityActionEnum $action, string $what, mixed $model): void
    {
        if (! auth()->check()) {
            return;
        }

        app(ActivityLogService::class)->logActivity($action, " society: {$what}", model: $model);
    }
}
