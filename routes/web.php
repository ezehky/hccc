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
Route::livewire('/news', 'pages::site.blog.index')->name('blog.index');
Route::livewire('/news/{post:slug}', 'pages::site.blog.show')->name('blog.show');
Route::redirect('/blog', '/news', 301);
Route::get('/mass-liturgy/reflections', fn () => redirect()->route('blog.index', ['category' => 'reflections']))->name('mass.reflections');

// ||||||||||||||||||||||||||||||||||||||||||||||||
// PARISH — public pages. Every list reads published records only; a draft, a
// submitted society notice or an unapproved bann is a 404 by direct URL too.

Route::livewire('/about', 'pages::site.about.index')->name('about');
Route::livewire('/about/history', 'pages::site.about.history')->name('about.history');
Route::livewire('/about/clergy', 'pages::site.about.clergy')->defaults('group', 'current')->name('about.clergy');
Route::livewire('/about/leadership-history', 'pages::site.about.clergy')->defaults('group', 'past')->name('about.leadership-history');

Route::livewire('/mass-liturgy', 'pages::site.mass.index')->name('mass');
Route::livewire('/mass-liturgy/times', 'pages::site.mass.times')->name('mass.times');
Route::livewire('/mass-liturgy/readings', 'pages::site.mass.resource')->defaults('topic', 'readings')->name('mass.readings');
Route::livewire('/mass-liturgy/saints', 'pages::site.mass.resource')->defaults('topic', 'saints')->name('mass.saints');
Route::livewire('/mass-liturgy/calendar', 'pages::site.mass.resource')->defaults('topic', 'calendar')->name('mass.calendar');

// Booking needs an account: the draft survives sign-in in the session, and
// a booking can then only ever be read back by the person who made it.
Route::livewire('/mass-intentions/book', 'pages::site.mass.book')->name('mass.book');

Route::livewire('/sacraments', 'pages::site.sacraments.index')->name('sacraments');
Route::livewire('/sacraments/{sacrament}', 'pages::site.sacraments.show')->name('sacraments.show');
Route::livewire('/marriage-banns', 'pages::site.banns')->name('banns');

Route::livewire('/parish-life', 'pages::site.parish-life')->name('parish-life');
Route::livewire('/announcements', 'pages::site.notices.index')->name('notices');
Route::livewire('/announcements/{slug}', 'pages::site.notices.show')->name('notices.show');
Route::livewire('/events', 'pages::site.events.index')->name('events');
Route::livewire('/events/{event:slug}', 'pages::site.events.show')->name('events.show');
Route::livewire('/calendar', 'pages::site.calendar')->name('calendar');
Route::livewire('/vacancies', 'pages::site.vacancies.index')->name('vacancies');
Route::livewire('/vacancies/{vacancy:slug}', 'pages::site.vacancies.show')->name('vacancies.show');

Route::livewire('/societies', 'pages::site.societies.index')->name('societies');
Route::livewire('/societies/{society:slug}', 'pages::site.societies.show')->name('societies.show');

Route::livewire('/harvest', 'pages::site.harvest.year')->name('harvest');
Route::livewire('/harvest/archive', 'pages::site.harvest.archive')->name('harvest.archive');
Route::livewire('/harvest/{harvestYear}', 'pages::site.harvest.year')->name('harvest.year')->whereNumber('harvestYear');
Route::livewire('/harvest/{harvestYear}/activities/{slug}', 'pages::site.harvest.activity')->name('harvest.activity')->whereNumber('harvestYear');
Route::livewire('/harvest/{harvestYear}/levy', 'pages::site.harvest.levy')->name('harvest.levy')->whereNumber('harvestYear');

Route::livewire('/projects', 'pages::site.projects.index')->name('projects');
Route::livewire('/projects/{project:slug}', 'pages::site.projects.show')->name('projects.show');
Route::livewire('/give', 'pages::site.give')->name('give');

Route::livewire('/catechist-office', 'pages::site.offices.catechist')->name('catechist-office');
Route::livewire('/parish-office', 'pages::site.offices.parish')->name('parish-office');
Route::livewire('/appointments/book', 'pages::site.offices.book')->name('appointments.book');

Route::livewire('/gallery', 'pages::site.gallery.index')->name('gallery');
Route::livewire('/gallery/{folder}', 'pages::site.gallery.show')->name('gallery.show');
Route::livewire('/videos', 'pages::site.videos')->name('videos');

Route::livewire('/contact', 'pages::site.contact')->name('contact');
Route::livewire('/faq', 'pages::site.faq')->name('faq');
Route::livewire('/search', 'pages::site.search')->name('search');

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
