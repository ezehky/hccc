<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusDefault;
use App\Enums\TransactionGroupEnum;
use App\Models\BankAccount;
use App\Models\HarvestYear;
use App\Models\Society;
use App\Models\SocietyOfficer;
use App\Models\User;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The accounts payers are told to transfer into, and who keeps them.
 *
 * Every holder - the parish, a society, a harvest year - keeps any number of
 * accounts, each optionally for one purpose. A payment is shown exactly one,
 * chosen here: the holder's account for that purpose, else the holder's
 * general account, else the parish's account for that purpose, else the
 * parish's general one. No account anywhere means no bank transfer offered.
 */
#[Singleton]
class BankAccountService
{
    /**
     * The account a payment of this kind, for this holder, should go into.
     */
    public function forPayment(TransactionGroupEnum $purpose, ?Model $owner = null): ?BankAccount
    {
        $holders = $owner ? [$owner, null] : [null];

        foreach ($holders as $holder) {
            $accounts = BankAccount::query()->active()->ownedBy($holder)->inFlowOrder()->get();

            $account = $accounts->firstWhere('purpose', $purpose) ?? $accounts->firstWhere('purpose', null);

            if ($account) {
                return $account;
            }
        }

        return null;
    }

    public function transferAvailable(TransactionGroupEnum $purpose, ?Model $owner = null): bool
    {
        return $this->forPayment($purpose, $owner) !== null;
    }

    /**
     * @return Collection<int, BankAccount>
     */
    public function accountsOf(?Model $owner): Collection
    {
        return BankAccount::query()->ownedBy($owner)->inFlowOrder()->get();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // WHO KEEPS THEM

    /**
     * Whether the account may add, change or remove the accounts of a holder.
     *
     *  - the parish's: finance staff; the Mass-offering account also whoever
     *    runs Mass bookings, which is the catechist's office;
     *  - a society's: its current officers who keep its money, and its current
     *    president and secretary;
     *  - a harvest year's: harvest staff.
     */
    public function canManage(User $user, ?Model $owner, ?TransactionGroupEnum $purpose = null): bool
    {
        return match (true) {
            $owner === null => $user->isAdmin() && (
                kGate('finance.bank-accounts', GateAccessEnum::MODIFY, $user)
                || ($purpose === TransactionGroupEnum::MASS_OFFERING && kGate('mass.bookings', GateAccessEnum::MODIFY, $user))
            ),
            $owner instanceof Society => ($user->isAdmin() && kGate('societies.societies-list', GateAccessEnum::MODIFY, $user))
                || SocietyOfficer::query()->current()->where('society_id', $owner->id)->where('user_id', $user->id)->get()
                    ->contains(fn (SocietyOfficer $office) => $office->officer_role->keepsAccounts())
                || app(SocietyService::class)->leads($user, $owner),
            $owner instanceof HarvestYear => $user->isAdmin() && kGate('harvest', GateAccessEnum::MODIFY, $user),
            default => false,
        };
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE FORM

    /**
     * @return array<string, mixed>
     */
    public function formDefaults(): array
    {
        return ['purpose' => '', 'bank_name' => '', 'account_name' => '', 'account_number' => '', 'note' => '', 'flow_order' => 0, 'status' => true];
    }

    public function formRules(string $prefix = 'account'): array
    {
        return [
            "{$prefix}.purpose" => ['nullable', Rule::enum(TransactionGroupEnum::class)],
            "{$prefix}.bank_name" => ['required', 'string', 'max:120'],
            "{$prefix}.account_name" => ['required', 'string', 'max:190'],
            "{$prefix}.account_number" => ['required', 'regex:/^[0-9]{6,20}$/'],
            "{$prefix}.note" => ['nullable', 'string', 'max:255'],
            "{$prefix}.flow_order" => ['nullable', 'integer', 'min:0'],
            "{$prefix}.status" => ['boolean'],
        ];
    }

    /**
     * The purposes an account can be set aside for - the parish's own giving
     * classifications, not the kit's wallet movements.
     *
     * @return array<int, TransactionGroupEnum>
     */
    public function purposes(): array
    {
        return [
            TransactionGroupEnum::MASS_OFFERING, TransactionGroupEnum::HARVEST_LEVY, TransactionGroupEnum::TITHE,
            TransactionGroupEnum::PROJECT, TransactionGroupEnum::DONATION, TransactionGroupEnum::THANKSGIVING,
        ];
    }

    /**
     * Add or change one of a holder's accounts.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?Model $owner, array $data, User $by, ?BankAccount $account = null): BankAccount|string
    {
        $purpose = filled($data['purpose'] ?? null) ? TransactionGroupEnum::from($data['purpose']) : null;

        if (! $this->canManage($by, $owner, $purpose) || ($account && ! $this->owns($owner, $account))) {
            return 'You cannot manage these bank accounts.';
        }

        $account ??= new BankAccount(['added_by' => $by->id]);
        $account->owner()->associate($owner);
        $account->fill([
            'purpose' => $purpose,
            'bank_name' => trim($data['bank_name']),
            'account_name' => trim($data['account_name']),
            'account_number' => preg_replace('/\D/', '', $data['account_number']),
            'note' => ($data['note'] ?? null) ?: null,
            'flow_order' => (int) ($data['flow_order'] ?? 0),
            'status' => StatusDefault::from((int) (bool) ($data['status'] ?? true)),
        ]);

        $activity = app(ActivityLogService::class);
        $creating = ! $account->exists;
        $affected = $creating ? null : $activity->affectedColumns($account);

        $account->save();

        $activity->logActivity(
            $creating ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE,
            " bank account: {$account->label()} for ".$this->holderLabel($owner),
            $affected,
            model: $account,
        );

        return $account;
    }

    /**
     * Remove an account. Slips already filed against it keep their record of it
     * as nothing - the foreign key nulls - so a closed account is better
     * switched off than deleted while transfers into it are still being checked.
     */
    public function delete(?Model $owner, BankAccount $account, User $by): ?string
    {
        if (! $this->owns($owner, $account) || ! $this->canManage($by, $owner, $account->purpose)) {
            return 'You cannot manage these bank accounts.';
        }

        $label = $account->label();
        $account->delete();

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::DELETE, " bank account: {$label} for ".$this->holderLabel($owner));

        return null;
    }

    public function holderLabel(?Model $owner): string
    {
        return match (true) {
            $owner === null => 'the parish',
            $owner instanceof HarvestYear => "harvest {$owner->year}",
            default => (string) ($owner->label() ?? $owner->getKey()),
        };
    }

    protected function owns(?Model $owner, BankAccount $account): bool
    {
        return $owner
            ? $account->owner_type === $owner->getMorphClass() && (int) $account->owner_id === (int) $owner->getKey()
            : $account->owner_type === null;
    }
}
