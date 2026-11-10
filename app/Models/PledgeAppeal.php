<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Something the parish asks its people to pledge towards that is not a
 * project or a harvest - a launching, a thanksgiving, a named need. It is a
 * pledge target like a project: pledges point at it, and redemptions are
 * allocated to it, so what is left on each pledge is the ledger's answer.
 */
#[Unguarded]
class PledgeAppeal extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->title;
    }

    // Relationships

    public function pledges(): MorphMany
    {
        return $this->morphMany(Pledge::class, 'pledgeable');
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }

    #[Scope]
    protected function inFlowOrder(Builder $query): void
    {
        $query->orderBy('flow_order')->orderBy('title');
    }
}
