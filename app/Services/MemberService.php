<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusUser;
use App\Enums\UserTypeEnum;
use App\Enums\VocationEnum;
use App\Models\SocietyOfficer;
use App\Models\User;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The parish register: one account per person, found the same way everywhere.
 *
 * Nobody signs themselves up. An administrator, a society leader or a harvest
 * leader adds a person, and before adding anybody looks them up by phone, email
 * or member number - so the CWO adding a woman who is already in the Legion
 * finds her account rather than making a second one. Every screen that adds a
 * person to something (a society, the clergy, a duty, a harvest committee)
 * goes through findByIdentifier() and register().
 */
#[Singleton]
class MemberService
{
    /**
     * The dialling code a phone is assumed to be in when none is given.
     */
    public const DEFAULT_DIAL_CODE = '+234';

    /**
     * The next free member number: HCC-000124.
     *
     * The unique index is the real guard - two registrations in the same instant
     * would read the same last number, and the second insert fails loudly
     * rather than issuing a duplicate card.
     */
    public function nextMemberNumber(): string
    {
        $prefix = config('parish.member_prefix', 'HCC').'-';

        $last = User::withTrashed()
            ->where('member_number', 'like', $prefix.'%')
            ->orderByDesc(DB::raw('length(member_number)'))
            ->orderByDesc('member_number')
            ->value('member_number');

        $sequence = $last ? ((int) substr($last, \strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // PHONES

    /**
     * A phone as it is stored: the national digits without their leading zero,
     * beside the dialling code. "0803 123 4567" and "803-123-4567" are the same
     * number and must find the same person.
     *
     * @return array{phone_number: ?string, phone_dial_code: ?string}
     */
    public function normalizePhone(?string $number, ?string $dialCode = null): array
    {
        $digits = preg_replace('/\D/', '', (string) $number) ?? '';

        if ($digits === '') {
            return ['phone_number' => null, 'phone_dial_code' => null];
        }

        $code = '+'.ltrim(preg_replace('/\D/', '', $dialCode ?: self::DEFAULT_DIAL_CODE) ?? '', '0');

        // Typed in full international form: take the code off the front.
        if (str_starts_with(trim((string) $number), '+') && str_starts_with($digits, ltrim($code, '+'))) {
            $digits = substr($digits, \strlen(ltrim($code, '+')));
        }

        return ['phone_number' => ltrim($digits, '0'), 'phone_dial_code' => $code];
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // FINDING A PERSON

    /**
     * The one account a phone, an email or a member number belongs to.
     *
     * Exact matches only. This is how a leader confirms a person already
     * exists before adding them somewhere, so a near match would be a wrong
     * person added to a society.
     */
    public function findByIdentifier(string $identifier): ?User
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        return $this->people()
            ->where(function (Builder $query) use ($identifier) {
                $query->where('member_number', mb_strtoupper($identifier));

                if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                    $query->orWhere('email', mb_strtolower($identifier));
                }

                $phone = $this->normalizePhone($identifier);

                if ($phone['phone_number'] && \strlen($phone['phone_number']) >= 7) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('phone_number', $phone['phone_number'])
                        ->where('phone_dial_code', $phone['phone_dial_code']));
                }
            })
            ->first();
    }

    /**
     * People matching a partial name, number, phone or email, for a picker.
     * Name matches are allowed here because a person is then chosen from a
     * list by somebody looking at it, never added silently.
     *
     * @return Collection<int, User>
     */
    public function search(string $term, int $limit = 10): Collection
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return collect();
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $digits = ltrim(preg_replace('/\D/', '', $term) ?? '', '0');

        return $this->people()
            ->where(fn (Builder $query) => $query
                ->where('name', 'like', $like)
                ->orWhere('member_number', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->when(\strlen($digits) >= 4, fn (Builder $query) => $query->orWhere('phone_number', 'like', '%'.$digits.'%')))
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'member_number', 'email', 'phone_number', 'phone_dial_code', 'vocation', 'avatar', 'zone_id']);
    }

    /**
     * Accounts that are people: not a bare newsletter address, not anonymized.
     */
    public function people(): Builder
    {
        return User::query()->whereNotIn('status', [StatusUser::NEWSLETTER_SUBSCRIBER, StatusUser::DELETED]);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // ADDING A PERSON

    /**
     * Whether this account may add a new person to the register at all: an
     * administrator who may create accounts, or a society officer the
     * president has trusted with the roster. Anybody else may only find
     * people who already exist.
     */
    public function canRegister(User $by): bool
    {
        if ($by->isAdmin()) {
            return kGate('users.users-list', GateAccessEnum::CREATE, $by);
        }

        return SocietyOfficer::query()->current()->where('user_id', $by->id)->get()
            ->contains(fn (SocietyOfficer $office) => $office->managesMembers());
    }

    /**
     * Rules for the "add a new person" form, keyed for a $person array.
     */
    public function personRules(string $prefix = 'person'): array
    {
        return [
            "{$prefix}.name" => ['required', 'string', 'max:190'],
            "{$prefix}.email" => ['nullable', 'email', 'max:50', Rule::unique('users', 'email')],
            "{$prefix}.phone_number" => ['nullable', 'string', 'max:20'],
            "{$prefix}.phone_dial_code" => ['nullable', 'string', 'max:8'],
            "{$prefix}.vocation" => ['required', Rule::enum(VocationEnum::class)],
            "{$prefix}.zone_id" => ['nullable', 'integer', 'exists:zones,id'],
        ];
    }

    /**
     * Whether a phone is already somebody's, so the form can say who instead of
     * failing on the unique index.
     */
    public function phoneTaken(?string $number, ?string $dialCode = null): ?User
    {
        $phone = $this->normalizePhone($number, $dialCode);

        if (! $phone['phone_number']) {
            return null;
        }

        return User::withTrashed()->where($phone)->first();
    }

    /**
     * Add a person to the register. A member account, signing in to the member
     * workspace once somebody gives them a password - nothing is sent and no
     * password is set here, because a child or an elderly parishioner may never
     * sign in at all.
     *
     * @param  array{name: string, email?: ?string, phone_number?: ?string, phone_dial_code?: ?string, phone_iso2?: ?string, vocation?: string, zone_id?: ?int}  $data
     */
    public function register(array $data, User $by): User
    {
        $user = new User;
        $user->forceFill([
            'name' => trim($data['name']),
            'email' => filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null,
            ...$this->normalizePhone($data['phone_number'] ?? null, $data['phone_dial_code'] ?? null),
            'phone_iso2' => $data['phone_iso2'] ?? null,
            'vocation' => VocationEnum::from($data['vocation'] ?? VocationEnum::LAITY->value),
            'zone_id' => $data['zone_id'] ?? null,
            'registered_by' => $by->id,
            'user_type' => UserTypeEnum::USER,
            'status' => StatusUser::ACTIVE,

            // Not left to the model's saving hook: a register() run without model
            // events, from a seeder or an import, still issues a card number.
            'member_number' => $this->nextMemberNumber(),
        ]);
        $user->save();

        app(ActivityLogService::class)->logActivity(
            ActivityActionEnum::USER_CREATE,
            " parishioner: {$user->name} ({$user->member_number}) added by {$by->name}",
            model: $user,
        );

        return $user;
    }
}
