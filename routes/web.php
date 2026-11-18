<?php

use App\Enums\PolicyTypeEnum;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\PolicyPageController;
use App\Http\Controllers\Site;
use App\Http\Controllers\SocialAuthController;
use App\Models\TransactionEvidence;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\ImpersonationService;
use App\Services\ParishPaymentService;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', Site\HomeController::class)->name('home');

// Legal pages. One route per policy type, named after the case, so /terms is
// route('terms') and adding a case to the enum publishes a page without anything
// here needing an edit. The type is bound as a route default rather than a URL
// segment, which keeps the URLs flat and the route names stable.
foreach (PolicyTypeEnum::cases() as $policyType) {
    Route::get("/{$policyType->value}", PolicyPageController::class)
        ->defaults('type', $policyType->value)
        ->name($policyType->routeName());
}

// Take an address off the newsletter. Signed and outside every middleware group:
// the link has to work straight from an email, for somebody who never had an
// account and for somebody who is signed in as a different one. Unsubscribing is
// not a change that needs proving twice, so the signature is the whole check.
Route::livewire('/unsubscribe/{user:email}', 'pages::site.unsubscribe')
    ->middleware('signed')
    ->name('newsletter.unsubscribe');

// News, reflections and homilies are the kit's blog under the parish's own
// words. The show page refuses anything that is not live, so drafts and
// scheduled posts are not reachable by guessing a slug.
Route::get('/news', [Site\BlogController::class, 'index'])->name('blog.index');
Route::get('/news/{post:slug}', [Site\BlogController::class, 'show'])->name('blog.show');
Route::redirect('/blog', '/news', 301);
// Homilies belong to the Masses they were preached at; the old reflections
// address lands on them.
Route::get('/mass-liturgy/reflections', fn () => redirect()->route('mass.homilies', [], 301))->name('mass.reflections');
Route::get('/mass-liturgy/homilies', [Site\MassController::class, 'homilies'])->name('mass.homilies');
Route::get('/mass-liturgy/homilies/{occurrence}', [Site\MassController::class, 'homily'])->name('mass.homily')->whereNumber('occurrence');

// ||||||||||||||||||||||||||||||||||||||||||||||||
// PARISH — public pages. Every list reads published records only; a draft, a
// submitted society notice or an unapproved bann is a 404 by direct URL too.
//
// A page a visitor only reads is a controller in App\Http\Controllers\Site and
// a Blade view under resources/views/site/: crawlable, cacheable, and no
// component round trip for a filter that is just a query string. A page the
// visitor fills in or steps through — booking a Mass, giving, the harvest levy,
// an appointment, the unsubscribe preferences — stays a Livewire page.

// The Parish section. Its route names keep the older "about." prefix, which
// nothing outside this file sees; the addresses are /parish/....
Route::get('/parish', [Site\AboutController::class, 'index'])->name('about');
Route::get('/parish/history', [Site\AboutController::class, 'history'])->name('about.history');
// One clergy page, filtered by rank (?rank=archbishop); each rank lists those
// serving now, then those who served before. The old past-priests address
// lands on the priests, where the past ones are.
Route::livewire('/parish/clergy', 'pages::site.about.clergy')->name('about.clergy');
Route::get('/parish/clergy/{clergy}', [Site\AboutController::class, 'clergyMember'])->name('about.clergy.show')->whereNumber('clergy');
Route::get('/parish/leadership-history', fn () => redirect()->route('about.clergy', [], 301))->name('about.leadership-history');
// A parish with no outstations published has no Outstations link, and the
// list is empty rather than missing.
Route::get('/parish/outstations', [Site\OutstationController::class, 'index'])->name('outstations');
// Register with the parish: a request the parish approves, not an account.
Route::livewire('/parish/register', 'pages::site.register-parishioner')->name('parish-register');
// Confession, catechism classes, Bible study and everything else that recurs.
Route::get('/parish/programmes', [Site\ProgrammeController::class, 'index'])->name('programmes');
Route::get('/parish/outstations/{outstation:slug}', [Site\OutstationController::class, 'show'])->name('outstations.show');

// Anything shared or bookmarked under the old /about addresses still arrives,
// query string and all.
Route::get('/about/{path?}', fn (Request $request, ?string $path = null) => redirect(
    '/parish'.($path ? '/'.$path : '').($request->getQueryString() ? '?'.$request->getQueryString() : ''),
    301,
))->where('path', '.*');

Route::get('/mass-liturgy', [Site\MassController::class, 'index'])->name('mass');
Route::get('/mass-liturgy/times', [Site\MassController::class, 'times'])->name('mass.times');
Route::get('/mass-liturgy/readings', [Site\MassController::class, 'resource'])->defaults('topic', 'readings')->name('mass.readings');
Route::get('/mass-liturgy/saints', [Site\MassController::class, 'resource'])->defaults('topic', 'saints')->name('mass.saints');
Route::get('/mass-liturgy/calendar', [Site\MassController::class, 'resource'])->defaults('topic', 'calendar')->name('mass.calendar');

// The prayer book. The list is a Livewire page so its search narrows as the
// visitor types; one prayer is read-only, so a controller page. An
// unpublished prayer is a 404 by its slug too.
Route::livewire('/prayers', 'pages::site.prayers.index')->name('prayers');
Route::get('/prayers/{prayer:slug}', Site\PrayerController::class)->name('prayers.show');

// Booking needs an account: the draft survives sign-in in the session, and
// a booking can then only ever be read back by the person who made it.
Route::livewire('/mass-intentions/book', 'pages::site.mass.book')->name('mass.book');

Route::get('/sacraments', [Site\SacramentController::class, 'index'])->name('sacraments');
Route::get('/sacraments/{sacrament}', [Site\SacramentController::class, 'show'])->name('sacraments.show');
// Learn the faith: the list narrows as the visitor types, so Livewire; one
// lesson is read-only, so an invokable controller. Drafts are a 404 by slug.
Route::livewire('/learn-the-faith', 'pages::site.teachings.index')->name('teachings');
Route::get('/learn-the-faith/{teaching:slug}', Site\TeachingController::class)->name('teachings.show');
Route::get('/banns-marriage-and-knighthood', [Site\SacramentController::class, 'banns'])->name('banns');

Route::get('/parish-life', [Site\ParishLifeController::class, 'index'])->name('parish-life');
Route::get('/announcements', [Site\NoticeController::class, 'index'])->name('notices');
Route::get('/announcements/{slug}', [Site\NoticeController::class, 'show'])->name('notices.show');
Route::get('/events', [Site\EventController::class, 'index'])->name('events');
Route::get('/events/{event:slug}', [Site\EventController::class, 'show'])->name('events.show');
Route::get('/calendar', [Site\ParishLifeController::class, 'calendar'])->name('calendar');
Route::get('/vacancies', [Site\VacancyController::class, 'index'])->name('vacancies');
Route::get('/vacancies/{vacancy:slug}', [Site\VacancyController::class, 'show'])->name('vacancies.show');

Route::get('/societies', [Site\SocietyController::class, 'index'])->name('societies');
Route::get('/societies/{society:slug}', [Site\SocietyController::class, 'show'])->name('societies.show');
// A zone's page is its society's page under its own address. A parish with no
// zones published has no Zones link, and the list is empty rather than missing.
Route::get('/zones', [Site\SocietyController::class, 'zones'])->name('zones');
Route::get('/zones/{society:slug}', [Site\SocietyController::class, 'zone'])->name('zones.show');

// Find Me: only parishioners who turned it on from their profile, and only
// what each of them ticked.
Route::get('/find-me', Site\DirectoryController::class)->name('find-me');

Route::get('/harvest', [Site\HarvestController::class, 'year'])->name('harvest');
Route::get('/harvest/archive', [Site\HarvestController::class, 'archive'])->name('harvest.archive');
Route::get('/harvest/{harvestYear}', [Site\HarvestController::class, 'year'])->name('harvest.year')->whereNumber('harvestYear');
Route::get('/harvest/{harvestYear}/activities/{slug}', [Site\HarvestController::class, 'activity'])->name('harvest.activity')->whereNumber('harvestYear');
Route::livewire('/harvest/{harvestYear}/levy', 'pages::site.harvest.levy')->name('harvest.levy')->whereNumber('harvestYear');

Route::get('/projects', [Site\ProjectController::class, 'index'])->name('projects');
Route::get('/projects/{project:slug}', [Site\ProjectController::class, 'show'])->name('projects.show');
Route::livewire('/give', 'pages::site.give')->name('give');

Route::get('/catechist-office', [Site\OfficeController::class, 'catechist'])->name('catechist-office');
Route::get('/parish-office', [Site\OfficeController::class, 'parish'])->name('parish-office');
Route::livewire('/appointments/book', 'pages::site.offices.book')->name('appointments.book');

// Activities: the media team's posts, photos and videos together. The old
// Gallery and Videos pages are answered by it; a public library folder still
// opens on its own, because parish history milestones link to theirs.
Route::get('/activities', [Site\MediaPostController::class, 'index'])->name('activities');
Route::get('/activities/{mediaPost:slug}', [Site\MediaPostController::class, 'show'])->name('activities.show');
Route::redirect('/gallery', '/activities', 301)->name('gallery');
Route::get('/gallery/{folder}', [Site\GalleryController::class, 'show'])->name('gallery.show');
Route::get('/videos', fn () => redirect()->route('activities', ['show' => 'videos'], 301))->name('videos');
Route::get('/vatican-news', [Site\VaticanNewsController::class, 'index'])->name('vatican-news');

Route::get('/contact', [Site\PageController::class, 'contact'])->name('contact');
Route::get('/faq', [Site\PageController::class, 'faq'])->name('faq');
Route::get('/search', [Site\PageController::class, 'search'])->name('search');

// Authentication Routes
Route::middleware('guest')->group(function (): void {

    Route::livewire('/register', 'pages::auth.register')->name('register');
    Route::livewire('/login', 'pages::auth.login')->name('login');
    Route::livewire('/forgot-password', 'pages::auth.forgot-password')->name('password.request');

    // Registers and signs in with an emailed six-digit code, no password involved.
    Route::livewire('/passwordless', 'pages::auth.passwordless')->name('passwordless');

    // The second factor. Sits in the guest group because the first factor stands
    // the session back down before sending anybody here — a half-signed-in
    // account must not be able to reach anything while it waits.
    Route::livewire('/two-factor', 'pages::auth.two-factor-challenge')->name('two-factor.challenge');

    // The browser reports the visitor's zone once; every kDatetimeConverter() call
    // afterwards reads it from the session, so timestamps render in local time
    // before the account has a saved timezone.
    Route::post('/set-timezone', function (Request $request) {

        $request->validate([
            'timezone' => 'required|string',
        ]);

        // Store the user's timezone in the session
        $request->session()->put('user-timezone', $request->input('timezone'));

        return response()->json(['message' => 'Timezone set successfully.']);
    })->name('set-timezone');
});

// Social sign-in. Deliberately outside the guest group: the same callback both
// signs somebody in and connects a provider to an account that is already signed
// in, and a guest middleware would block the second case.
Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');

// Payments. The callback is where a vendor's checkout sends the customer back
// to; it asks the vendor what happened and believes nothing in the URL, so it is
// outside the auth group — a session that expired during checkout must not cost
// the customer their confirmation. The webhook is outside CSRF ("webhooks/*" in
// bootstrap/app.php) and authenticates by the vendor's signature instead.
Route::get('/payments/{vendor}/callback/{reference}', PaymentCallbackController::class)
    ->middleware('throttle:30,1')
    ->name('payments.callback');

Route::post('/webhooks/payments/{vendor}', PaymentWebhookController::class)
    ->middleware('throttle:300,1')
    ->name('payments.webhook');

// Email Verification
Route::livewire('/email-verification/{user:email}', 'pages::auth.email-verification')->name('email.verification');

// Undo a scheduled account deletion. Signed and time-limited rather than sat
// behind the login: the link has to work straight from the email, including for
// somebody who has already forgotten they asked. It is deliberately outside the
// guest group so that clicking it while signed in works too.
Route::get('/account/restore/{user}', function (User $user) {
    $service = app(AccountDeletionService::class);

    // Nothing to undo. A link used twice, or one clicked after an administrator
    // already put the account back, is a 404 rather than a silent no-op.
    abort_unless($service->isPending($user), 404);

    $service->cancel($user, notify: false);

    $message = 'Welcome back. Your account is no longer scheduled for deletion.';

    return auth()->id() === $user->id
        ? redirect()->to($user->user_type->dashboardRoute())->with('message', $message)
        : redirect()->route('login')->with('message', $message);
})->middleware('signed')->name('account.restore');

// General Auth Routes
Route::middleware('auth')->group(function (): void {
    // Hand the session back to the administrator who started impersonating.
    //
    // In the auth group rather than an admin one: while it is running the signed-in
    // account *is* the member, so an admin-only middleware would refuse the one route
    // that ends it and strand the administrator inside somebody else's account.
    Route::get('/stop-impersonating', function () {
        $service = app(ImpersonationService::class);

        abort_unless($service->isImpersonating(), 404);

        $redirect = $service->stop();

        return $redirect
            ? redirect()->to($redirect)->with('message', 'You are back on your own account.')
            : redirect()->route('login')->with('message', 'That session has ended. Please sign in again.');
    })->name('impersonation.stop');

    // A transfer slip, to the payer or to finance staff only. Never a public URL.
    Route::get('/evidence/{evidence}', function (TransactionEvidence $evidence) {
        return app(ParishPaymentService::class)->downloadEvidence($evidence, auth()->user());
    })->name('evidence.download');

    // Logout Route
    Route::get('/logout', function () {
        // Log out the user and invalidate the session
        app(UserService::class)->logoutUser();

        // Redirect to the login page
        return redirect()->route('login');
    })->name('logout');
});
