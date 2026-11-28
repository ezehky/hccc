<?php

namespace App\Models;

use App\Enums\StatusDefault;
use App\Enums\StatusUser;
use App\Enums\UserTypeEnum;
use App\Enums\VocationEnum;
use App\Services\MemberService;
use App\Services\PolicyContentService;
use App\Services\RoleService;
use App\Services\ZoneService;
use App\Traits\WithDynamicModelFormatting;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;

#[Unguarded]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference, HasPasskeys
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithPasskeys, Notifiable, SoftDeletes, WithDynamicModelFormatting;

    /**
     * The type a brand-new account starts as, matching the column default.
     *
     * Declared here as well because a database default is only applied on insert and
     * never read back — an unsaved User would have a null type, and every branch that
     * asks which workspace it belongs to would fatal on it.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'user_type' => UserTypeEnum::USER->value,
        'vocation' => VocationEnum::LAITY->value,
    ];

    /**
     * Every real account carries a member number, whichever screen made it.
     *
     * On saving rather than creating: a newsletter-only row is created without
     * one and claimed into an account later, and the claim is a save.
     */
    protected static function booted(): void
    {
        // A change of zone moves the person between the zone rolls. Read on
        // saved, while the original is still the zone they were in.
        static::saved(function (User $user) {
            if ($user->isDirty('zone_id')) {
                app(ZoneService::class)->syncRoll($user, $user->getOriginal('zone_id'), $user->zone_id);
            }
        });

        static::saving(function (User $user) {
            if (blank($user->member_number) && $user->status !== StatusUser::NEWSLETTER_SUBSCRIBER) {
                $user->member_number = app(MemberService::class)->nextMemberNumber();
            }

            // One stored form for a phone, whichever screen typed it - "0803 123
            // 4567" and "803-123-4567" are the same number - so the unique index
            // and the sign-in lookup both see one person per phone.
            if ($user->isDirty('phone_number') && filled($user->phone_number)) {
                $phone = app(MemberService::class)->normalizePhone($user->phone_number, $user->phone_dial_code);
                $user->phone_number = $phone['phone_number'];
                $user->phone_dial_code = $phone['phone_dial_code'];
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_seen_at' => 'datetime',
            'unverified_notice_sent_at' => 'datetime',
            'inactivity_reminder_sent_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'deletion_scheduled_at' => 'datetime',
            'status' => StatusUser::class,
            'user_type' => UserTypeEnum::class,
            'vocation' => VocationEnum::class,
            'sent_forth_at' => 'datetime',
            'gates' => AsArrayObject::class,
        ];
    }

    // Getters

    public function isAdmin(): bool
    {
        return $this->user_type->isAdmin();
    }

    public function isUser(): bool
    {
        return $this->user_type->isUser();
    }

    public function isType(UserTypeEnum $type): bool
    {
        return $this->user_type === $type;
    }

    public function isAdministrator(): bool
    {
        return $this->user_type->carriesRole() &&
            $this->roles()->isProtected()->exists();
    }

    /**
     * This administrator's own gate override as a plain array, for merging and
     * counting.
     *
     * Null still means "inherit the roles" and empty still means "everything was
     * deliberately taken away" — this flattens both to `[]`, so only call it where
     * that difference has already been decided.
     */
    public function gatesArray(): array
    {
        return $this->gates?->toArray() ?? [];
    }

    /**
     * Does this account reach a gated workspace at all?
     *
     * An admin with no roles, or with only deactivated ones, signs in and reaches
     * nothing — which is a real state, not a broken one.
     */
    public function hasLiveRole(): bool
    {
        return $this->user_type->carriesRole() && $this->liveRoles()->isNotEmpty();
    }

    /**
     * The roles that are actually granting something right now.
     *
     * An admin carries any number, and a switched-off one keeps its assignment
     * while granting nothing — so everything that reads access reads this rather
     * than the raw relation.
     *
     * @return Collection<int, Role>
     */
    public function liveRoles(): Collection
    {
        return $this->roles
            ->filter(fn (Role $role) => $role->grantsAccess())
            ->values();
    }

    /**
     * Does this account write for the blog?
     *
     * Asked by slug rather than by gate: plenty of roles reach the blog, but only the
     * author role says the person *is* an author — which is what decides whose byline
     * carries a bio and which posts they are held to. The role can be renamed freely;
     * the slug is what the blog is written against.
     */
    public function isAuthor(): bool
    {
        return $this->liveRoles()->contains('slug', RoleService::AUTHOR_SLUG);
    }

    public function firstName(): string
    {
        $first = (string) str($this->name)->before(' ');

        return $first !== '' ? $first : $this->name;
    }

    public function initials()
    {
        return str($this->name)
            ->explode(' ')
            ->map(fn ($part) => str($part)->substr(0, 1))
            ->take(2)
            ->join('');
    }

    /**
     * The number as somebody would dial it from abroad — dialling code, then the
     * national number with its trunk zero dropped. Null when there is no number.
     *
     * The three phone columns are stored apart so the picker can be refilled with
     * the right country, and put back together here for anything that dials.
     */
    public function phoneInternational(): ?string
    {
        if (! $this->phone_number) {
            return null;
        }

        return kPhoneInternational($this->phone_number, $this->phone_dial_code);
    }

    /**
     * This person as a contact under a post they hold - a society executive, a
     * harvest committee seat. Shown to the people that post serves, which is
     * why the phone and email come out here and not on the public Find Me page.
     *
     * @return array{id: int, name: string, initials: string, photo: ?string, role: string, phone: ?string, email: ?string}
     */
    public function contactCard(string $role): array
    {
        return [
            'id' => $this->id,
            'name' => trim(($this->vocation?->title() ? $this->vocation->title().' ' : '').$this->name),
            'initials' => $this->initials(),
            'photo' => $this->avatar ? $this->avatarUrl() : null,
            'role' => $role,
            'phone' => $this->phoneInternational(),
            'email' => $this->email,
        ];
    }

    /**
     * The language mail and notifications are sent in. Laravel asks this on its
     * own for anything addressed to the account, so a queued email is written in
     * the recipient's language rather than in whoever triggered it.
     */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    public function profileCompletion(): int
    {
        $profile = $this->userProfile;
        $fields = [
            (bool) $this->avatar,
            (bool) $this->phone_number,
            (bool) $profile?->gender,
            (bool) $profile?->bio,
        ];

        return (int) round(collect($fields)->filter()->count() / \count($fields) * 100);
    }

    /**
     * The policies in force that this account has not accepted.
     *
     * Non-empty after a new version is published: consent is recorded against a
     * specific version, so superseding one puts everybody back in this list until
     * they accept the replacement.
     *
     * @return Collection<int, Policy>
     */
    public function outstandingConsents(): Collection
    {
        $accepted = $this->consents()->pluck('policy_id');

        return app(PolicyContentService::class)
            ->getCurrentRequiringConsent()
            ->reject(fn (Policy $policy) => $accepted->contains($policy->id))
            ->values();
    }

    // Relationships

    public function userProfile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * The admin roles this account carries. users never have any.
     *
     * Many rather than one: an administrator can be Media *and* Support, and the
     * maps are merged — see GateService::mapFor(). Nothing here decides what that
     * merge means; ask GateService, never the relation.
     *
     * `gates` is in the select because GateService resolves this account's access
     * straight off the loaded roles. Leave it out and every role map reads as null,
     * which looks exactly like "granted nothing" rather than like a bug.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)
            ->select('roles.id', 'roles.name', 'roles.slug', 'roles.gates', 'roles.status', 'roles.is_protected')
            ->orderBy('roles.name');
    }

    /**
     * The currency this account reads amounts in. Null means the site default —
     * see CurrencyService::forUser(), which is what everything asks rather than
     * this relation.
     */
    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    public function connectedAccounts(): HasMany
    {
        return $this->hasMany(UserConnectedAccount::class);
    }

    /**
     * The second-factor enrolment, if there is one. A row exists from the moment
     * enrolment starts, so having one is not the same as having it switched on —
     * ask twoFactor?->status->isActive() for that.
     */
    public function twoFactor(): HasOne
    {
        return $this->hasOne(UserTwoFactor::class);
    }

    public function passwordHistories(): HasMany
    {
        return $this->hasMany(PasswordHistory::class);
    }

    public function deletionReminders(): HasMany
    {
        return $this->hasMany(UserDeletionReminder::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(Image::class);
    }

    /**
     * The library image behind the profile photo, matched on its path. The row is
     * what knows the file's disk — this server or R2 — so avatarUrl() goes
     * through it. Eager-load it on a list of accounts.
     */
    public function avatarImage(): HasOne
    {
        return $this->hasOne(Image::class, 'file_path', 'avatar');
    }

    /**
     * Declared rather than left to WithDynamicModelFormatting's *Url(), which
     * builds every path on the public disk and would break a photo moved to R2.
     */
    public function avatarUrl(): string
    {
        if (blank($this->avatar)) {
            return kSafeImage(altImage: 'user');
        }

        return $this->avatarImage?->url() ?? kSafeImage($this->avatar, 'user');
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function massBookings(): HasMany
    {
        return $this->hasMany(MassBooking::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Every term of every society office this account has held - the only grant
     * of society access, and only while a term is current.
     */
    public function societyOffices(): HasMany
    {
        return $this->hasMany(SocietyOfficer::class);
    }

    /**
     * This person's place in each society they belong or belonged to.
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(SocietyMember::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    // Scopes

    #[Scope]
    protected function ofType(Builder $builder, UserTypeEnum $type): void
    {
        $builder->where('user_type', $type);
    }

    /**
     * Named for the two listings rather than for the enum cases: a scope called
     * isAdmin() would collide with the getter of the same name, and PHP would not
     * let the class load at all.
     */
    #[Scope]
    protected function admins(Builder $builder): void
    {
        $builder->where('user_type', UserTypeEnum::ADMIN);
    }

    #[Scope]
    protected function users(Builder $builder): void
    {
        $builder->where('user_type', UserTypeEnum::USER)->registered();
    }

    /**
     * Rows that are accounts, as opposed to addresses the site is holding.
     *
     * A newsletter sign-up is a users row with no password and no verified
     * address — see StatusUser::NEWSLETTER_SUBSCRIBER for why it lives here. It
     * carries the member type like any other member, so every listing, metric and
     * trend that means "our members" has to say so, or the numbers become a count
     * of the mailing list instead.
     */
    #[Scope]
    protected function registered(Builder $builder): void
    {
        $builder->where('status', '!=', StatusUser::NEWSLETTER_SUBSCRIBER);
    }

    /**
     * The mailing list, for the admin screens that report on it.
     */
    #[Scope]
    protected function newsletterSubscribers(Builder $builder): void
    {
        $builder->where('status', StatusUser::NEWSLETTER_SUBSCRIBER);
    }

    /**
     * Admins who cannot reach the workspace: no roles at all, or only switched-off
     * ones. A real state — an account promoted before a role was picked, or a whole
     * role suspended — so the admins listing can call it out rather than show a blank.
     *
     * Asked as "has no live role" rather than "has an inactive role": one live role
     * is enough to reach the workspace, however many dead ones sit beside it.
     */
    #[Scope]
    protected function withoutLiveRole(Builder $builder): void
    {
        $builder->where('user_type', UserTypeEnum::ADMIN)
            ->whereDoesntHave('roles', fn (Builder $role) => $role->where('status', StatusDefault::ACTIVE));
    }

    /**
     * Admins holding one specific role. The admins listing filters on it.
     */
    #[Scope]
    protected function holdingRole(Builder $builder, Role|int $role): void
    {
        $builder->whereHas('roles', fn (Builder $query) => $query
            ->whereKey($role instanceof Role ? $role->id : $role));
    }

    /**
     * Accounts inside the deletion grace period. The status is asked for as well
     * as the date because an administrator can put an account back to active,
     * and that has to count as a cancellation rather than leave a stale date the
     * sweep would still act on.
     */
    #[Scope]
    protected function pendingDeletion(Builder $builder): void
    {
        $builder->where('status', StatusUser::PENDING_DELETION)
            ->whereNotNull('deletion_scheduled_at');
    }

    /**
     * Pending accounts whose date has passed. Deliberately unbounded at the far
     * end, unlike the reminders: a grace period that expired during an outage
     * has still expired, and the account holder asked for this. Catching up is
     * the right behaviour here even though it is the wrong behaviour for a
     * warning about a date that is already behind us.
     */
    #[Scope]
    protected function dueForDeletion(Builder $builder): void
    {
        $builder->pendingDeletion()->where('deletion_scheduled_at', '<=', now());
    }
}
