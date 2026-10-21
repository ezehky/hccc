<?php

namespace App\Models;

use App\Enums\StatusMembership;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person's place in one society's private roster. The person's own details
 * live on their account; this row is only their standing here.
 */
#[Unguarded]
class SocietyMember extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'membership_status' => StatusMembership::class,
            'joined_on' => 'immutable_date',
            'left_on' => 'immutable_date',
        ];
    }

    // Getters

    public function label(): string
    {
        return ($this->user?->name ?? '').' - '.($this->society?->name ?? '');
    }

    // Relationships

    public function society(): BelongsTo
    {
        return $this->belongsTo(Society::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movedTo(): BelongsTo
    {
        return $this->belongsTo(Society::class, 'moved_to_society_id');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    // Scopes

    /**
     * Still on the roll: active or suspended.
     */
    #[Scope]
    protected function onRoll(Builder $query): void
    {
        $query->whereIn('membership_status', [StatusMembership::ACTIVE, StatusMembership::SUSPENDED]);
    }
}
