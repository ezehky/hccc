<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\DirectoryShareEnum;
use App\Enums\StatusUser;
use App\Models\Clergy;
use App\Models\HarvestCommitteeMember;
use App\Models\Society;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Zone;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The public Find Me page: parishioners who chose to be found, and only what
 * each chose to show.
 *
 * Nobody is listed until they turn it on from their own profile, and each
 * detail beyond the name is a separate tick. Everything the public page
 * prints comes out of entry(), which reads those ticks - a view never decides
 * for itself what is safe to show.
 *
 * The parish decides two things from Parish settings: whether the page is
 * open at all, and whether it lists everybody from the start or nobody until
 * a search. Administrators are parishioners too and are listed on the same
 * terms as anyone else.
 */
#[Singleton]
class DirectoryService
{
    /** The fewest characters a search needs before anyone is shown. */
    public const MIN_SEARCH = 2;

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // THE ACCOUNT HOLDER'S CHOICE

    /**
     * Save whether this person is listed and what the listing shows. Returns
     * false when nothing changed.
     *
     * @param  array<int, string>  $shares
     */
    public function updateListing(User $user, bool $listed, array $shares): bool
    {
        $allowed = collect(DirectoryShareEnum::cases())->map(fn (DirectoryShareEnum $case) => $case->value);

        $profile = UserProfile::query()->firstOrNew(['user_id' => $user->id]);
        $profile->directory_listed = $listed;
        // Kept in the enum's order, so ticking the same boxes in another order
        // is not a change.
        $profile->directory_shares = $allowed->intersect($shares)->values()->all();

        if ($profile->exists && $profile->isClean()) {
            return false;
        }

        $logService = app(ActivityLogService::class);
        $affectedColumns = $logService->affectedColumns($profile);

        $profile->save();

        $logService->logActivity(
            ActivityActionEnum::SETTINGS_UPDATE,
            $listed ? "{$user->name} is listed on Find Me." : "{$user->name} is not listed on Find Me.",
            $affectedColumns,
            $profile,
            prefixDescription: false,
        );

        return true;
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // THE PARISH'S SWITCHES

    /**
     * Whether the page is open. Closed, the route is a 404 and the menu link
     * goes; every listing chosen on a profile is kept for when it reopens.
     */
    public function isEnabled(): bool
    {
        return (bool) kSiteFlag('parish', 'find_me_enabled', true);
    }

    /**
     * Whether the page lists every listed parishioner before anything is
     * searched for. Off by default: the page is for finding somebody you are
     * looking for, and a full roll of names and phone numbers is exactly what
     * a scraper wants. A parish that prefers a browsable directory turns it on.
     */
    public function listsEveryone(): bool
    {
        return (bool) kSiteFlag('parish', 'find_me_list_all', false);
    }

    // |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // THE PUBLIC PAGE

    /**
     * The societies the page can filter by.
     *
     * @return Collection<int, Society>
     */
    public function filterSocieties(): Collection
    {
        return Society::query()->societiesOnly()->active()->inFlowOrder()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * The zones the page can filter by.
     *
     * @return Collection<int, Zone>
     */
    public function filterZones(): Collection
    {
        return Zone::query()->active()->inFlowOrder()->get();
    }

    /**
     * Listed parishioners matching a name, a member number or a shared contact,
     * narrowed to a society or a zone.
     *
     * Null means nothing has been asked yet - or the term is too short to be a
     * search - and the page shows nobody. Unless the parish lists everyone, a
     * filter alone is not a search: it narrows one, so the page cannot be
     * walked society by society into a full roll.
     *
     * A society or a zone matches only somebody who chose to show it, for the
     * same reason a hidden phone number never answers a search: a filter that
     * found them would publish what they kept back.
     */
    public function search(string $term, ?int $societyId = null, ?int $zoneId = null): ?LengthAwarePaginator
    {
        $term = trim($term);
        $searching = mb_strlen($term) >= self::MIN_SEARCH;

        if (($term !== '' && ! $searching) || (! $searching && ! $this->listsEveryone())) {
            return null;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return User::query()
            ->registered()
            ->where('status', StatusUser::ACTIVE)
            ->whereHas('userProfile', fn (Builder $query) => $query->where('directory_listed', true))
            ->when($societyId, fn (Builder $query) => $query
                ->whereHas('memberships', fn (Builder $membership) => $membership->onRoll()->where('society_id', $societyId))
                ->whereHas('userProfile', fn (Builder $profile) => $profile->whereJsonContains('directory_shares', DirectoryShareEnum::SOCIETIES->value)))
            ->when($zoneId, fn (Builder $query) => $query
                ->where('zone_id', $zoneId)
                ->whereHas('userProfile', fn (Builder $profile) => $profile->whereJsonContains('directory_shares', DirectoryShareEnum::ZONE->value)))
            ->when($searching, fn (Builder $query) => $query->where(function (Builder $query) use ($like, $term) {
                $query->where('name', 'like', $like)
                    ->orWhere('member_number', $term)
                    // A phone or an email finds somebody only when they chose to
                    // show it - otherwise the search would confirm a hidden one.
                    ->orWhere(fn (Builder $inner) => $inner->where('phone_number', 'like', $like)->whereHas('userProfile', fn (Builder $profile) => $profile->whereJsonContains('directory_shares', DirectoryShareEnum::PHONE->value)))
                    ->orWhere(fn (Builder $inner) => $inner->where('email', $term)->whereHas('userProfile', fn (Builder $profile) => $profile->whereJsonContains('directory_shares', DirectoryShareEnum::EMAIL->value)));
            }))
            ->with(['userProfile', 'zone:id,name'])
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();
    }

    /**
     * One person as the public page shows them: the name, and each detail they
     * ticked. A detail left unticked is absent, not empty.
     *
     * @return array{id: int, name: string, initials: string, title: ?string, photo: ?string, zone: ?string, phone: ?string, email: ?string, societies: array<int, string>, positions: array<int, string>}
     */
    public function entry(User $user): array
    {
        $shares = collect($user->userProfile?->directory_shares ?? []);
        $shows = fn (DirectoryShareEnum $case) => $shares->contains($case->value);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials(),
            'title' => $user->vocation?->title(),
            'photo' => $shows(DirectoryShareEnum::PHOTO) && $user->avatar ? $user->avatarUrl() : null,
            'zone' => $shows(DirectoryShareEnum::ZONE) ? $user->zone?->name : null,
            'phone' => $shows(DirectoryShareEnum::PHONE) ? $user->phoneInternational() : null,
            'email' => $shows(DirectoryShareEnum::EMAIL) ? $user->email : null,
            'societies' => $shows(DirectoryShareEnum::SOCIETIES) ? $this->societies($user) : [],
            'positions' => $shows(DirectoryShareEnum::POSITIONS) ? $this->positions($user) : [],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function societies(User $user): array
    {
        return $user->memberships()->onRoll()->with('society:id,name')->get()
            ->map(fn ($membership) => $membership->society?->name)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Offices held today - a past term is history, not a way to find someone.
     *
     * @return array<int, string>
     */
    private function positions(User $user): array
    {
        $society = $user->societyOffices()->current()->with('society:id,name')->get()
            ->map(fn ($office) => $office->officer_role->label().', '.($office->society?->name ?? ''));

        $harvest = HarvestCommitteeMember::query()
            ->where('user_id', $user->id)
            ->active()
            ->whereHas('harvestYear', fn (Builder $query) => $query->current())
            ->with('harvestYear:id,year')
            ->get()
            ->map(fn ($seat) => $seat->committee_role->label().', '.__('Harvest :year', ['year' => $seat->harvestYear->year]));

        $clergy = Clergy::query()
            ->where('user_id', $user->id)
            ->active()
            ->get()
            ->filter(fn (Clergy $clergy) => $clergy->clergy_group->isCurrent())
            ->map(fn (Clergy $clergy) => $clergy->position ?: $clergy->clergy_group->label());

        return $society->concat($harvest)->concat($clergy)->filter()->values()->all();
    }
}
