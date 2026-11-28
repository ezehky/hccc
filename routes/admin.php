<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
Route::livewire('/profile', 'pages::shared.profile')->name('profile');

// Site Configuration
Route::prefix('/site-config')->name('config.')->group(function () {
    Route::livewire('/info', 'pages::admin.configs.site-config')->name('site');
    Route::livewire('/security', 'pages::admin.configs.security')->name('security');
    Route::livewire('/preferences', 'pages::admin.configs.preferences')->name('preferences');
    Route::livewire('/brand-colors', 'pages::admin.configs.brand-colors')->name('brand-colors');
    Route::livewire('/email-senders', 'pages::admin.configs.email-senders')->name('email-senders');
    Route::livewire('/email-delivery', 'pages::admin.configs.email-delivery')->name('email-delivery');
    // Where uploads are kept — this server or a Cloudflare R2 bucket — and the
    // sync that moves them between the two.
    Route::livewire('/file-storage', 'pages::admin.configs.file-storage')->name('file-storage');
    Route::livewire('/social-handles', 'pages::admin.configs.social-handles')->name('social-handles');
    Route::livewire('/contact-locations', 'pages::admin.configs.contact-locations')->name('contact-locations');
    Route::livewire('/json', 'pages::admin.configs.json-editor')->name('json');
    Route::livewire('/notification-types', 'pages::admin.configs.notification-types')->name('notification-types');
    Route::livewire('/currencies', 'pages::admin.configs.currencies')->name('currencies');
    Route::livewire('/logs', 'pages::admin.configs.logs')->name('logs');
});

// Static Content
Route::prefix('/static')->name('static.')->group(function () {
    Route::livewire('/policies', 'pages::admin.static.policies')->name('policies');
    Route::livewire('/faqs', 'pages::admin.static.faqs')->name('faqs');
});

// Image library. The same screen in both workspaces — the service decides what
// each account may see, so there is nothing workspace-specific in the page.
Route::livewire('/image-library', 'pages::shared.image-library')->name('image-library');

// One member's library. Their uploads are private and deliberately absent from the
// admin library and picker, so this is the only way in — reached from the user list
// or from the account page, never by browsing.
Route::livewire('/image-library/{user}', 'pages::shared.image-library')->name('user-image-library');

// Video library. Admin-only: members have no video library, so there is no
// per-member route to go with it.
Route::livewire('/video-library', 'pages::shared.video-library')->name('video-library');

// Parish — Mass and intentions
Route::prefix('mass')->name('mass.')->group(function () {
    Route::livewire('/today', 'pages::admin.parish.intentions-today')->name('today');
    Route::livewire('/schedule', 'pages::admin.parish.mass-schedule')->name('schedule');
    Route::livewire('/homilies', 'pages::admin.parish.homilies')->name('homilies');
    Route::livewire('/homilies/{occurrence}/edit', 'pages::admin.parish.homily-edit')->name('homilies.edit')->whereNumber('occurrence');
    Route::livewire('/bookings', 'pages::admin.parish.mass-bookings')->name('bookings');
    Route::livewire('/bookings/new', 'pages::admin.parish.mass-booking-entry')->name('bookings.create');
    Route::livewire('/intention-types', 'pages::admin.parish.intention-types')->name('intention-types');
    Route::livewire('/liturgical-days', 'pages::admin.parish.liturgical-days')->name('liturgical-days');
    Route::livewire('/liturgical-days/new', 'pages::admin.parish.liturgical-day-edit')->name('liturgical-days.create');
    Route::livewire('/liturgical-days/{liturgicalDay}/edit', 'pages::admin.parish.liturgical-day-edit')->name('liturgical-days.edit');
    Route::livewire('/prayers', 'pages::admin.parish.prayers')->name('prayers');
    Route::livewire('/prayers/new', 'pages::admin.parish.prayer-edit')->name('prayers.create');
    Route::livewire('/prayers/{prayer}/edit', 'pages::admin.parish.prayer-edit')->name('prayers.edit');
});

// Parish — finance. One ledger; these are views onto it.
Route::prefix('finance')->name('finance.')->group(function () {
    Route::livewire('/ledger', 'pages::admin.parish.ledger')->name('ledger');
    Route::livewire('/ledger/new', 'pages::admin.parish.ledger-entry')->name('ledger.create');
    Route::livewire('/transfers', 'pages::admin.parish.transfers')->name('transfers');
    Route::livewire('/bank-accounts', 'pages::admin.parish.bank-accounts')->name('bank-accounts');

    // Split accounts: where a card payment for a collection is shared with
    // the society or office it belongs to. Its own gate - who is paid out, and
    // into which bank account, is not something every finance role decides.
    Route::livewire('/subaccounts', 'pages::admin.parish.subaccounts')->name('subaccounts');
    Route::livewire('/subaccounts/new', 'pages::admin.parish.subaccount-edit')->name('subaccounts.create');
    Route::livewire('/subaccounts/{subaccount}/edit', 'pages::admin.parish.subaccount-edit')->name('subaccounts.edit')->whereNumber('subaccount');
    Route::livewire('/pledges', 'pages::admin.parish.pledges')->name('pledges');
    Route::livewire('/receipts/{receipt}', 'pages::user.receipt')->name('receipt');
});

// Parish — harvest
Route::livewire('/harvest', 'pages::admin.parish.harvest-years')->name('harvest');
Route::livewire('/harvest/new', 'pages::admin.parish.harvest-year-edit')->name('harvest.create');
Route::livewire('/harvest/{harvestYear}/edit', 'pages::admin.parish.harvest-year-edit')->name('harvest.edit')->whereNumber('harvestYear');
Route::livewire('/harvest/{harvestYear}', 'pages::admin.parish.harvest-year')->name('harvest.year')->whereNumber('harvestYear');
Route::livewire('/harvest/{harvestYear}/activities/new', 'pages::admin.parish.harvest-activity-edit')->name('harvest.activities.create')->whereNumber('harvestYear');
Route::livewire('/harvest/{harvestYear}/activities/{activityId}/edit', 'pages::admin.parish.harvest-activity-edit')->name('harvest.activities.edit')->whereNumber(['harvestYear', 'activityId']);

// Parish — content, societies and the office
Route::prefix('parish')->name('parish.')->group(function () {
    Route::livewire('/notices', 'pages::admin.parish.notices')->name('notices');
    Route::livewire('/notices/new', 'pages::admin.parish.notice-edit')->name('notices.create');
    Route::livewire('/notices/{notice}/edit', 'pages::admin.parish.notice-edit')->name('notices.edit');
    Route::livewire('/events', 'pages::admin.parish.events')->name('events');
    Route::livewire('/events/new', 'pages::admin.parish.event-edit')->name('events.create');
    Route::livewire('/events/{event}/edit', 'pages::admin.parish.event-edit')->name('events.edit');
    Route::livewire('/projects', 'pages::admin.parish.projects')->name('projects');
    Route::livewire('/projects/new', 'pages::admin.parish.project-edit')->name('projects.create');
    Route::livewire('/projects/{project}/edit', 'pages::admin.parish.project-edit')->name('projects.edit');
    Route::livewire('/clergy', 'pages::admin.parish.clergy')->name('clergy');
    Route::livewire('/clergy/new', 'pages::admin.parish.clergy-edit')->name('clergy.create');
    Route::livewire('/clergy/{clergy}/edit', 'pages::admin.parish.clergy-edit')->name('clergy.edit');
    Route::livewire('/outstations', 'pages::admin.parish.outstations')->name('outstations');
    Route::livewire('/registrations', 'pages::admin.parish.registrations')->name('registrations');
    Route::livewire('/programmes', 'pages::admin.parish.programmes')->name('programmes');
    Route::livewire('/programmes/new', 'pages::admin.parish.programme-edit')->name('programmes.create');
    Route::livewire('/programmes/{programme}/edit', 'pages::admin.parish.programme-edit')->name('programmes.edit')->whereNumber('programme');
    Route::livewire('/outstations/new', 'pages::admin.parish.outstation-edit')->name('outstations.create');
    Route::livewire('/outstations/{outstation}/edit', 'pages::admin.parish.outstation-edit')->name('outstations.edit');
    Route::livewire('/history', 'pages::admin.parish.history')->name('history');
    Route::livewire('/history/new', 'pages::admin.parish.history-edit')->name('history.create');
    Route::livewire('/history/{milestone}/edit', 'pages::admin.parish.history-edit')->name('history.edit');
    Route::livewire('/sacraments', 'pages::admin.parish.sacraments')->name('sacraments');
    Route::livewire('/sacraments/{sacrament}/edit', 'pages::admin.parish.sacrament-edit')->name('sacraments.edit');
    Route::livewire('/banns', 'pages::admin.parish.banns')->name('banns');
    Route::livewire('/knighthood-banns', 'pages::admin.parish.knighthood-banns')->name('knighthood-banns');
    Route::livewire('/teachings', 'pages::admin.parish.teachings')->name('teachings');
    Route::livewire('/teachings/new', 'pages::admin.parish.teaching-edit')->name('teachings.create');
    Route::livewire('/teachings/{teaching}/edit', 'pages::admin.parish.teaching-edit')->name('teachings.edit');
    Route::livewire('/vacancies', 'pages::admin.parish.vacancies')->name('vacancies');
    Route::livewire('/vacancies/new', 'pages::admin.parish.vacancy-edit')->name('vacancies.create');
    Route::livewire('/vacancies/{vacancy}/edit', 'pages::admin.parish.vacancy-edit')->name('vacancies.edit');
    Route::livewire('/societies', 'pages::admin.parish.societies')->name('societies');
    Route::livewire('/societies/new', 'pages::admin.parish.society-edit')->name('societies.create');
    Route::livewire('/societies/{society}/edit', 'pages::admin.parish.society-edit')->name('societies.edit');
    Route::livewire('/societies/{record}/members', 'pages::shared.society')->name('societies.members');
    Route::livewire('/zones', 'pages::admin.parish.zones')->name('zones');
    Route::livewire('/office', 'pages::admin.parish.office')->name('office');
    Route::livewire('/appointments', 'pages::admin.parish.appointments')->name('appointments');
    Route::livewire('/settings', 'pages::admin.parish.settings')->name('settings');
});

// Money
Route::livewire('/transactions', 'pages::admin.transactions')->name('transactions');

// What the payment providers sent and were asked: webhooks, traces, and which
// providers this install can use. Its own gate, so a role can review payments
// without seeing the plumbing.
Route::livewire('/payments', 'pages::admin.payments')->name('payments');

// Blog. The editor is its own screen rather than a modal: a post is long-form,
// and a rich-text editor inside a dialog fights the page for scroll.
Route::livewire('/categories/{category_group}', 'pages::admin.content.categories')->name('categories');
Route::livewire('/tags', 'pages::admin.content.tags')->name('tags');

// Media posts - the public Activities page. Long-form, so the editor is its own page.
Route::livewire('/media-posts', 'pages::admin.content.media-posts')->name('media-posts');
Route::livewire('/media-posts/new', 'pages::admin.content.media-post-edit')->name('media-posts.create');
Route::livewire('/media-posts/{mediaPost}/edit', 'pages::admin.content.media-post-edit')->name('media-posts.edit');

// The popup on the public pages. Only the latest live one is shown.
Route::livewire('/announcements', 'pages::admin.content.announcements')->name('announcements');
Route::prefix('blog')->name('blog.')->group(function () {
    Route::livewire('/posts', 'pages::admin.content.posts')->name('blogs');
    Route::livewire('/posts/new', 'pages::admin.content.post-edit')->name('create');
    Route::livewire('/posts/{post}/edit', 'pages::admin.content.post-edit')->name('edit');
});

// Email Marketing. Campaign details/builder/recipients/review is one wizard over a
// single growing record rather than four routes — see ⚡campaign-builder.blade.php.
Route::prefix('marketing')->name('marketing.')->group(function () {
    Route::livewire('/campaigns', 'pages::admin.marketing.campaigns')->name('campaigns');
    Route::livewire('/campaigns/new', 'pages::admin.marketing.campaign-builder')->name('campaigns.create');
    Route::livewire('/campaigns/{campaign}/edit', 'pages::admin.marketing.campaign-builder')->name('campaigns.edit');

    Route::livewire('/templates', 'pages::admin.marketing.templates')->name('templates');
    Route::livewire('/templates/new', 'pages::admin.marketing.template-builder')->name('templates.create');
    Route::livewire('/templates/{template}/edit', 'pages::admin.marketing.template-builder')->name('templates.edit');

    Route::livewire('/sections', 'pages::admin.marketing.sections')->name('sections');
    Route::livewire('/sections/new', 'pages::admin.marketing.section-editor')->name('sections.create');
    Route::livewire('/sections/{section}/edit', 'pages::admin.marketing.section-editor')->name('sections.edit');

    Route::livewire('/sent', 'pages::admin.marketing.sent')->name('sent');
    Route::livewire('/sent/{campaign}', 'pages::admin.marketing.sent-view')->name('sent.show');

    Route::livewire('/settings', 'pages::admin.marketing.settings')->name('settings');
});

// User Management Routes
Route::livewire('/admins', 'pages::admin.users.admins')->name('admins');
Route::livewire('/users', 'pages::admin.users.users')->name('users');
Route::livewire('/roles', 'pages::admin.users.roles')->name('roles');
Route::livewire('/activity-logs', 'pages::admin.users.activity-logs')->name('activity-logs');

// Who gets the newsletter. Accounts and address-only rows in one listing, because
// the send does not tell them apart — see NewsletterService.
Route::livewire('/newsletter', 'pages::admin.users.newsletter')->name('newsletter');

// Accounts that reached the end of their deletion window and were anonymized rather
// than removed. Soft-deleted rows, so every other screen's default scope hides them —
// this is the only way to see or finish removing one.
Route::livewire('/deleted-accounts', 'pages::admin.users.trashed-accounts')->name('deleted-accounts');
Route::livewire('/user/{user}', 'pages::admin.users.user-view')->name('user');
