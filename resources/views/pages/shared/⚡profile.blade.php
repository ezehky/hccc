<?php

use App\Enums\ActivityActionEnum;
use App\Enums\DirectoryShareEnum;
use App\Enums\SocialHandleEnum;
use App\Models\Image;
use App\Models\User;
use App\Services\AccountOtpService;
use App\Services\ActivityLogService;
use App\Services\DirectoryService;
use App\Services\PasswordSecurityService;
use App\Services\UserService;
use App\Services\ImpersonationService;
use App\Traits\WithFormResponseMessage;
use App\Traits\WithPasswordTools;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    use WithFormResponseMessage, WithPasswordTools;

    public User $user;

    /**
     * The public-facing blurb that runs under this author's byline.
     */
    public ?string $bio = null;

    /**
     * The line under the byline — a job title, not a second bio.
     */
    public ?string $work = null;

    /**
     * Handles keyed by SocialHandleEnum value, stored exactly as typed — "@someone",
     * "someone" or a full URL all work, and the address is rebuilt on render.
     *
     * @var array<string, string>
     */
    public array $socials = [];

    /**
     * Find Me: whether this member is on the public page, and what it shows.
     */
    public bool $directory_listed = false;

    /** @var array<int, string> DirectoryShareEnum values */
    public array $directory_shares = [];

    public int $passwordStep = 1; // 1 = current password, 2 = otp, 3 = new password

    public string $current_password = '';

    public string $password_otp = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public function mount(): void
    {
        $this->user = auth()->user();

        $this->loadAuthorProfile();
        $this->loadDirectoryListing();

        kSetSiteTitle('profile');
    }

    /**
     * Whether the parish has Find Me switched on. A listing chosen while it is
     * off is kept, and shows again the day it comes back.
     */
    #[Computed]
    public function findMeOpen(): bool
    {
        return app(DirectoryService::class)->isEnabled();
    }

    /**
     * Does this account get the author card?
     *
     * Only somebody who actually writes. A bio and a set of handles on an account
     * whose name never appears under a post is a form nobody will ever see the output
     * of — see User::isAuthor().
     */
    #[Computed]
    public function isAuthor(): bool
    {
        return $this->user->isAuthor();
    }

    /**
     * The platforms the author card offers, in one place so the form and the rules
     * cannot drift apart.
     *
     * @return array<int, SocialHandleEnum>
     */
    #[Computed]
    public function socialPlatforms(): array
    {
        return SocialHandleEnum::profiles();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // PROFILE PHOTO

    /**
     * Open the image library for the photo. Its upload tab files a new picture
     * into this account's own library, so a photo taken today and one uploaded
     * last year are chosen the same way.
     */
    public function changePhoto(): void
    {
        $this->refuseWhileImpersonating();

        $this->dispatch('open-image-picker', slot: 'avatar', multiple: false, max: 1, selected: []);
    }

    /**
     * The picker's answer. It speaks to every listener, so only the slot this
     * screen opened is acted on.
     *
     * @param  array<int, int>  $ids
     */
    #[On('imagesSelected')]
    public function photoPicked(array $ids, array $urls = [], ?string $slot = null): ?bool
    {
        if ($slot !== 'avatar') {
            return null;
        }

        $this->refuseWhileImpersonating();

        $image = Image::query()->find($ids[0] ?? null);

        $this->respondError('That image is no longer in the library.', if: ! $image);

        $error = app(UserService::class)->updateAvatar($this->user, $image);

        $this->respondError((string) $error, if: $error !== null);

        return $this->respondSuccess('Your profile photo has been changed.');
    }

    public function removePhoto(): bool
    {
        $this->refuseWhileImpersonating();

        app(UserService::class)->updateAvatar($this->user, null);

        return $this->respondSuccess('Your profile photo has been removed.');
    }

    /**
     * A photo is the account holder's to choose. An administrator viewing the
     * site as a member sees it and cannot change it, as with the password.
     */
    private function refuseWhileImpersonating(): void
    {
        $this->respondError(
            'You cannot change a profile photo while viewing the site as somebody else.',
            if: app(ImpersonationService::class)->isImpersonating(),
        );
    }

    public function saveAuthorProfile(): bool
    {
        // The card is only rendered for an author, which stops nobody who can open a
        // console and post at this component directly.
        $this->respondError(
            'Only accounts on the author role have a public profile to write.',
            if: ! $this->isAuthor,
        );

        $this->validate([
            'bio' => ['nullable', 'string', 'max:1000'],
            'work' => ['nullable', 'string', 'max:255'],
            'socials' => ['array'],
            'socials.*' => ['nullable', 'string', 'max:255'],
        ]);

        $changed = app(UserService::class)->updateAuthorProfile($this->user, $this->bio, $this->socials, $this->work);

        $this->respondPrimary(if: ! $changed);

        $this->user->load('userProfile');
        $this->loadAuthorProfile();

        return $this->respondSuccess('Your author profile has been saved.');
    }

    /**
     * Turn Find Me on or off, and choose what it shows. A member's own choice:
     * only the account holder makes it, so it is refused while impersonating -
     * publishing somebody's phone number is not a support task.
     */
    public function saveDirectoryListing(): bool
    {
        $this->respondError(
            __('You cannot change what somebody shares publicly while viewing the site as them.'),
            if: app(ImpersonationService::class)->isImpersonating(),
        );

        $this->validate([
            'directory_listed' => ['boolean'],
            'directory_shares' => ['array'],
            'directory_shares.*' => [Rule::enum(DirectoryShareEnum::class)],
        ]);

        $changed = app(DirectoryService::class)->updateListing($this->user, $this->directory_listed, $this->directory_shares);

        $this->respondPrimary(if: ! $changed);

        $this->user->load('userProfile');
        $this->loadDirectoryListing();

        return $this->respondSuccess($this->directory_listed ? __('You are listed on Find Me.') : __('You are no longer listed on Find Me.'));
    }

    /**
     * A member who has never saved a listing starts with the safe ticks - who
     * they are, never how to reach them.
     */
    private function loadDirectoryListing(): void
    {
        $profile = $this->user->userProfile;

        $this->directory_listed = (bool) $profile?->directory_listed;
        $this->directory_shares = $profile?->directory_shares ?? DirectoryShareEnum::defaults();
    }

    /**
     * Fill the form from the stored profile. A platform nobody has filled in comes
     * back as an empty box rather than a missing one.
     */
    private function loadAuthorProfile(): void
    {
        $profile = $this->user->userProfile;
        $stored = $profile?->socialsArray() ?? [];

        $this->bio = $profile?->bio;
        $this->work = $profile?->work;

        foreach (SocialHandleEnum::profiles() as $platform) {
            $this->socials[$platform->value] = (string) ($stored[$platform->value] ?? '');
        }
    }

    public function passwordStep1(): void
    {
        // The one write on this screen that changes what the account *is*. The
        // security screen is closed outright while impersonating; this screen stays
        // open because looking at a profile is the point, so the method guards itself.
        $this->respondError(
            'You cannot change a password while viewing the site as somebody else.',
            if: app(ImpersonationService::class)->isImpersonating(),
        );

        // Social-only accounts have no password yet — nothing to verify, so skip straight to the OTP.
        if ($this->user->password) {
            $this->validate(['current_password' => ['required', 'string', 'current_password']]);
        }

        app(AccountOtpService::class)->send($this->user, 'change-password');

        $this->passwordStep = 2;
        $this->resetValidation();
    }

    public function passwordResendOtp(): void
    {
        app(AccountOtpService::class)->send($this->user, 'change-password');

        session()->flash('status', 'A new verification code has been sent to your email address.');
    }

    public function passwordStep2(): void
    {
        $this->validate(['password_otp' => ['required', 'digits:6']]);

        $this->respondError(
            'That verification code is invalid or has expired.',
            ! app(AccountOtpService::class)->verify($this->user, 'change-password', $this->password_otp),
            fn () => $this->reset('password_otp'),
            'password_otp'
        );

        $this->passwordStep = 3;
        $this->resetValidation();
    }

    public function passwordStep3(): void
    {
        $this->validate([
            'new_password' => ['required', 'string', 'confirmed', $this->passwordStrengthRule()],
        ]);

        // Checked after validation rather than as a rule, so somebody who typed a weak
        // password gets told it is weak before being told it is also old.
        $reuseError = $this->passwordReuseError($this->user, $this->new_password);

        $this->respondError($reuseError ?? '', $reuseError !== null, field: 'new_password');

        // Writes the new password and files the old hash away in one call — doing the
        // two separately is how history ends up with a gap in it. This is the admin
        // workspace's only password change, so it is the one that most needs to count.
        app(PasswordSecurityService::class)->updatePassword($this->user, $this->new_password);

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::PASSWORD_CHANGE, model: $this->user);

        $this->reset('passwordStep', 'current_password', 'password_otp', 'new_password', 'new_password_confirmation');

        $this->respondSuccess('Your password has been changed.');
    }

    public function passwordRestart(): void
    {
        $this->reset('passwordStep', 'current_password', 'password_otp', 'new_password', 'new_password_confirmation');
    }
};
?>

<div class="mx-auto max-w-3xl space-y-6">
    {{-- The account tabs, but only in the member workspace: every route the nav
         points at is a user.* one, and the admin workspace has a profile page
         and nothing else to tab between. --}}
    @if ($user->isUser())
        <x-dashboard.tab-nav
            active="profile"
            isUser
            title="My profile"
            subtitle="Your account details. Contact an administrator to update any of this information."
        />
    @else
        <div>
            <flux:heading level="1" size="xl">My profile</flux:heading>
            <flux:text class="mt-1">Your account details. Contact an administrator to update any of this information.</flux:text>
        </div>
    @endif

    @session('status')
        <flux:callout color="lime" class="text-sm">{{ session('status') }}</flux:callout>
    @endsession

    {{-- Read-only account details --}}
    <flux:card class="space-y-6">
        <div class="flex items-center gap-4">
            <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-full bg-slate-100 ring-2 ring-white dark:bg-slate-800 dark:ring-slate-700">
                <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" class="size-full object-cover" />
            </div>
            <div>
                <flux:heading size="lg">{{ $user->name }}</flux:heading>
                <div class="mt-2 flex flex-wrap gap-2">
                    <flux:button size="sm" icon="camera" wire:click="changePhoto">{{ $user->avatar ? __('Change photo') : __('Add a photo') }}</flux:button>
                    @if ($user->avatar)
                        <flux:button size="sm" variant="ghost" wire:click="removePhoto" wire:confirm="{{ __('Remove your profile photo? It stays in your image library.') }}">{{ __('Remove') }}</flux:button>
                    @endif
                </div>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    <flux:badge size="sm" :color="$user->user_type->isAdmin() ? 'lime' : 'sky'">
                        {{ $user->user_type->label() }}
                    </flux:badge>
                    @foreach ($user->roles as $role)
                        <flux:badge size="sm" color="zinc">{{ $role->name }}</flux:badge>
                    @endforeach
                </div>
            </div>
        </div>

        <flux:separator variant="subtle" />

        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
            <flux:input value="{{ $user->name }}" label="Full name" readonly disabled />
            <flux:input value="{{ $user->email }}" label="Email address" readonly disabled />
            <flux:input value="{{ $user->phoneInternational() ?: '—' }}" label="Phone number" readonly disabled />
            <flux:input value="{{ $user->createdAtHuman() }}" label="Created" readonly disabled />
        </div>
    </flux:card>

    {{-- Author profile. Only for accounts that actually write: this is the copy that
         runs under a byline, so an account whose name never appears under a post has
         nothing to fill it in for. --}}
    @if ($this->isAuthor)
        <flux:card class="space-y-6">
            <div>
                <flux:heading level="2" size="lg">Author profile</flux:heading>
                <flux:text class="mt-1">
                    What readers see under your byline. Everything here is public.
                </flux:text>
            </div>

            <form wire:submit="saveAuthorProfile" class="space-y-6">
                <flux:input
                    wire:model="work"
                    label="Role"
                    placeholder="e.g. Staff writer"
                    description="Sits beside your name on the author card."
                />

                <flux:textarea
                    wire:model="bio"
                    label="Bio"
                    rows="3"
                    placeholder="A couple of sentences about who you are and what you write about."
                />

                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($this->socialPlatforms as $platform)
                        <flux:input
                            wire:key="social-{{ $platform->value }}"
                            wire:model="socials.{{ $platform->value }}"
                            :label="$platform->label()"
                            :icon="$platform->icon()"
                            placeholder="Handle or full link"
                        />
                    @endforeach
                </div>

                <flux:text class="text-xs">
                    A handle or a full link both work — leave a box empty and that platform is
                    simply not shown.
                </flux:text>

                <flux:button type="submit" variant="primary">Save author profile</flux:button>
            </form>
        </flux:card>
    @endif

    {{-- Find Me. The account holder's own switch for the public directory: off
         until they turn it on, and each detail beyond the name is ticked
         separately. Administrators are parishioners too, so it is offered to
         every account. --}}
    <flux:card class="space-y-6">
        <div>
            <flux:heading level="2" size="lg">{{ __('Find Me') }}</flux:heading>
            <flux:text class="mt-1">
                {{ __('Let parishioners find you on the public Find a parishioner page, by your name or member number.') }}
                @if ($this->findMeOpen)
                    <flux:link :href="route('find-me')" target="_blank">{{ __('See the page') }}</flux:link>
                @endif
            </flux:text>
        </div>

        @unless ($this->findMeOpen)
            <flux:callout icon="information-circle" variant="secondary">
                <flux:callout.text>{{ __('The parish has closed the Find a parishioner page for now. What you choose here is kept and shows again when it reopens.') }}</flux:callout.text>
            </flux:callout>
        @endunless

        <form wire:submit="saveDirectoryListing" class="space-y-6">
            <flux:switch wire:model.live="directory_listed" :label="__('List me on Find Me')" :description="__('Off means nobody can find you there, whatever is ticked below.')" />

            <flux:checkbox.group wire:model="directory_shares" :label="__('Show besides my name')" @class(['opacity-50' => ! $directory_listed])>
                @foreach (DirectoryShareEnum::cases() as $share)
                    <flux:checkbox :value="$share->value" :label="__($share->label())" :description="__($share->description())" :disabled="! $directory_listed" />
                @endforeach
            </flux:checkbox.group>

            <flux:button type="submit" variant="primary">{{ __('Save Find Me') }}</flux:button>
        </form>
    </flux:card>

    {{-- Change password --}}
    <flux:card class="space-y-6">
        <div>
            <flux:heading level="2" size="lg">
                {{ $user->password ? 'Change password' : 'Set a password' }}
            </flux:heading>
            <flux:text class="mt-1">
                @if ($user->password)
                    For your security, we'll email you a verification code before saving a new password.
                @else
                    You currently sign in with a connected account only. Add a password as a backup sign-in method —
                    we'll email you a verification code first.
                @endif
            </flux:text>
        </div>

        @if ($passwordStep === 1)
            <form wire:submit="passwordStep1" class="max-w-sm space-y-4">
                @if ($user->password)
                    <x-form.password label="Current password" wire:model="current_password" />
                @endif
                <flux:button type="submit" variant="primary">Continue</flux:button>
            </form>
        @elseif ($passwordStep === 2)
            <form wire:submit="passwordStep2" class="max-w-sm space-y-4">
                <flux:text size="sm">
                    Enter the six-digit code sent to {{ Str::mask($user->email, '*', 2, 6) }}.
                </flux:text>
                <flux:otp wire:model="password_otp" length="6" />
                <flux:error name="password_otp" />
                <div class="flex gap-3">
                    <flux:button type="submit" variant="primary">Verify code</flux:button>
                    <flux:button type="button" wire:click="passwordResendOtp">Resend</flux:button>
                    <flux:button type="button" variant="ghost" wire:click="passwordRestart">Cancel</flux:button>
                </div>
            </form>
        @else
            <form wire:submit="passwordStep3" class="max-w-sm space-y-4">
                <x-form.password label="New password" wire:model="new_password" :note="$passwordNote" />
                <x-form.password label="Confirm new password" wire:model="new_password_confirmation" />
                <div class="flex gap-3">
                    <flux:button type="submit" variant="primary">Save new password</flux:button>
                    <flux:button type="button" variant="ghost" wire:click="passwordRestart">Cancel</flux:button>
                </div>
            </form>
        @endif
    </flux:card>

    {{-- The admin workspace has no security tab, so its second factor and its
         passkeys live here. Members manage theirs on the security tab instead,
         which is the only reason this is asked by type. --}}
    @unless ($user->isUser())
        <livewire:livewire.account.two-factor />
        <livewire:livewire.account.passkeys />
    @endunless

    <livewire:livewire.library.image-picker />
</div>
