<?php

namespace App\Services;

use App\Enums\SocietyGroupEnum;
use App\Enums\StatusDefault;
use App\Enums\StatusMembership;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Parish zones as a list somebody can keep in a spreadsheet.
 *
 * The admin screen and an imported file write a zone the same way, so the rules
 * and the slug live here rather than on the page.
 */
#[Singleton]
class ZoneService
{
    /**
     * @return array<string, array<int, string>>
     */
    public function formRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'display_name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['boolean'],
        ];
    }

    /**
     * A zone's slug, made once: renaming a zone keeps the slug it was given.
     */
    public function slugFor(Zone $zone): string
    {
        return $zone->slug ?: kSlug($zone->name).'-'.substr(md5(uniqid()), 0, 4);
    }

    /**
     * The export's columns. The member count is for reading and is ignored when
     * the file comes back in.
     *
     * @return array<string, string>
     */
    public function spreadsheetHeaders(): array
    {
        return [
            'name' => 'Name',
            'display_name' => 'Zone name',
            'description' => 'Description',
            'status' => 'Status',
            'members' => 'Members',
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function spreadsheetRows(): Collection
    {
        return Zone::query()->withCount('members')->inFlowOrder()->get()
            ->map(fn (Zone $zone) => [
                'name' => $zone->name,
                'display_name' => $zone->display_name,
                'description' => $zone->description,
                'status' => $zone->status->label(),
                'members' => $zone->members_count,
            ]);
    }

    /**
     * One imported row, matched by name ignoring case. An existing zone takes the
     * cells the file filled in and keeps the rest; a new name becomes a new zone.
     * Answers whether anything changed.
     *
     * @param  array<string, mixed>  $row
     */
    public function importRow(array $row): bool
    {
        $name = trim((string) ($row['name'] ?? ''));

        if ($name === '') {
            throw new \RuntimeException('The name is blank.');
        }

        $status = StatusDefault::fromCell($row['status'] ?? null);
        if (filled($row['status'] ?? null) && ! $status) {
            throw new \RuntimeException('The status must be Active or Inactive.');
        }

        $zone = Zone::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? new Zone(['name' => $name, 'status' => StatusDefault::ACTIVE]);

        if (filled($row['description'] ?? null)) {
            $zone->description = trim((string) $row['description']);
        }

        if (filled($row['display_name'] ?? $row['zone_name'] ?? null)) {
            $zone->display_name = trim((string) ($row['display_name'] ?? $row['zone_name']));
        }

        if ($status) {
            $zone->status = $status;
        }

        validator([
            'name' => $zone->name,
            'description' => $zone->description,
            'status' => $zone->status?->isActive(),
        ], $this->formRules())->validate();

        if ($zone->exists && $zone->isClean()) {
            return false;
        }

        $zone->slug = $this->slugFor($zone);
        $zone->save();
        $this->syncSociety($zone);

        return true;
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE ZONE'S SOCIETY
    //
    // A zone keeps its executive, roll, notices, accounts and public page on a
    // society row of its own (societies.zone_id). The name and the on/off
    // switch belong to the zone and are copied across here, the one place
    // either is written, so the two never disagree.

    /**
     * The zone's society, made the first time it is asked for and brought in
     * line with the zone's name and status every time.
     */
    public function syncSociety(Zone $zone): Society
    {
        $society = Society::query()->firstOrNew(['zone_id' => $zone->id]);

        if (! $society->exists) {
            $slug = $zone->slug ?: kSlug($zone->name);

            $society->fill([
                'slug' => Society::query()->where('slug', $slug)->exists() ? $slug.'-zone' : $slug,
                'society_group' => SocietyGroupEnum::ZONE,
                'summary' => $zone->description,
                'flow_order' => (int) $zone->flow_order,
            ]);
        }

        // The public name, so the zone's page and every public list read
        // "St. Peter's" rather than "Zone 3" once the zone is named.
        $society->name = $zone->publicName();
        $society->status = $zone->status;
        $society->save();

        return $society;
    }

    /**
     * Copy a name or status edited on the zone's page back onto the zone. The
     * name typed there is the zone's public name; the number stays as it was.
     */
    public function syncZoneFrom(Society $society): void
    {
        if (! $zone = $society->zone) {
            return;
        }

        $zone->forceFill([
            'display_name' => $society->name === $zone->name ? null : $society->name,
            'status' => $society->status,
        ])->save();
    }

    /**
     * Whether the public site has any zone to show. A parish that does not use
     * zones never sees a Zones link.
     */
    public function hasPublicZones(): bool
    {
        return Society::query()->zonesOnly()->active()->exists();
    }

    /**
     * Published zones, for the public Zones page.
     *
     * @return Collection<int, Society>
     */
    public function publicZones(): Collection
    {
        return Society::query()->zonesOnly()->active()->inFlowOrder()->orderBy('name')->get();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // WHO LIVES IN THE ZONE

    /**
     * Move a person into a zone, or out of every zone with null. Their account's
     * zone is the record; saving it moves their roll rows through syncRoll().
     */
    public function moveResident(User $person, ?int $zoneId, ?User $by = null, bool $quiet = false): ?SocietyMember
    {
        if ($person->zone_id !== $zoneId) {
            $person->zone_id = $zoneId;
            $person->save();
        }

        return $zoneId
            ? SocietyMember::query()->where('user_id', $person->id)->whereHas('society', fn ($query) => $query->where('zone_id', $zoneId))->first()
            : null;
    }

    /**
     * Keep the zone rolls in step with a change of zone: the old zone records
     * that the person left and where to, the new one takes them on - on the
     * row they had before, if they lived there once already.
     *
     * Called from User's saved hook, so every screen that changes a zone -
     * registration, the member's own profile, an import - moves the rolls.
     */
    public function syncRoll(User $person, ?int $fromZoneId, ?int $toZoneId): void
    {
        $from = $fromZoneId ? Zone::query()->find($fromZoneId) : null;
        $to = $toZoneId ? Zone::query()->find($toZoneId) : null;

        $fromSociety = $from ? $this->syncSociety($from) : null;
        $toSociety = $to ? $this->syncSociety($to) : null;
        $today = kParishNow()->toDateString();

        DB::transaction(function () use ($person, $fromSociety, $toSociety, $today) {
            if ($fromSociety) {
                SocietyMember::query()
                    ->where('society_id', $fromSociety->id)
                    ->where('user_id', $person->id)
                    ->onRoll()
                    ->update([
                        'membership_status' => StatusMembership::NON_MEMBER,
                        'left_on' => $today,
                        'moved_to_society_id' => $toSociety?->id,
                    ]);
            }

            if ($toSociety) {
                $member = SocietyMember::query()->firstOrNew(['society_id' => $toSociety->id, 'user_id' => $person->id]);
                $member->fill([
                    'membership_status' => StatusMembership::ACTIVE,
                    'moved_to_society_id' => null,
                    'left_on' => null,
                    'status_note' => null,
                    'joined_on' => $member->joined_on ?? $today,
                ]);
                $member->added_by ??= auth()->id();
                $member->save();
            }
        });
    }
}
