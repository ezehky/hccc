<?php

namespace App\Services;

use App\Enums\StatusDefault;
use App\Models\Society;
use App\Models\SocietyMember;
use App\Models\User;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

/**
 * Who may act for which society.
 *
 * A society officer is an ordinary member account with an active row in
 * society_officers - nothing else grants society access, and certainly not a
 * society chosen on somebody's own profile. Every society screen asks this
 * service, with the society taken from the record being touched, never from a
 * value the browser could change.
 */
#[Singleton]
class SocietyService
{
    /**
     * The active societies this account is an officer of.
     *
     * @return Collection<int, Society>
     */
    public function societiesFor(User $user): Collection
    {
        return Society::query()
            ->active()
            ->whereHas('officers', fn ($query) => $query
                ->where('user_id', $user->id)
                ->where('status', StatusDefault::ACTIVE))
            ->orderBy('name')
            ->get();
    }

    public function isOfficer(User $user, Society|int $society): bool
    {
        $id = $society instanceof Society ? $society->id : $society;

        return $this->societiesFor($user)->contains('id', $id);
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
     * A member already on this society's roster under the same name and phone,
     * so an officer adding somebody twice is told rather than allowed to.
     */
    public function duplicateMember(Society $society, string $name, ?string $phone, ?int $ignore = null): ?SocietyMember
    {
        return $society->members()
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore))
            ->whereRaw('lower(full_name) = ?', [mb_strtolower(trim($name))])
            ->when($phone, fn ($query) => $query->where('phone', $phone))
            ->first();
    }
}
