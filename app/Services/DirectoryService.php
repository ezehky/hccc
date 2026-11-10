<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\DirectoryShareEnum;
use App\Enums\StatusUser;
use App\Models\Clergy;
use App\Models\HarvestCommitteeMember;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The public Find Me page: parishioners who chose to be found, and only what
 * each chose to show.
 *
 * Nobody is listed until they turn it on from their own profile, and each
 * detail beyond the name is a separate tick. Everything the public page
 * prints comes out of entry(), which reads those ticks - a view never decides
 * for itself what is safe to show.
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
    // THE PUBLIC PAGE

    /**
     * Listed members matching a name, a member number or a shared contact.
     *
     * Nothing is listed without a search. The page is for finding somebody you
     * are looking for, not a roll to scroll through - a full list of names and
     * phone numbers is exactly what a scraper wants.
     */
    public function search(string $term): ?LengthAwarePaginator
    {
        $term = trim($term);

        if (mb_strlen($term) < self::MIN_SEARCH) {
            return null;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return User::query()
            ->users()
            ->where('status', StatusUser::ACTIVE)
            ->whereHas('userProfile', fn (Builder $query) => $query->where('directory_listed', true))
            ->where(function (Builder $query) use ($like, $term) {
                $query->where('name', 'like', $like)
                    ->orWhere('member_number', $term)
                    // A phone or an email finds somebody only when they chose to
                    // show it - otherwise the search would confirm a hidden one.
                    ->orWhere(fn (Builder $inner) => $inner->where('phone_number', 'like', $like)->whereHas('userProfile', fn (Builder $profile) => $profile->whereJsonContains('directory_shares', DirectoryShareEnum::PHONE->value)))
                    ->orWhere(fn (Builder $inner) => $inner->where('email', $term)->whereHas('userProfile', fn (Builder $profile) => $profile->whereJsonContains('directory_shares', DirectoryShareEnum::EMAIL->value)));
            })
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
