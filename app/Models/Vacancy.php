<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A published parish vacancy.
 */
#[Unguarded]
class Vacancy extends Model
{
    use WithDynamicModelFormatting;

    protected $table = 'vacancies';

    protected function casts(): array
    {
        return [
            'closes_on' => 'date',
            'status' => StatusDefault::class,
        ];
    }

    // Getters

    public function isOpen(): bool
    {
        return ! $this->closes_on || $this->closes_on->endOfDay()->isFuture();
    }

    public function label(): string
    {
        return $this->title;
    }

    // Scopes

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StatusDefault::ACTIVE);
    }
}
