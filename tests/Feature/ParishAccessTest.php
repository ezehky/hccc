<?php

use App\Enums\MassPricingEnum;
use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusDefault;
use App\Enums\UserTypeEnum;
use App\Models\Appointment;
use App\Models\BankAccount;
use App\Models\IntentionType;
use App\Models\OfficeHour;
use App\Models\OfficeService;
use App\Models\Society;
use App\Models\SocietyOfficer;
use App\Services\AppointmentService;
use App\Services\MassBookingService;
use App\Services\MassScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 10:00', 'Africa/Lagos'));

    $this->alice = userOfType(UserTypeEnum::USER, ['email_verified_at' => now()]);
    $this->bob = userOfType(UserTypeEnum::USER, ['email_verified_at' => now()]);
});

test('one member cannot open another member\'s booking or transfer slip', function () {
    BankAccount::query()->create(['bank_name' => 'Test Bank', 'account_name' => 'Holy Cross Parish', 'account_number' => '0000000000']);
    app(MassScheduleService::class)->seedStandardRules();
    app(MassScheduleService::class)->generate(30);

    $type = IntentionType::query()->create(['name' => 'Thanksgiving', 'slug' => 'tg', 'pricing_mode' => MassPricingEnum::FIXED, 'amount' => 500, 'status' => StatusDefault::ACTIVE]);
    $occurrence = app(MassScheduleService::class)->inRange('2026-10-12', '2026-10-12', [1])->first();

    $booking = app(MassBookingService::class)->submit($this->alice, $type, [$occurrence->id], 'For my family', null, false, 'transfer', evidence: UploadedFile::fake()->image('slip.jpg'))['booking'];
    $slip = $booking->transaction->evidence()->first();

    $this->actingAs($this->bob)->get(route('user.mass-booking', $booking))->assertNotFound();
    $this->actingAs($this->bob)->get(route('evidence.download', $slip))->assertNotFound();

    $this->actingAs($this->alice)->get(route('user.mass-booking', $booking))->assertOk()->assertSee('Transfer submitted');
    $this->actingAs($this->alice)->get(route('evidence.download', $slip))->assertOk();
});

test('a society officer only reaches their own society', function () {
    $mine = Society::query()->create(['name' => 'CWO', 'slug' => 'cwo']);
    $theirs = Society::query()->create(['name' => 'CMO', 'slug' => 'cmo']);
    SocietyOfficer::query()->create(['society_id' => $mine->id, 'user_id' => $this->alice->id, 'officer_role' => SocietyOfficerEnum::SECRETARY, 'starts_on' => now()->toDateString()]);
    $theirs->members()->create(['user_id' => $this->bob->id]);

    Livewire::actingAs($this->alice)
        ->test('pages::shared.society', ['society' => $theirs->id])
        ->assertSet('society', $mine->id)
        ->assertDontSee($this->bob->name)
        ->call('startStanding', $theirs->members()->first()->id)
        ->assertNotFound();
});

test('two requests for the same appointment slot get one appointment', function () {
    $service = OfficeService::query()->create(['name' => 'Parish priest', 'slug' => 'pp', 'duration_minutes' => 30, 'status' => StatusDefault::ACTIVE]);
    OfficeHour::query()->create(['office_hour_group' => 'service', 'office_service_id' => $service->id, 'weekday' => 1, 'opens_at' => '10:00', 'closes_at' => '11:00']);

    $appointments = app(AppointmentService::class);

    expect($appointments->freeSlots($service, '2026-10-05'))->toBe(['10:00', '10:30']);

    $first = $appointments->book($this->alice, $service, '2026-10-05', '10:00', 'Private', null);
    $second = $appointments->book($this->bob, $service, '2026-10-05', '10:00', 'Private', null);

    expect($first)->toBeInstanceOf(Appointment::class)
        ->and($second)->toBeString()
        ->and($appointments->freeSlots($service, '2026-10-05'))->toBe(['10:30']);

    // General office hours never make a service bookable.
    OfficeHour::query()->create(['office_hour_group' => 'parish-office', 'weekday' => 2, 'opens_at' => '09:00', 'closes_at' => '17:00']);
    expect($appointments->freeSlots($service, '2026-10-06'))->toBe([]);
});
