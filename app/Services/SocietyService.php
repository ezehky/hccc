<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\SocietyGroupEnum;
use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusDefault;
use App\Enums\StatusMembership;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\SocietyOfficer;
use App\Models\User;
use App\Traits\WithRichTextSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
 * an administrator - who may be the parish priest - hands one out. The
 * reverse does hold: an administrator is a parishioner too, may hold an office
 * like anybody else, and has that office's say on top of whatever their role
 * gives them over every society.
 */
#[Singleton]
class SocietyService
{
    use WithRichTextSanitizer;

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
     * Whether a staff role gives this account the level over the society from
     * the parish side. A zone sits behind the zones gate, a society behind the
     * societies one - the same split the admin screens make.
     */
    public function parishMay(User $user, Society|int $society, GateAccessEnum $level): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        $society = $society instanceof Society ? $society : Society::query()->find($society);

        return $society !== null && kGate($society->parishGate(), $level, $user);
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
        if ($this->parishMay($user, $society, GateAccessEnum::MODIFY)) {
            return true;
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
        $society = $society instanceof Society ? $society : Society::query()->findOrFail($society);
        $roles = SocietyOfficerEnum::forSociety($society->isOutstation());

        if ($this->leads($user, $society)) {
            return $roles;
        }

        $wasLeader = SocietyOfficer::query()
            ->past()
            ->where('society_id', $society->id)
            ->where('user_id', $user->id)
            ->whereIn('officer_role', SocietyOfficerEnum::carriers())
            ->exists();

        // A former leader hands over the leading offices only.
        return $wasLeader ? array_values(array_filter($roles, fn (SocietyOfficerEnum $role) => $role->carriesSociety())) : [];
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
        if ($this->parishMay($user, $society, GateAccessEnum::CREATE)) {
            return true;
        }

        return (bool) $this->currentOffice($user, $society)?->officer_role->carriesSociety();
    }

    /**
     * Whether the account may decide which other officers manage the roster:
     * the current president (an outstation's catechist too), or an administrator.
     */
    public function canDelegate(User $user, Society|int $society): bool
    {
        if ($this->parishMay($user, $society, GateAccessEnum::MODIFY)) {
            return true;
        }

        return (bool) $this->currentOffice($user, $society)?->officer_role->isHead();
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
    public function appoint(Society $society, User $person, SocietyOfficerEnum $role, string $startsOn, User $by, bool $canManageMembers = false, bool $canManageAccounts = false): SocietyOfficer|string
    {
        if (! $this->canAppoint($by, $society, $role)) {
            return $this->canAppoint($by, $society)
                ? 'As a former president or secretary you can appoint only the new president and secretary. They appoint the rest of the executive.'
                : 'Only the society\'s president or secretary, or the parish, can appoint its officers.';
        }

        $starts = CarbonImmutable::parse($startsOn);

        // Handing out the accounts is the president's call, even when the
        // secretary is the one appointing.
        $canManageAccounts = $canManageAccounts && $this->canDelegate($by, $society);

        return DB::transaction(function () use ($society, $person, $role, $starts, $by, $canManageMembers, $canManageAccounts) {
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
                'can_manage_accounts' => $canManageAccounts,
                'appointed_by' => $by->id,
            ]);

            $this->log(ActivityActionEnum::USER_ROLE_ASSIGN, "{$person->name} as {$role->label()} of {$society->name} from {$starts->format('j M Y')}", $office);

            return $office;
        });
    }

    /**
     * End several terms of one society on the same day, all or none.
     *
     * @param  array<int, int>  $officeIds
     */
    public function endTerms(Society $society, array $officeIds, string $endsOn, User $by): int|string
    {
        if (! $this->leads($by, $society)) {
            return "Only the society's current president or secretary, or the parish, can end an officer's term.";
        }

        // Taken from this society's current terms, so an id from elsewhere is simply not found.
        $offices = $society->officers()->current()->whereKey($officeIds)->with('user:id,name')->get();

        if ($offices->isEmpty()) {
            return 'Choose at least one officer.';
        }

        DB::transaction(fn () => $offices->each(fn (SocietyOfficer $office) => $this->endTerm($office, $endsOn, $by)));

        return $offices->count();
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
     * What a president can hand an officer on top of their office. The roster
     * comes with the president's and secretary's office, and the accounts with
     * the president's, so those rows ignore what is sent for them.
     *
     * @return array<string, string>
     */
    public function grantableAccess(): array
    {
        return [
            'members' => 'Manage the roster',
            'accounts' => 'Manage the bank accounts',
        ];
    }

    /**
     * Set what an officer may do beyond their office, in one step.
     *
     * @param  array<int, string>  $access  keys of grantableAccess()
     */
    public function setAccess(SocietyOfficer $office, array $access, User $by): ?string
    {
        if (! $this->canDelegate($by, $office->society_id)) {
            return 'Only the current president can decide what other officers manage.';
        }

        $office->can_manage_members = \in_array('members', $access, true);
        $office->can_manage_accounts = \in_array('accounts', $access, true);

        if ($office->isClean()) {
            return null;
        }

        $office->save();

        $granted = collect($this->grantableAccess())
            ->filter(fn ($label, $key) => \in_array($key, $access, true))
            ->map(fn ($label) => strtolower($label))
            ->implode(', ');

        $this->log(ActivityActionEnum::UPDATE, "{$office->user?->name} in {$office->society?->name} may now: ".($granted ?: 'nothing beyond their office'), $office);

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
        return $society->officers()->current()->with('user:id,name,member_number,avatar,email,phone_number,phone_dial_code,vocation')->get()
            ->sortBy(fn (SocietyOfficer $office) => $office->officer_role->rank())
            ->values();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // WHERE A MEMBER BELONGS

    /**
     * Every active society and zone this person is on the roll of, with the
     * executive they would ring: the zone first, then the societies by name.
     *
     * The executive's phone and email are shown to the society's own members,
     * who need them - the roster's contact details still stay with the
     * officers trusted with them.
     *
     * @return Collection<int, array{society: Society, url: string, standing: string, office: ?string, officer: bool, executive: array<int, array<string, mixed>>}>
     */
    public function communitiesFor(User $user): Collection
    {
        $memberships = SocietyMember::query()
            ->where('user_id', $user->id)
            ->onRoll()
            ->whereHas('society', fn ($query) => $query->active())
            ->with(['society.officers' => fn ($query) => $query->current()->with('user:id,name,email,phone_number,phone_dial_code,vocation,avatar')])
            ->get();

        return $memberships
            // The zone first, then the outstation, then the societies by name.
            ->sortBy(fn (SocietyMember $membership) => match ($membership->society->kind()) {
                'zone' => '0',
                'outstation' => '1',
                default => '2',
            }.mb_strtolower($membership->society->name))
            ->map(function (SocietyMember $membership) use ($user) {
                $society = $membership->society;
                $officers = $society->officers->sortBy(fn (SocietyOfficer $office) => $office->officer_role->rank());
                $own = $officers->firstWhere('user_id', $user->id);

                return [
                    'society' => $society,
                    'url' => $society->publicUrl(),
                    'standing' => $membership->membership_status->label(),
                    'office' => $own?->officer_role->label(),
                    'officer' => $own !== null,
                    'executive' => $officers
                        ->filter(fn (SocietyOfficer $office) => $office->user)
                        ->map(fn (SocietyOfficer $office) => $office->user->contactCard($office->officer_role->label()))
                        ->values()
                        ->all(),
                ];
            })
            ->values();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE ROLL

    /**
     * Put a person on the society's roll. A person who was on it before and
     * left comes back on their old row, so the society has one history of them.
     * On probation, they are on the roll as a newcomer still being tried.
     */
    public function addMember(Society $society, User $person, User $by, ?string $joinedOn = null, bool $quiet = false, bool $probation = false): SocietyMember|string
    {
        // A zone's roll is whoever lives in it. Adding somebody is moving them
        // into the zone, and ZoneService moves their roll rows to match.
        if ($society->isZone()) {
            // Probation is for a newcomer - somebody already living in the zone
            // keeps the standing they have.
            $arriving = $person->zone_id !== $society->zone_id;
            $member = app(ZoneService::class)->moveResident($person, $society->zone_id, $by, $quiet);

            if ($probation && $arriving && $member instanceof SocietyMember) {
                $member->update(['membership_status' => StatusMembership::PROBATION]);
            }

            return $member ?? "{$person->name} could not be moved into {$society->name}.";
        }

        $member = SocietyMember::query()->firstOrNew(['society_id' => $society->id, 'user_id' => $person->id]);

        if ($member->exists && $member->membership_status->isOnRoll()) {
            return $quiet ? $member : "{$person->name} is already a member of {$society->name}.";
        }

        if ($member->exists && $member->membership_status->isBanned() && ! $by->isAdmin()) {
            return "{$person->name} was banned from {$society->name}. Only the parish can lift that.";
        }

        $member->fill([
            'membership_status' => $probation ? StatusMembership::PROBATION : StatusMembership::ACTIVE,
            'moved_to_society_id' => null,
            'left_on' => null,
            'status_note' => null,
            'joined_on' => $member->joined_on ?? ($joinedOn ?: kParishNow()->toDateString()),
        ]);
        $member->added_by ??= $by->id;
        $member->save();

        if ($society->isOutstation()) {
            app(OutstationService::class)->leaveOtherOutstations($person, $society);
        }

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

        // Leaving a zone's roll is leaving the zone: to the zone they moved to,
        // or to none. The person's zone is changed and the rows follow it.
        if ($member->society?->isZone() && $status->isNonMember()) {
            $toZone = $movedToSocietyId ? Society::query()->zonesOnly()->whereKey($movedToSocietyId)->value('zone_id') : null;

            $outcome = app(ZoneService::class)->moveResident($member->user, $toZone, $by, quiet: true);

            if (\is_string($outcome)) {
                return $outcome;
            }

            if ($note) {
                $member->refresh()->forceFill(['status_note' => $note])->save();
            }

            $this->log(ActivityActionEnum::UPDATE, "{$member->user?->name} left {$member->society->name}".($note ? " - {$note}" : ''), $member);

            return null;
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

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE DIRECTORY AS A SPREADSHEET

    /**
     * What the society form accepts. The admin editor and an imported row are
     * held to the same rules, so a file cannot carry what the form would refuse.
     *
     * @return array<string, array<int, mixed>>
     */
    public function formRules(bool $zone = false): array
    {
        return [
            'name' => ['required', 'string', 'max:190'],
            // A zone's society is always filed under ZONE, and nothing else may be.
            'society_group' => $zone
                ? ['required', Rule::in([SocietyGroupEnum::ZONE->value])]
                : ['required', Rule::enum(SocietyGroupEnum::class)->only(SocietyGroupEnum::selectable())],
            'summary' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'meeting_schedule' => ['nullable', 'string', 'max:255'],
            'public_contact' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'string', 'max:500'],
            'flow_order' => ['required', 'integer', 'min:0'],
            'status' => ['boolean'],
            // Where it meets: null is the parish church.
            'outstation_id' => ['nullable', 'integer', Rule::exists('outstations', 'id')],
        ];
    }

    /**
     * The approved description as stored rich text. The editor sends HTML; a
     * spreadsheet cell is usually plain text, whose line breaks become the
     * paragraph's breaks. Either way it is sanitised, which is what lets the
     * public page print it unescaped.
     */
    public function descriptionHtml(?string $text): ?string
    {
        $text = trim((string) $text);

        if ($text === '' || trim(strip_tags($text)) === '') {
            return null;
        }

        // HTML only when it carries a tag the editor writes. "Meets <monthly>"
        // typed into a cell is text with brackets in it, and is escaped as such.
        if (! preg_match('/<\/?(p|br|strong|b|em|i|u|s|a|span|ul|ol|li|h[2-4]|blockquote|img|figure)\b/i', $text)) {
            $text = '<p>'.nl2br(e($text), false).'</p>';
        }

        return $this->sanitize($text);
    }

    /**
     * A society's slug, made once: renaming a society keeps the slug, so its
     * public page does not move.
     */
    public function slugFor(Society $society): string
    {
        return $society->slug ?: kSlug($society->name).'-'.substr(md5(uniqid()), 0, 4);
    }

    /**
     * The export's columns. Every one but the roll count comes back in on
     * import, so a file exported, corrected and sent back up round-trips.
     *
     * @return array<string, string>
     */
    public function spreadsheetHeaders(): array
    {
        return [
            'name' => 'Name',
            'category' => 'Category',
            'summary' => 'Summary',
            'description' => 'Description',
            'meeting_schedule' => 'Meeting schedule',
            'public_contact' => 'Public contact',
            'order' => 'Order',
            'status' => 'Status',
            'members_on_roll' => 'Members on roll',
        ];
    }

    /**
     * Every society as an export row - the directory and its public details,
     * never the roll itself. A membership list does not leave in a file that
     * anybody with the societies screen could download.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function spreadsheetRows(): Collection
    {
        return Society::query()
            ->societiesOnly()
            ->withCount(['members as roll_count' => fn ($query) => $query->onRoll()])
            ->inFlowOrder()
            ->orderBy('name')
            ->get()
            ->map(fn (Society $society) => [
                'name' => $society->name,
                'category' => $society->society_group->label(),
                'summary' => $society->summary,
                // The stored HTML as it is, so an unchanged cell goes back in unchanged.
                'description' => $society->description,
                'meeting_schedule' => $society->meeting_schedule,
                'public_contact' => $society->public_contact,
                'order' => $society->flow_order,
                'status' => $society->status->label(),
                'members_on_roll' => $society->roll_count,
            ]);
    }

    /**
     * One imported row. A society is matched by name, ignoring case: a name the
     * directory already has is updated from the cells the file filled in, and a
     * blank cell leaves that detail as it was - so a file carrying only names and
     * meeting times does not wipe every description. A new name becomes a new
     * society. Answers whether anything changed.
     *
     * @param  array<string, mixed>  $row
     */
    public function importRow(array $row): bool
    {
        $name = trim((string) ($row['name'] ?? ''));

        if ($name === '') {
            throw new \RuntimeException('The name is blank.');
        }

        $groupCell = $row['category'] ?? $row['society_group'] ?? null;
        $group = SocietyGroupEnum::fromCell($groupCell);
        if ((filled($groupCell) && ! $group) || $group?->isZone()) {
            throw new \RuntimeException('"'.trim((string) $groupCell).'" is not a society category.');
        }

        $status = StatusDefault::fromCell($row['status'] ?? null);
        if (filled($row['status'] ?? null) && ! $status) {
            throw new \RuntimeException('The status must be Active or Inactive.');
        }

        $society = Society::query()->societiesOnly()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? new Society([
                'name' => $name,
                'society_group' => SocietyGroupEnum::SOCIETY,
                'flow_order' => (int) Society::query()->max('flow_order') + 1,
                'status' => StatusDefault::ACTIVE,
            ]);

        $society->fill(collect([
            'society_group' => $group,
            'summary' => $row['summary'] ?? null,
            'description' => $this->descriptionHtml($row['description'] ?? null),
            'meeting_schedule' => $row['meeting_schedule'] ?? null,
            'public_contact' => $row['public_contact'] ?? null,
            'flow_order' => $row['order'] ?? $row['flow_order'] ?? null,
            'status' => $status,
        ])
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => \is_string($value) ? trim($value) : $value)
            ->all());

        validator([
            ...$society->only(array_keys($this->formRules())),
            'society_group' => $society->society_group?->value,
            'status' => $society->status?->isActive(),
        ], $this->formRules())->validate();

        if ($society->exists && $society->isClean()) {
            return false;
        }

        $society->slug = $this->slugFor($society);
        $society->save();

        return true;
    }

    protected function log(ActivityActionEnum $action, string $what, mixed $model): void
    {
        if (! auth()->check()) {
            return;
        }

        app(ActivityLogService::class)->logActivity($action, " society: {$what}", model: $model);
    }
}
