<?php

use App\Enums\ActivityActionEnum;
use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Enums\StatusDefault;
use App\Enums\UserTypeEnum;
use App\Models\ActivityLog;
use App\Models\LiturgicalDay;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 09:00', 'Africa/Lagos'));

    $this->admin = userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]);
});

/**
 * A published day for 7 October 2026 with readings and a saint.
 */
function rosaryDay(array $overrides = []): LiturgicalDay
{
    return LiturgicalDay::query()->create([
        'liturgical_date' => '2026-10-07',
        'title' => 'Tuesday of the Twenty-Seventh Week in Ordinary Time',
        'day_rank' => LiturgicalRankEnum::MEMORIAL,
        'liturgical_colour' => LiturgicalColourEnum::WHITE,
        'first_reading' => 'Galatians 1:13-24',
        'psalm' => 'Psalm 139:1b-3, 13-14ab, 14c-15',
        'gospel' => 'Luke 10:38-42',
        'saint_name' => 'Our Lady of the Rosary',
        'saint_prayer' => 'O Mary, Queen of the Holy Rosary, pray for us.',
        'status' => StatusDefault::ACTIVE,
        ...$overrides,
    ]);
}

test('an admin enters a liturgical day and the write is logged', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::admin.parish.liturgical-day-edit')
        ->set('form.liturgical_date', '2026-10-07')
        ->set('form.title', 'Tuesday of the Twenty-Seventh Week in Ordinary Time')
        ->set('form.gospel', 'Luke 10:38-42')
        ->set('form.status', true)
        ->call('save')
        ->assertHasNoErrors();

    $day = LiturgicalDay::query()->sole();

    expect($day->gospel)->toBe('Luke 10:38-42')
        ->and($day->status)->toBe(StatusDefault::ACTIVE)
        ->and(ActivityLog::query()->where('activity_log_action', ActivityActionEnum::CREATE)->where('description', 'like', '%liturgical day%')->exists())->toBeTrue();
});

test('a date can only be entered once', function () {
    rosaryDay();

    Livewire::actingAs($this->admin)
        ->test('pages::admin.parish.liturgical-day-edit')
        ->set('form.liturgical_date', '2026-10-07')
        ->set('form.title', 'A second copy')
        ->call('save')
        ->assertHasErrors('form.liturgical_date');
});

test('a published day appears on the readings, saint, calendar and home pages', function () {
    rosaryDay();

    $this->get(route('mass.readings'))->assertOk()->assertSee('Luke 10:38-42')->assertSee('Twenty-Seventh Week');
    $this->get(route('mass.saints'))->assertOk()->assertSee('Our Lady of the Rosary')->assertSee('Let us pray');
    $this->get(route('mass.calendar'))->assertOk()->assertSee('Our Lady of the Rosary')->assertSee('Memorial');
    $this->get(route('home'))->assertOk()->assertSee('Galatians 1:13-24')->assertSee('Our Lady of the Rosary');
});

test('an unpublished day is shown nowhere and the page says nothing is published', function () {
    rosaryDay(['status' => StatusDefault::INACTIVE]);

    $this->get(route('mass.readings'))->assertOk()->assertDontSee('Luke 10:38-42')->assertSee('have not been published yet');
    $this->get(route('mass.saints'))->assertOk()->assertDontSee('Our Lady of the Rosary');
    $this->get(route('mass.calendar'))->assertOk()->assertDontSee('Our Lady of the Rosary');
});

test('the readings page steps by day and lists a week', function () {
    rosaryDay();
    rosaryDay(['liturgical_date' => '2026-10-08', 'title' => 'Wednesday of the Twenty-Seventh Week', 'gospel' => 'Luke 11:1-4', 'saint_name' => null]);

    $this->get(route('mass.readings'))
        ->assertOk()
        ->assertSee('Luke 10:38-42')
        ->assertSee(route('mass.readings', ['date' => '2026-10-08', 'view' => 'day']));

    $this->get(route('mass.readings', ['date' => '2026-10-08', 'view' => 'day']))
        ->assertOk()
        ->assertSee('Luke 11:1-4');

    $this->get(route('mass.readings', ['date' => '2026-10-08', 'view' => 'week']))
        ->assertOk()
        ->assertSee('Luke 10:38-42')
        ->assertSee('Luke 11:1-4');
});

test('saints can be searched by name', function () {
    rosaryDay();

    $this->get(route('mass.saints', ['view' => 'search', 'q' => 'Rosary']))
        ->assertOk()
        ->assertSee('Our Lady of the Rosary');

    $this->get(route('mass.saints', ['view' => 'search', 'q' => 'Ignatius']))
        ->assertOk()
        ->assertDontSee('Our Lady of the Rosary');
});
