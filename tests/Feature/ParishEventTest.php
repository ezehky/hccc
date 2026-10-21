<?php

use App\Enums\UserTypeEnum;
use App\Models\ParishEvent;
use App\Services\ParishContentService;
use App\Services\ParishEventService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 10:00', 'Africa/Lagos'));
    $this->actingAs(userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]));
});

function eventForm(array $overrides = []): array
{
    return [
        'title' => 'Parish retreat', 'summary' => '', 'description' => '<p>Three evenings of prayer.</p>', 'location' => 'Parish hall',
        'starts_on' => '2026-10-12', 'ends_on' => '2026-10-14', 'start_time' => '17:00', 'end_time' => '19:00',
        'event_status' => 1, 'status' => true,
        ...$overrides,
    ];
}

test('a three-day event at the same hours is stored without any exception days', function () {
    Livewire::test('pages::admin.parish.event-edit')
        ->set('form', [...app(ParishEventService::class)->formDefaults(), ...eventForm()])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.parish.events'));

    $event = ParishEvent::query()->firstWhere('title', 'Parish retreat');

    expect($event->days)->toHaveCount(0)
        ->and($event->schedule())->toHaveCount(3)
        ->and($event->starts_at->equalTo(CarbonImmutable::parse('2026-10-12 17:00', 'Africa/Lagos')))->toBeTrue()
        ->and($event->ends_at->equalTo(CarbonImmutable::parse('2026-10-14 19:00', 'Africa/Lagos')))->toBeTrue()
        ->and($event->whenLabel(short: true))->toBe('Mon 12 – Wed 14 Oct 2026 · 5:00 pm – 7:00 pm');
});

test('a day with other hours and a skipped day are kept as exceptions', function () {
    Livewire::test('pages::admin.parish.event-edit')
        ->set('form', [...app(ParishEventService::class)->formDefaults(), ...eventForm()])
        ->set('varies', true)
        ->set('days.2026-10-12.is_skipped', true)
        ->set('days.2026-10-13.start_time', '16:00')
        ->call('save')
        ->assertHasNoErrors();

    $event = ParishEvent::query()->with('days')->firstWhere('title', 'Parish retreat');

    expect($event->days)->toHaveCount(2)
        ->and($event->schedule()->pluck('date')->map->toDateString()->all())->toBe(['2026-10-13', '2026-10-14'])
        ->and($event->schedule()->first()['start_time'])->toBe('16:00')
        // The skipped first day does not count as the start.
        ->and($event->starts_at->equalTo(CarbonImmutable::parse('2026-10-13 16:00', 'Africa/Lagos')))->toBeTrue()
        ->and($event->hasIrregularDays())->toBeTrue();
});

test('a new event cannot start in the past and cannot end before it starts', function () {
    Livewire::test('pages::admin.parish.event-edit')
        ->set('form', [...app(ParishEventService::class)->formDefaults(), ...eventForm(['starts_on' => '2026-09-20', 'ends_on' => '2026-09-19', 'end_time' => '16:00'])])
        ->call('save')
        ->assertHasErrors(['form.starts_on', 'form.ends_on', 'form.end_time']);
});

test('the calendar shows a multi-day event on every day it runs, at that day\'s hours', function () {
    Livewire::test('pages::admin.parish.event-edit')
        ->set('form', [...app(ParishEventService::class)->formDefaults(), ...eventForm()])
        ->set('varies', true)
        ->set('days.2026-10-14.end_time', '20:30')
        ->call('save');

    $days = app(ParishContentService::class)->eventDaysBetween('2026-10-01', '2026-10-31');

    expect($days->keys()->all())->toBe(['2026-10-12', '2026-10-13', '2026-10-14'])
        ->and($days['2026-10-14']->first()['end_time'])->toBe('20:30');

    $this->get(route('events.show', ParishEvent::query()->first()))->assertOk()->assertSee('8:30 pm');
});
