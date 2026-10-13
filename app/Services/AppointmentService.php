<?php

namespace App\Services;

use App\Enums\OfficeHourGroupEnum;
use App\Enums\StatusAppointment;
use App\Models\Appointment;
use App\Models\OfficeClosure;
use App\Models\OfficeHour;
use App\Models\OfficeService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Office hours and appointments.
 *
 * General office hours and a service's own hours are separate rows, and slots
 * are only ever cut from the service's - reception being open never makes a
 * priest bookable. A slot is held by a unique slot_key on the appointment, so
 * two people choosing the same time at the same moment get one appointment and
 * one polite refusal, decided by the database rather than by luck.
 */
#[Singleton]
class AppointmentService
{
    /**
     * The published hours for the parish office or the catechist office.
     *
     * @return Collection<int, OfficeHour>
     */
    public function officeHours(OfficeHourGroupEnum $group): Collection
    {
        return OfficeHour::query()->where('office_hour_group', $group)->inWeekOrder()->get();
    }

    /**
     * Free start times for a service on one parish date, as "HH:MM" strings.
     *
     * @return array<int, string>
     */
    public function freeSlots(OfficeService $service, string $date): array
    {
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, kParishTimezone())->startOfDay();
        $today = kParishNow()->startOfDay();

        if ($day->lt($today) || $day->gt($today->addDays($service->horizon_days ?: 30))) {
            return [];
        }

        $closed = $service->closures()->whereDate('closed_on', $date)->exists()
            || OfficeClosure::query()->whereNull('office_service_id')->whereDate('closed_on', $date)->exists();

        if ($closed) {
            return [];
        }

        $taken = Appointment::query()
            ->where('office_service_id', $service->id)
            ->whereNotNull('slot_key')
            ->whereBetween('starts_at', [$day->utc(), $day->endOfDay()->utc()])
            ->pluck('starts_at')
            ->map(fn ($start) => $start->setTimezone(kParishTimezone())->format('H:i'))
            ->all();

        $slots = [];
        $step = max(5, (int) $service->duration_minutes + (int) $service->buffer_minutes);

        foreach ($service->hours()->where('weekday', $day->dayOfWeek)->orderBy('opens_at')->get() as $window) {
            $cursor = $day->setTimeFromTimeString($window->opens_at);
            $close = $day->setTimeFromTimeString($window->closes_at);

            while ($cursor->addMinutes($service->duration_minutes)->lte($close)) {
                $time = $cursor->format('H:i');

                if (! \in_array($time, $taken, true) && $cursor->isAfter(kParishNow()->addHour())) {
                    $slots[] = $time;
                }

                $cursor = $cursor->addMinutes($step);
            }
        }

        return $slots;
    }

    /**
     * Request (or, for a service that needs no approval, confirm) a slot.
     * Returns the reason when the slot is not available, otherwise the
     * appointment.
     */
    public function book(User $user, OfficeService $service, string $date, string $time, ?string $reason, ?string $phone): string|Appointment
    {
        if (! $service->status->isActive()) {
            return 'That service is not taking appointments.';
        }

        if (! \in_array($time, $this->freeSlots($service, $date), true)) {
            return 'That time is no longer available. Please choose another.';
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$time}", kParishTimezone());

        try {
            return DB::transaction(fn () => Appointment::query()->create([
                'reference' => kReferenceId('AP-'),
                'user_id' => $user->id,
                'office_service_id' => $service->id,
                'starts_at' => $start->utc(),
                'ends_at' => $start->addMinutes($service->duration_minutes)->utc(),
                'status' => $service->requires_approval ? StatusAppointment::PENDING : StatusAppointment::CONFIRMED,
                'reason' => $reason ? trim($reason) : null,
                'contact_phone' => $phone,
                'slot_key' => $this->slotKey($service, $start),
            ]));
        } catch (QueryException) {
            // The unique slot_key: somebody else took this slot a moment ago.
            return 'That time was just taken by someone else. Please choose another.';
        }
    }

    /**
     * Move an appointment. The new slot is secured first; the old one is only
     * released once the new one is held, so a failed move never loses the
     * original booking.
     */
    public function reschedule(Appointment $appointment, string $date, string $time): ?string
    {
        if (! \in_array($time, $this->freeSlots($appointment->service, $date), true)) {
            return 'That time is no longer available.';
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$time}", kParishTimezone());

        try {
            DB::transaction(function () use ($appointment, $start) {
                $appointment->starts_at = $start->utc();
                $appointment->ends_at = $start->addMinutes($appointment->service->duration_minutes)->utc();
                $appointment->slot_key = $this->slotKey($appointment->service, $start);
                $appointment->save();
            });
        } catch (QueryException) {
            return 'That time was just taken by someone else.';
        }

        return null;
    }

    /**
     * Change an appointment's status. Anything that no longer holds the slot
     * clears its slot_key, which is what frees the time for somebody else; the
     * row itself is kept as history.
     */
    public function setStatus(Appointment $appointment, StatusAppointment $status, ?User $staff = null, ?string $note = null): void
    {
        $appointment->status = $status;
        $appointment->handled_by = $staff?->id ?? $appointment->handled_by;
        $appointment->staff_note = $note ?? $appointment->staff_note;

        if (! $status->holdsSlot()) {
            $appointment->slot_key = null;
        }

        $appointment->save();
    }

    protected function slotKey(OfficeService $service, CarbonImmutable $start): string
    {
        return $service->id.':'.$start->utc()->format('YmdHi');
    }
}
