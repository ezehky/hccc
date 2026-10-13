<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A published bann. Only approved public fields exist on the table, and only
 * rows inside their publication window are shown.
 */
#[Unguarded]
class MarriageBann extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'publish_from' => 'date',
            'publish_until' => 'date',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return "{$this->groom_name} & {$this->bride_name}";
    }

    // Relationships

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // Scopes

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE)
            ->whereDate('publish_from', '<=', today())
            ->whereDate('publish_until', '>=', today());
    }
}
