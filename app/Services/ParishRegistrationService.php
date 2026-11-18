<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusRegistration;
use App\Models\Outstation;
use App\Models\ParishRegistration;
use App\Models\Society;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * "Register with the parish": the public form, and the review behind it.
 *
 * A registration is a request, not an account. It waits as Approval pending
 * until somebody who may review it approves it - which makes the account
 * through MemberService and puts the person on their outstation's roll - or
 * rejects it, which deletes it.
 *
 * An email or a phone belongs to one person: neither may repeat one already on
 * an account or on another registration.
 *
 * Who may review: an administrator holding the registrations gate, for every
 * registration; and, for a registration naming an outstation, that
 * outstation's officers who manage its roster - its catechist among them.
 */
#[Singleton]
class ParishRegistrationService
{
    public const GATE = 'societies.registrations';

    /**
     * Rules for the public form, keyed as the page holds its fields.
     *
     * @param  array<string, mixed>  $data  what was typed, for the phone check
     * @return array<string, array<int, mixed>>
     */
    public function rules(array $data): array
    {
        $phone = app(MemberService::class)->normalizePhone($data['phone_number'] ?? null, $data['phone_dial_code'] ?? null);

        return [
            'name' => ['required', 'string', 'max:190'],
            'email' => [
                'nullable', 'required_without:phone_number', 'email', 'max:190',
                // Ignoring case: "Mary@" and "mary@" are one inbox.
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($this->emailTaken((string) $value)) {
                        $fail(__('This email is already registered with the parish.'));
                    }
                },
            ],
            'phone_number' => [
                'nullable', 'required_without:email', 'string', 'max:20',
                function (string $attribute, mixed $value, \Closure $fail) use ($phone) {
                    if ($this->phoneTaken($phone['phone_number'], $phone['phone_dial_code'])) {
                        $fail(__('This phone number is already registered with the parish.'));
                    }
                },
            ],
            'phone_dial_code' => ['nullable', 'string', 'max:8'],
            'phone_iso2' => ['nullable', 'string', 'max:4'],
            'outstation_id' => ['nullable', 'integer', Rule::exists(Outstation::class, 'id')->where('status', true)],
            'zone_id' => ['nullable', 'integer', Rule::exists(Zone::class, 'id')->where('status', true)],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Whether an email is already on an account or another registration.
     */
    public function emailTaken(string $email): bool
    {
        $email = mb_strtolower(trim($email));

        return $email !== ''
            && (User::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()
                || ParishRegistration::query()->whereRaw('lower(email) = ?', [$email])->exists());
    }

    /**
     * Whether a phone is already on an account or another registration.
     */
    public function phoneTaken(?string $number, ?string $dialCode, ?int $ignoreId = null): bool
    {
        if (! $number) {
            return false;
        }

        return User::withTrashed()->where(['phone_number' => $number, 'phone_dial_code' => $dialCode])->exists()
            || ParishRegistration::query()
                ->where(['phone_number' => $number, 'phone_dial_code' => $dialCode])
                ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
                ->exists();
    }

    /**
     * File a registration from the public form, already validated.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(array $data): ParishRegistration
    {
        return ParishRegistration::query()->create([
            'name' => trim((string) $data['name']),
            'email' => filled($data['email'] ?? null) ? mb_strtolower(trim((string) $data['email'])) : null,
            ...app(MemberService::class)->normalizePhone($data['phone_number'] ?? null, $data['phone_dial_code'] ?? null),
            'phone_iso2' => $data['phone_iso2'] ?? null,
            'outstation_id' => $data['outstation_id'] ?: null,
            'zone_id' => $data['zone_id'] ?: null,
            'address' => filled($data['address'] ?? null) ? trim((string) $data['address']) : null,
            'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
            'registration_status' => StatusRegistration::PENDING,
        ]);
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // REVIEW

    /**
     * May this account approve or reject this registration?
     */
    public function canReview(User $user, ParishRegistration $registration): bool
    {
        if ($user->isAdmin() && kGate(self::GATE, GateAccessEnum::MODIFY, $user)) {
            return true;
        }

        $community = $registration->outstation?->community;

        return $community !== null && app(SocietyService::class)->canManageMembers($user, $community);
    }

    /**
     * The registrations an outstation's officers review: those naming it.
     */
    public function forCommunity(Society $community): Builder
    {
        return ParishRegistration::query()->where('outstation_id', $community->outstation_id);
    }

    /**
     * Approve: make the account, put them on their outstation's roll, keep the
     * row as the record. Answers the account, or why it could not be made.
     *
     * The email and phone are checked again here - an account may have been
     * made for the same person by hand while this one waited.
     */
    public function approve(ParishRegistration $registration, User $by): User|string
    {
        if (! $this->canReview($by, $registration)) {
            return 'You cannot review this registration.';
        }

        if (! $registration->registration_status->isPending()) {
            return 'This registration has already been approved.';
        }

        if ($registration->email && User::withTrashed()->whereRaw('lower(email) = ?', [$registration->email])->exists()) {
            return 'An account already uses this email. Find the person instead, or reject this registration.';
        }

        if ($registration->phone_number && User::withTrashed()->where(['phone_number' => $registration->phone_number, 'phone_dial_code' => $registration->phone_dial_code])->exists()) {
            return 'An account already uses this phone number. Find the person instead, or reject this registration.';
        }

        return DB::transaction(function () use ($registration, $by) {
            $user = app(MemberService::class)->register([
                'name' => $registration->name,
                'email' => $registration->email,
                'phone_number' => $registration->phone_number,
                'phone_dial_code' => $registration->phone_dial_code,
                'phone_iso2' => $registration->phone_iso2,
                'zone_id' => $registration->zone?->status->isActive() ? $registration->zone_id : null,
            ], $by);

            if ($community = $registration->outstation?->community) {
                app(SocietyService::class)->addMember($community, $user, $by, quiet: true);
            }

            $registration->forceFill([
                'registration_status' => StatusRegistration::APPROVED,
                'user_id' => $user->id,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();

            app(ActivityLogService::class)->logActivity(ActivityActionEnum::UPDATE, " registration approved: {$registration->name} ({$user->member_number})", model: $registration);

            return $user;
        });
    }

    /**
     * Reject: the registration is deleted, and only the log line remains.
     */
    public function reject(ParishRegistration $registration, User $by): ?string
    {
        if (! $this->canReview($by, $registration)) {
            return 'You cannot review this registration.';
        }

        if (! $registration->registration_status->isPending()) {
            return 'An approved registration has an account now. Manage the account instead.';
        }

        $name = $registration->name;
        $registration->delete();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::DELETE, " registration rejected: {$name}");

        return null;
    }
}
