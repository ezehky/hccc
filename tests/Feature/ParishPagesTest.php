<?php

use App\Enums\StatusNotice;
use App\Enums\UserTypeEnum;
use App\Models\Notice;
use App\Models\Society;
use App\Services\MassScheduleService;

beforeEach(function () {
    app(MassScheduleService::class)->seedStandardRules();
    app(MassScheduleService::class)->generate(14);
});

test('every public parish page renders on an unconfigured install', function (string $route) {
    $this->get(route($route))->assertOk();
})->with([
    'home', 'about', 'about.history', 'about.clergy', 'about.leadership-history',
    'mass', 'mass.times', 'mass.readings', 'mass.saints', 'mass.calendar', 'mass.book',
    'sacraments', 'banns', 'parish-life', 'notices', 'events', 'calendar', 'vacancies',
    'societies', 'harvest', 'harvest.archive', 'projects', 'give',
    'catechist-office', 'parish-office', 'appointments.book',
    'blog.index', 'gallery', 'videos', 'contact', 'faq', 'search',
]);

test('a submitted society notice is invisible to the public by list, URL and search', function () {
    $society = Society::query()->create(['name' => 'Catholic Women Organisation', 'slug' => 'cwo']);

    Notice::query()->create([
        'society_id' => $society->id,
        'title' => 'Draft fundraiser notice',
        'slug' => 'draft-fundraiser-notice',
        'body' => 'Not yet approved.',
        'status' => StatusNotice::SUBMITTED,
    ]);

    $this->get(route('notices'))->assertOk()->assertDontSee('Draft fundraiser notice');
    $this->get(route('notices.show', 'draft-fundraiser-notice'))->assertNotFound();
    $this->get(route('search', ['q' => 'fundraiser']))->assertOk()->assertDontSee('Draft fundraiser notice');
});

test('member parish screens render for a signed-in member', function (string $route) {
    $member = userOfType(UserTypeEnum::USER, ['email_verified_at' => now()]);

    $this->actingAs($member)->get(route($route))->assertOk();
})->with(['user.dashboard', 'user.mass-bookings', 'user.appointments', 'user.transactions']);

test('a member without a society office cannot open the society dashboard', function () {
    $member = userOfType(UserTypeEnum::USER, ['email_verified_at' => now()]);

    $this->actingAs($member)->get(route('user.society'))->assertNotFound();
});

test('admin parish screens render for the protected role', function (string $route) {
    $admin = userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]);

    $this->actingAs($admin)->get(route($route))->assertOk();
})->with([
    'admin.dashboard', 'admin.mass.today', 'admin.mass.schedule', 'admin.mass.bookings', 'admin.mass.intention-types', 'admin.mass.liturgical-days',
    'admin.finance.ledger', 'admin.finance.transfers', 'admin.harvest',
    'admin.parish.notices', 'admin.parish.events', 'admin.parish.projects', 'admin.parish.clergy',
    'admin.parish.history', 'admin.parish.sacraments', 'admin.parish.banns', 'admin.parish.vacancies',
    'admin.parish.societies', 'admin.parish.zones', 'admin.parish.office', 'admin.parish.appointments',
    'admin.parish.settings',
]);
