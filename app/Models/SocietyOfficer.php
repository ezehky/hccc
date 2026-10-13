<?php

namespace App\Models;

use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The scoped grant behind a society dashboard. Read through SocietyService,
 * which is the only place that decides what an officer may touch.
 */
#[Unguarded]
class SocietyOfficer extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'officer_role' => SocietyOfficerEnum::class,
            'status' => StatusDefault::class,
        ];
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

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }
}
