<?php

use App\Enums\MassPricingEnum;
use App\Enums\StatusDefault;
use App\Enums\StatusMassBooking;
use App\Enums\StatusTransaction;
use App\Enums\TransactionViaEnum;
use App\Enums\UserTypeEnum;
use App\Models\BankAccount;
use App\Models\IntentionType;
use App\Models\MassBooking;
use App\Models\MassOccurrence;
use App\Models\Receipt;
use App\Services\MassBookingService;
use App\Services\MassScheduleService;
use App\Services\ParishPaymentService;
use App\Services\ReceiptService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    // Mid-morning on Thursday 1 October 2026, parish time. Far enough ahead of
    // the 12–26 October range that no cutoff interferes.
    $this->travelTo(CarbonImmutable::parse('2026-10-01 10:00', 'Africa/Lagos'));

    $this->schedule = app(MassScheduleService::class);
    $this->schedule->seedStandardRules();
    $this->schedule->generate(60);

    $this->member = userOfType(UserTypeEnum::USER, ['email_verified_at' => now()]);
    $this->admin = userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]);

    $this->type = IntentionType::query()->create([
        'name' => 'Thanksgiving',
        'slug' => 'thanksgiving',
        'pricing_mode' => MassPricingEnum::PER_MASS,
        'amount' => 1000,
        'status' => StatusDefault::ACTIVE,
    ]);
});

test('the standard week produces the specified Mass times', function () {
    expect($this->schedule->forDate('2026-10-12')->pluck('start_time')->all())->toBe(['06:00', '18:00'])
        ->and($this->schedule->forDate('2026-10-17')->pluck('start_time')->all())->toBe(['06:00'])
        ->and($this->schedule->forDate('2026-10-18')->pluck('start_time')->all())->toBe(['06:00', '08:00', '10:00', '18:00']);

    // Stored as a UTC instant: 06:00 in Lagos is 05:00 UTC.
    expect(MassOccurrence::query()->onDate('2026-10-12')->first()->starts_at->utc()->format('H:i'))->toBe('05:00');
});

test('generating the same horizon twice creates no duplicates', function () {
    $before = MassOccurrence::query()->count();

    expect($this->schedule->generate(60))->toBe(0)
        ->and(MassOccurrence::query()->count())->toBe($before);
});

test('a Monday range finds three Masses, flags a moved one and leaves out a cancelled one', function () {
    $range = fn () => $this->schedule->inRange('2026-10-12', '2026-10-26', [1], ['06:00']);

    expect($range()->pluck('mass_date')->map->toDateString()->all())->toBe(['2026-10-12', '2026-10-19', '2026-10-26']);

    // Move 19 October to 07:00: still found by "Mondays at 06:00", flagged moved,
    // with the same id - so its intentions would go with it.
    $nineteenth = MassOccurrence::query()->onDate('2026-10-19')->where('start_time', '06:00')->sole();
    $this->schedule->moveTo(collect([$nineteenth]), '07:00');

    $moved = $range()->firstWhere('id', $nineteenth->id);
    expect($moved->isMoved())->toBeTrue()->and($moved->start_time)->toBe('07:00');

    // Only that one occurrence changed - the 26th is untouched.
    expect(MassOccurrence::query()->onDate('2026-10-26')->where('start_time', '06:00')->exists())->toBeTrue();

    // Cancel the 26th: it can no longer be booked.
    $twentySixth = MassOccurrence::query()->onDate('2026-10-26')->where('start_time', '06:00')->sole();
    $this->schedule->cancel(collect([$twentySixth]), 'Parish retreat');

    expect($this->schedule->unavailableReason($twentySixth->fresh()))->toContain('cancelled');
});

test('a range with no weekday chosen never means every day', function () {
    expect($this->schedule->inRange('2026-10-12', '2026-10-26', []))->toBeEmpty();
});

test('the offering is priced on the server from the selection', function () {
    $quote = app(MassBookingService::class)->quote($this->type, 3);

    expect($quote['amount'])->toBe(3000.0)->and($quote['count'])->toBe(3);
});

test('a finite capacity cannot be exceeded and nothing is partly booked', function () {
    $mondays = $this->schedule->inRange('2026-10-12', '2026-10-26', [1], ['06:00']);
    $mondays->first()->update(['capacity' => 1]);

    $this->type->update(['pricing_mode' => MassPricingEnum::FREE, 'amount' => 0]);

    $service = app(MassBookingService::class);

    $first = $service->submit($this->member, $this->type, [$mondays->first()->id], 'For the family', null, false, null);
    expect($first)->toBeArray();

    $second = $service->submit($this->member, $this->type, $mondays->pluck('id')->all(), 'Another intention', null, false, null);

    expect($second)->toBeString()->toContain('nothing was booked')
        ->and($first['booking']->items)->toHaveCount(1)
        ->and(MassBooking::query()->count())->toBe(1);
});

test('a transfer booking waits for review and confirms only when the slip is approved', function () {
    BankAccount::query()->create(['bank_name' => 'Test Bank', 'account_name' => 'Holy Cross Parish', 'account_number' => '0000000000']);

    $mondays = $this->schedule->inRange('2026-10-12', '2026-10-26', [1], ['06:00']);

    $result = app(MassBookingService::class)->submit(
        $this->member, $this->type, $mondays->pluck('id')->all(), 'In thanksgiving', 'private', true, 'transfer',
        evidence: UploadedFile::fake()->image('slip.jpg'),
    );

    $booking = $result['booking'];

    expect($booking->status)->toBe(StatusMassBooking::AWAITING_REVIEW)
        ->and($booking->transaction->status)->toBe(StatusTransaction::QUEUED)
        ->and((float) $booking->transaction->amount)->toBe(3000.0)
        ->and($booking->transaction->receipt)->toBeNull();

    $evidence = $booking->transaction->evidence()->sole();

    // A rejection needs a reason, and keeps the booking waiting.
    expect(app(ParishPaymentService::class)->reviewTransfer($evidence, false, $this->admin))->toBeString();

    app(ParishPaymentService::class)->reviewTransfer($evidence, true, $this->admin);

    $booking->refresh();

    expect($booking->status)->toBe(StatusMassBooking::CONFIRMED)
        ->and($booking->transaction->status)->toBe(StatusTransaction::CONFIRMED)
        ->and($booking->transaction->verified_by)->toBe($this->admin->id)
        ->and($booking->transaction->receipt)->not->toBeNull()
        ->and($booking->transaction->allocations()->sum('amount'))->toBe(300000);
});

test('a cash booking is staff-entered, verified once, and receipted once', function () {
    $this->actingAs($this->admin);

    $mondays = $this->schedule->inRange('2026-10-12', '2026-10-26', [1], ['06:00']);

    $booking = app(MassBookingService::class)->staffEntry(
        $this->admin, ['name' => 'Walk-in Offerer'], $this->type, $mondays->pluck('id')->all(),
        'Repose of the soul', null, TransactionViaEnum::CASH, 3000, verify: true, reference: 'SLIP-1',
    );

    expect($booking->status)->toBe(StatusMassBooking::CONFIRMED)
        ->and($booking->user_id)->toBeNull()
        ->and($booking->transaction->receipt->number)->toStartWith('HCC-');

    // The same slip cannot be entered twice.
    $again = app(MassBookingService::class)->staffEntry(
        $this->admin, ['name' => 'Walk-in Offerer'], $this->type, $mondays->pluck('id')->all(),
        'Repose of the soul', null, TransactionViaEnum::CASH, 3000, verify: true, reference: 'SLIP-1',
    );

    expect($again)->toBeString()
        ->and(Receipt::query()->count())->toBe(1);

    // Issuing again returns the same receipt.
    expect(app(ReceiptService::class)->issue($booking->transaction)->id)->toBe($booking->transaction->receipt->id);
});

test('the booking page walks five steps and will not submit until the details are confirmed', function () {
    $free = IntentionType::query()->create([
        'name' => 'General Intention',
        'slug' => 'general-intention',
        'pricing_mode' => MassPricingEnum::FREE,
        'status' => StatusDefault::ACTIVE,
    ]);
    $mass = MassOccurrence::query()->onDate('2026-10-12')->where('start_time', '06:00')->sole();

    $page = Livewire::actingAs($this->member)->test('pages::site.mass.book')
        ->call('next')->assertHasErrors('intention_type_id')
        ->set('intention_type_id', $free->id)->call('next')->assertSet('step', 2)
        // A later step is never reached by jumping.
        ->call('goTo', 5)->assertSet('step', 2)
        ->set('single_date', '2026-10-12')->set('selected', [(string) $mass->id])->call('next')->assertSet('step', 3)
        ->call('next')->assertHasErrors('intention')
        ->set('intention', 'For the Okafor family')->call('next')->assertSet('step', 4)
        ->call('next')->assertSet('step', 5)
        ->call('submit')->assertHasErrors('confirmed');

    expect(MassBooking::query()->count())->toBe(0);

    $page->set('confirmed', true)->call('submit')->assertHasNoErrors();

    expect(MassBooking::query()->where('user_id', $this->member->id)->count())->toBe(1);
});

test('an unbooked special Mass can be deleted from the schedule', function () {
    $this->actingAs($this->admin);

    $special = $this->schedule->addSpecial('2026-10-14', '17:00', 'Feast day');

    Livewire::test('pages::admin.parish.mass-schedule')
        ->call('deleteSpecial', $special->id)
        ->assertHasNoErrors();

    expect(MassOccurrence::query()->find($special->id))->toBeNull();
});

test('a special Mass with intentions booked is cancelled, never deleted', function () {
    $this->actingAs($this->admin);

    $special = $this->schedule->addSpecial('2026-10-14', '17:00', 'Feast day');

    app(MassBookingService::class)->staffEntry(
        $this->admin, ['name' => 'Walk-in Offerer'], $this->type, [$special->id],
        'Thanksgiving', null, TransactionViaEnum::CASH, 1000, verify: true, reference: 'SLIP-9',
    );

    expect($this->schedule->deleteSpecial($special))->toBeString()
        ->and(MassOccurrence::query()->find($special->id))->not->toBeNull();
});

test('a recurring Mass cannot be deleted as if it were special', function () {
    $this->actingAs($this->admin);

    $recurring = MassOccurrence::query()->where('is_special', false)->first();

    expect($this->schedule->deleteSpecial($recurring))->toBeString()
        ->and(MassOccurrence::query()->find($recurring->id))->not->toBeNull();
});
