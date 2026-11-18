<?php

namespace App\Models;

use App\Enums\SocietyOfficerEnum;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One term of one office in a society - the scoped grant behind a society
 * dashboard. Read through SocietyService, which is the only place that decides
 * what an officer may touch.
 */
#[Unguarded]
class SocietyOfficer extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'officer_role' => SocietyOfficerEnum::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'can_manage_members' => 'boolean',
            'can_manage_accounts' => 'boolean',
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->officer_role->label().' - '.($this->user?->name ?? '');
    }

    public function isCurrent(): bool
    {
        $today = kParishNow()->toDateString();

        return $this->starts_on->toDateString() <= $today
            && ($this->ends_on === null || $this->ends_on->toDateString() >= $today);
    }

    /**
     * The roster's contact details and the add-member button. Carried by the
     * president and the secretary; granted to anybody else by the president.
     */
    public function managesMembers(): bool
    {
        return $this->officer_role->carriesSociety() || $this->can_manage_members;
    }

    /**
     * The society's bank accounts. Carried by the head - the president, or an
     * outstation's catechist; granted to anybody else by the head.
     */
    public function managesAccounts(): bool
    {
        return $this->officer_role->isHead() || $this->can_manage_accounts;
    }

    public function termLabel(): string
    {
        return $this->starts_on->format('M Y').' – '.($this->ends_on?->format('M Y') ?? __('present'));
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

    public function appointedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appointed_by');
    }

    // Scopes

    /**
     * Terms running today, on the parish clock.
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $today = kParishNow()->toDateString();

        $query->whereDate('starts_on', '<=', $today)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    /**
     * Terms that have ended.
     */
    #[Scope]
    protected function past(Builder $query): void
    {
        $query->whereNotNull('ends_on')->whereDate('ends_on', '<', kParishNow()->toDateString());
    }
}
