<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::user.dashboard')->name('dashboard');

// Account
Route::livewire('/profile', 'pages::shared.profile')->name('profile');
Route::livewire('/account-settings', 'pages::user.account.account-settings')->name('account-settings');
Route::livewire('/security-settings', 'pages::user.account.security-settings')->name('security-settings');
Route::livewire('/delete-account', 'pages::user.account.delete-account')->name('delete-account');

// A copy of what is held about the account. Behind the user.allow-data-download
// switch, which closes this route as well as hiding the tab.
Route::livewire('/download-data', 'pages::user.account.download-data')->name('download-data');

// Money
Route::livewire('/transactions', 'pages::user.transactions')->name('transactions');
Route::livewire('/pledges', 'pages::user.pledges')->name('pledges');
Route::livewire('/receipts/{receipt}', 'pages::user.receipt')->name('receipt');

// Parish. Every screen here is owner-scoped: the query starts from the signed-in
// account, so a guessed reference belonging to somebody else is a 404.
Route::livewire('/mass-bookings', 'pages::user.mass-bookings')->name('mass-bookings');
Route::livewire('/mass-bookings/{booking}', 'pages::user.mass-booking')->name('mass-booking');
Route::livewire('/appointments', 'pages::user.appointments')->name('appointments');

// Only for an account holding an office in a society; everybody else gets a 404.
// The society's roll and executive. The same screen the parish opens from the
// societies list; SocietyService decides what each account may do on it.
Route::livewire('/society', 'pages::shared.society')->name('society');
Route::livewire('/society/{society}/notices/new', 'pages::user.society-notice')->name('society.notice.create');
Route::livewire('/society/{society}/notices/{notice}/edit', 'pages::user.society-notice')->name('society.notice.edit')->whereNumber('notice');

// Image library. Same screen as the admin workspace; the library query is what
// keeps one member's uploads out of another's picker.
Route::livewire('/image-library', 'pages::shared.image-library')->name('image-library');

// Video library. Embeds rather than uploads, but the same screen in both
// workspaces for the same reason — the service decides what each account sees.
Route::livewire('/video-library', 'pages::shared.video-library')->name('video-library');
