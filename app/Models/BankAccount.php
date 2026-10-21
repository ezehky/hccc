<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Enums\TransactionGroupEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * An account a payer may be told to transfer into. Chosen for a payment by
 * BankAccountService::forPayment(), never picked by the payer.
 */
#[Unguarded]
class BankAccount extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'purpose' => TransactionGroupEnum::class,
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return "{$this->bank_name} - {$this->account_number}";
    }

    public function purposeLabel(): string
    {
        return $this->purpose?->label() ?? __('General');
    }

    // Relationships

    /**
     * The society, harvest year or other holder. Null is the parish itself.
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function ownedBy(Builder $query, ?Model $owner): void
    {
        $owner
            ? $query->where('owner_type', $owner->getMorphClass())->where('owner_id', $owner->getKey())
            : $query->whereNull('owner_type');
    }

    #[Scope]
    protected function inFlowOrder(Builder $query): void
    {
        $query->orderBy('flow_order')->orderBy('id');
    }
}
