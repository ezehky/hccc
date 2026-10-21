<?php

namespace App\Models;

use App\Enums\StatusNotice;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A parish announcement. A society officer can draft and submit one; only a
 * reviewer approves it, and an edit to a live notice is a revision row.
 */
#[Unguarded]
class Notice extends Model
{
    use WithDynamicModelFormatting;

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'publish_at' => 'datetime',
            'expires_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'status' => StatusNotice::class,
        ];
    }

    // Getters

    public function label(): string
    {
        return $this->title;
    }

    public function getDateDiff(): string
    {
        return kDatetimeConverter($this->publish_at ?? $this->created_at, diffForHumans: true);
    }

    // Relationships

    public function society(): BelongsTo
    {
        return $this->belongsTo(Society::class);
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(Notice::class, 'revision_of');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(Notice::class, 'revision_of');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // Scopes

    /**
     * What the public may see: approved, an original rather than a pending
     * revision, and inside its publication window.
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', StatusNotice::APPROVED)
            ->whereNull('revision_of')
            ->where(fn ($inner) => $inner->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->where(fn ($inner) => $inner->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
