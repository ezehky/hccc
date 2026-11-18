<?php

namespace App\Services;

use App\Enums\SocietyGroupEnum;
use App\Enums\StatusMembership;
use App\Models\Outstation;
use App\Models\ParishProgramme;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\SocietyOfficer;
use App\Models\User;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The parish's outstations. A parish without any has no rows, and everything
 * here answers so that nothing about outstations shows until one exists - no
 * church picker on the schedule, no page in the public menu.
 */
#[Singleton]
class OutstationService
{
    /**
     * What the parish's own church is called beside its outstations.
     */
    public function parishChurchLabel(): string
    {
        return __('Parish church');
    }

    /**
     * Is there anything for the public Outstations page to show?
     */
    public function hasPublished(): bool
    {
        return Outstation::query()->active()->exists();
    }

    /**
     * @return Collection<int, Outstation>
     */
    public function published(): Collection
    {
        return Outstation::query()->active()->inFlowOrder()->get();
    }

    /**
     * Every outstation, hidden ones too, for the admin pickers: a Mass can be put
     * on the schedule before the outstation's page is published.
     *
     * @return Collection<int, Outstation>
     */
    public function all(): Collection
    {
        return Outstation::query()->inFlowOrder()->get();
    }

    /**
     * Read a church picker's value - "" for the parish church, else an id - as
     * the outstation_id it stands for.
     */
    public function idFrom(mixed $value): ?int
    {
        return filled($value) ? (int) $value : null;
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE OUTSTATION'S COMMUNITY
    //
    // An outstation keeps its catechist and executive, its roll, notices,
    // accounts and inventory on a society row of its own, filed under
    // OUTSTATION - the same tools a zone and a society use. The name and the
    // on/off switch belong to the outstation and are copied across here, the
    // one place either is written, so the two never disagree.

    /**
     * The outstation's community, made the first time it is asked for and
     * brought in line with the outstation every time.
     */
    public function syncSociety(Outstation $outstation): Society
    {
        $society = Society::query()->outstationsOnly()->firstOrNew(['outstation_id' => $outstation->id]);

        if (! $society->exists) {
            $slug = $outstation->slug ?: kSlug($outstation->name);

            $society->fill([
                'outstation_id' => $outstation->id,
                'slug' => Society::query()->where('slug', $slug)->exists() ? $slug.'-outstation' : $slug,
                'society_group' => SocietyGroupEnum::OUTSTATION,
            ]);
        }

        $society->name = $outstation->name;
        $society->summary = $outstation->address;
        $society->flow_order = (int) $outstation->flow_order;
        $society->status = $outstation->status;
        $society->save();

        return $society;
    }

    /**
     * Societies that meet at this outstation, not its community row.
     *
     * @return Collection<int, Society>
     */
    public function societiesAt(Outstation $outstation, bool $publishedOnly = true): Collection
    {
        return Society::query()->societiesOnly()
            ->where('outstation_id', $outstation->id)
            ->when($publishedOnly, fn ($query) => $query->active())
            ->inFlowOrder()->orderBy('name')
            ->get();
    }

    /**
     * Who serves the outstation now - its catechist and executive - by office
     * only, as every public executive list is.
     *
     * @return Collection<int, SocietyOfficer>
     */
    public function executive(Outstation $outstation): Collection
    {
        $society = Society::query()->outstationsOnly()->where('outstation_id', $outstation->id)->first();

        return $society
            ? $society->officers()->current()->with('user:id,name')->get()->sortBy(fn (SocietyOfficer $office) => $office->officer_role->rank())->values()
            : collect();
    }

    /**
     * A person belongs to one outstation at most. Joining one's roll takes them
     * off any other, recorded as having moved there, the way a zone move is.
     */
    public function leaveOtherOutstations(User $person, Society $joined): void
    {
        SocietyMember::query()
            ->where('user_id', $person->id)
            ->where('society_id', '!=', $joined->id)
            ->whereHas('society', fn ($query) => $query->outstationsOnly())
            ->onRoll()
            ->update([
                'membership_status' => StatusMembership::NON_MEMBER,
                'left_on' => kParishNow()->toDateString(),
                'moved_to_society_id' => $joined->id,
            ]);
    }

    /**
     * Why an outstation cannot be deleted, or null when it can. Its community
     * row goes with it only while nobody has ever been on its roll or executive.
     */
    public function deleteProblem(Outstation $outstation): ?string
    {
        $community = Society::query()->outstationsOnly()->where('outstation_id', $outstation->id)->first();

        if ($community && ($community->members()->exists() || $community->officers()->exists())) {
            return 'This outstation has members or officers on record. Unpublish it instead.';
        }

        if (Society::query()->societiesOnly()->where('outstation_id', $outstation->id)->exists()) {
            return 'Societies still meet at this outstation. Move them to another church first, or unpublish it instead.';
        }

        if (ParishProgramme::query()->where('outstation_id', $outstation->id)->exists()) {
            return 'Programmes are held at this outstation. Move them to another church first, or unpublish it instead.';
        }

        if ($outstation->massRules()->exists() || $outstation->occurrences()->exists()) {
            return 'This outstation has Masses on the schedule. Unpublish it instead.';
        }

        $community?->delete();

        return null;
    }

    /**
     * Narrow a query of people to one church. "parish" keeps those on no
     * outstation's roll - the parish church's own; an outstation's id keeps
     * those on its roll now. Anything else leaves the query alone.
     */
    public function whereChurch(Builder $people, string $church): Builder
    {
        $onOutstationRoll = fn (Builder $membership) => $membership->onRoll()
            ->whereHas('society', fn (Builder $society) => $society->outstationsOnly()
                ->when(ctype_digit($church), fn (Builder $query) => $query->where('outstation_id', (int) $church)));

        return match (true) {
            $church === 'parish' => $people->whereDoesntHave('memberships', $onOutstationRoll),
            ctype_digit($church) => $people->whereHas('memberships', $onOutstationRoll),
            default => $people,
        };
    }

    /**
     * The church filter's choices, for a list's filter chips: the parish church,
     * then every outstation. Empty while the parish has none.
     *
     * @return array<string, string>
     */
    public function churchOptions(): array
    {
        $outstations = $this->all();

        if ($outstations->isEmpty()) {
            return [];
        }

        return ['parish' => $this->parishChurchLabel()]
            + $outstations->mapWithKeys(fn (Outstation $outstation) => [(string) $outstation->id => $outstation->name])->all();
    }

    /**
     * A new outstation's slug. Kept on rename, so a shared link keeps working.
     */
    public function slugFor(Outstation $outstation): string
    {
        if ($outstation->slug) {
            return $outstation->slug;
        }

        $base = kSlug($outstation->name) ?: 'outstation';
        $slug = $base;

        for ($i = 2; Outstation::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
