<?php

namespace App\Models;

use App\Enums\StatusMassOccurrence;
use App\Services\ParishContentService;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One Mass on one date - what people actually book.
 *
 * Its id survives a time change, which is the whole reason a move is an edit
 * here rather than a cancel-and-add.
 */
#[Unguarded]
class MassOccurrence extends Model
{
    use WithDynamicModelFormatting;

    /**
     * Loaded with every occurrence: the place is printed beside nearly every
     * Mass time on the site, and listing screens would otherwise ask once per
     * row. A parish church Mass has no outstation and costs nothing.
     */
    protected $with = ['outstation'];

    protected function casts(): array
    {
        return [
            'mass_date' => 'date',
            'starts_at' => 'datetime',
            'is_special' => 'boolean',
            'capacity' => 'integer',
            'status' => StatusMassOccurrence::class,
            'homily_published' => 'boolean',
        ];
    }

    // Getters

    /**
     * Moved from its usual time. Only a rule-made Mass can be "moved"; a special
     * Mass has no usual time to have moved from.
     */
    public function isMoved(): bool
    {
        return filled($this->original_time) && $this->original_time !== $this->start_time;
    }

    public function timeLabel(): string
    {
        return kParishTime($this->start_time);
    }

    /**
     * The time with the place, for anywhere a Mass is chosen or booked: "8:00 AM ·
     * St Joseph's". The parish church's Masses read as the time alone, so a
     * parish without outstations sees no change.
     */
    public function timeAndPlace(): string
    {
        return $this->timeLabel().($this->outstation ? ' · '.$this->outstation->name : '');
    }

    public function label(): string
    {
        return $this->mass_date->format('D j M Y').', '.$this->timeAndPlace();
    }

    /**
     * A published homily the public may read: a title, published, and a Mass
     * that has been said or is being said today.
     */
    public function hasPublicHomily(): bool
    {
        return $this->homily_published && filled($this->homily_title) && $this->mass_date->lte(kParishNow()->endOfDay());
    }

    /**
     * The day's liturgy as the parish entered it - its readings and Gospel
     * theme. Found by date, never copied, so a corrected reading is corrected
     * on every homily of that day.
     */
    public function liturgicalDay(): ?LiturgicalDay
    {
        return app(ParishContentService::class)->liturgicalDay($this->mass_date->toDateString());
    }

    /**
     * The card picture: the cover chosen for the homily, else the recording's
     * thumbnail.
     */
    public function homilyImage(): ?string
    {
        return $this->homily_image ?: $this->video?->thumbnailUrl();
    }

    /**
     * Whether its livestream is the one to watch now: the Mass is today and
     * has a live link.
     */
    public function isLiveToday(): bool
    {
        return filled($this->live_url) && $this->mass_date->isSameDay(kParishNow()) && ! $this->status->isCancelled();
    }

    // Relationships

    /**
     * Who preached. Null when the homily names nobody.
     */
    public function homilist(): BelongsTo
    {
        return $this->belongsTo(Clergy::class, 'homilist_id');
    }

    /**
     * The recording, from the video library.
     */
    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    /**
     * Null is the parish church.
     */
    public function outstation(): BelongsTo
    {
        return $this->belongsTo(Outstation::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(MassRule::class, 'mass_rule_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MassBookingItem::class);
    }

    // Scopes

    #[Scope]
    protected function scheduled(Builder $query): void
    {
        $query->where('status', StatusMassOccurrence::SCHEDULED);
    }

    #[Scope]
    protected function onDate(Builder $query, string $date): void
    {
        $query->whereDate('mass_date', $date);
    }

    /**
     * Published homilies of Masses already said, newest first.
     */
    #[Scope]
    protected function withPublicHomily(Builder $query): void
    {
        $query->where('homily_published', true)
            ->whereNotNull('homily_title')
            ->whereDate('mass_date', '<=', kParishNow()->toDateString())
            ->orderByDesc('mass_date')->orderByDesc('start_time');
    }

    #[Scope]
    protected function chronological(Builder $query): void
    {
        $query->orderBy('mass_date')->orderBy('start_time');
    }
}
