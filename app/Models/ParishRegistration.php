<?php

namespace App\Models;

use App\Enums\StatusRegistration;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody asking to join the parish from the public form, waiting for an
 * administrator - or their outstation's catechist and executive - to approve
 * them. See ParishRegistrationService.
 */
#[Unguarded]
class ParishRegistration extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'registration_status' => StatusRegistration::class,
            'reviewed_at' => 'datetime',
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->name;
    }

    public function phoneLabel(): ?string
    {
        return $this->phone_number ? trim($this->phone_dial_code.' '.$this->phone_number) : null;
    }

    // Relationships

    /**
     * The outstation they worship at. Null is the parish church.
     */
    public function outstation(): BelongsTo
    {
        return $this->belongsTo(Outstation::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /**
     * The account made when it was approved.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // Scopes

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('registration_status', StatusRegistration::PENDING);
    }
}
