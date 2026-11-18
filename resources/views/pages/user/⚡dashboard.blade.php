<?php

use App\Enums\StatusAppointment;
use App\Enums\StatusMassBooking;
use App\Enums\StatusTransaction;
use App\Models\Receipt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The parishioner's own view: their zone and societies with the executive to
 * call, upcoming Mass bookings and appointments, payments waiting on
 * verification, and receipts. Everything here starts from the signed-in
 * account - there is no parish total, and nobody else's intention.
 *
 * An administrator lands here from My parish life and sees the same page: it
 * is their account as a parishioner.
 */
new class extends Component
{
    public User $user;

    public function mount(): void
    {
        $this->user = auth()->user();

        // Backfill any preference switch this account never had written, so the
        // settings pages always have a complete set to render.
        $service = app(UserService::class, ['user' => $this->user]);
        $service->runProfileSettingsUpdate();
        $service->runNotificationPreferencesUpdate();

        kSetSiteTitle('dashboard');
    }

    /**
     * @return array<int, array{label: string, description: string, icon: string, href: string, cta: string}>
     */
    #[Computed]
    public function todo(): array
    {
        $items = [];

        if (! $this->user->hasVerifiedEmail()) {
            $items[] = [
                'label' => __('Verify your email address'),
                'description' => __('We sent a code to :email. Confirm it to secure your account.', ['email' => $this->user->email]),
                'icon' => 'envelope',
                'href' => route('email.verification', ['user' => $this->user->email, 'send' => true]),
                'cta' => __('Verify'),
            ];
        }

        if ($this->user->profileCompletion() < 100) {
            $items[] = [
                'label' => __('Finish your profile'),
                'description' => __('Add a phone number so the parish office can reach you about a booking.'),
                'icon' => 'user-circle',
                'href' => route('user.profile'),
                'cta' => __('Complete'),
            ];
        }

        return $items;
    }

    #[Computed]
    public function bookings(): Collection
    {
        return $this->user->massBookings()
            ->whereNotIn('status', [StatusMassBooking::CANCELLED, StatusMassBooking::COMPLETED])
            ->with(['intentionType', 'transaction', 'items.occurrence'])
            ->newestFirst()
            ->limit(5)
            ->get();
    }

    #[Computed]
    public function appointments(): Collection
    {
        return $this->user->appointments()
            ->whereIn('status', [StatusAppointment::PENDING, StatusAppointment::CONFIRMED])
            ->where('starts_at', '>=', now())
            ->with('service')
            ->orderBy('starts_at')
            ->limit(5)
            ->get();
    }

    #[Computed]
    public function pendingPayments(): Collection
    {
        return Transaction::query()
            ->where('user_id', $this->user->id)
            ->whereIn('status', [StatusTransaction::QUEUED, StatusTransaction::PROCESSING])
            ->with('evidence')
            ->newestFirst()
            ->limit(5)
            ->get();
    }

    #[Computed]
    public function receipts(): Collection
    {
        return Receipt::query()
            ->whereHas('transaction', fn ($query) => $query->where('user_id', $this->user->id))
            ->latest('issued_at')
            ->limit(5)
            ->get();
    }
};
?>

<div class="space-y-7">
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-heading font-bold">{{ kGreeting(str($user->name)->before(' ')->toString()) }}</flux:heading>
            <flux:text class="mt-1">{{ __('Your societies, bookings, appointments and receipts at :parish.', ['parish' => data_get($_configs, 'name')]) }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('mass.book')" variant="primary" icon="book-open" wire:navigate>{{ __('Book a Mass') }}</flux:button>
            <flux:button :href="route('appointments.book')" icon="calendar-days" wire:navigate>{{ __('Appointment') }}</flux:button>
        </div>
    </section>

    @session('status')
        <flux:callout variant="success" icon="check-circle">{{ $value }}</flux:callout>
    @endsession

    @foreach ($this->todo as $item)
        <flux:callout :icon="$item['icon']">
            <flux:callout.heading>{{ $item['label'] }}</flux:callout.heading>
            <flux:callout.text>{{ $item['description'] }}</flux:callout.text>
            <x-slot name="actions"><flux:button size="sm" :href="$item['href']" wire:navigate>{{ $item['cta'] }}</flux:button></x-slot>
        </flux:callout>
    @endforeach

    <livewire:livewire.my-communities />

    <div class="grid gap-6 xl:grid-cols-2">
        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Mass bookings') }}</flux:heading>
                <flux:button size="sm" variant="ghost" :href="route('user.mass-bookings')" wire:navigate>{{ __('All') }}</flux:button>
            </div>
            @forelse ($this->bookings as $booking)
                <a href="{{ route('user.mass-booking', $booking) }}" wire:navigate class="block rounded-xl border border-slate-200 p-4 hover:border-brand-400 dark:border-white/10">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ $booking->intention }}</p>
                            <p class="text-xs text-slate-500">{{ $booking->intentionType->name }} · {{ trans_choice(':count Mass|:count Masses', $booking->items->count()) }} · {{ $booking->items->sortBy('occurrence.starts_at')->first()?->occurrence->mass_date->format('j M') }}</p>
                        </div>
                        <x-parish.status :enum="$booking->status" />
                    </div>
                </a>
            @empty
                <flux:text>{{ __('You have no current Mass bookings.') }}</flux:text>
            @endforelse
        </flux:card>

        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Appointments') }}</flux:heading>
                <flux:button size="sm" variant="ghost" :href="route('user.appointments')" wire:navigate>{{ __('All') }}</flux:button>
            </div>
            @forelse ($this->appointments as $appointment)
                <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 dark:border-white/10">
                    <div>
                        <p class="font-medium">{{ $appointment->service->name }}</p>
                        <p class="text-xs text-slate-500">{{ $appointment->starts_at->setTimezone(kParishTimezone())->format('D j M, g:i a') }}</p>
                    </div>
                    <x-parish.status :enum="$appointment->status" />
                </div>
            @empty
                <flux:text>{{ __('No upcoming appointments.') }}</flux:text>
            @endforelse
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg" class="font-heading font-bold">{{ __('Awaiting verification') }}</flux:heading>
            @forelse ($this->pendingPayments as $payment)
                <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 text-sm dark:border-white/10">
                    <div>
                        <p class="font-medium">{{ $payment->description }}</p>
                        <p class="text-xs text-slate-500">{{ $payment->reference }}</p>
                    </div>
                    <div class="text-right">
                        <p class="font-medium">{!! kMoneyFormat($payment->amount, convert: false) !!}</p>
                        <p class="text-xs text-amber-700 dark:text-amber-300">{{ $payment->status->isQueued() ? __('Transfer submitted — awaiting verification') : __('Waiting for the payment provider') }}</p>
                    </div>
                </div>
            @empty
                <flux:text>{{ __('Nothing is waiting for verification.') }}</flux:text>
            @endforelse
        </flux:card>

        <flux:card class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading size="lg" class="font-heading font-bold">{{ __('Receipts') }}</flux:heading>
                <flux:button size="sm" variant="ghost" :href="route('user.transactions')" wire:navigate>{{ __('Payments') }}</flux:button>
            </div>
            @forelse ($this->receipts as $receipt)
                <a href="{{ route('user.receipt', $receipt) }}" wire:navigate class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 text-sm hover:border-brand-400 dark:border-white/10">
                    <span class="font-medium tabular-nums">{{ $receipt->number }}</span>
                    <span>{!! kMoneyFormat((float) $receipt->snapshot['amount'], convert: false) !!}</span>
                </a>
            @empty
                <flux:text>{{ __('Receipts appear here once a payment is verified.') }}</flux:text>
            @endforelse
        </flux:card>
    </div>
</div>
