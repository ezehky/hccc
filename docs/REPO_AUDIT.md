# Repository audit — Holy Cross Catholic Church, Gwarinpa

Audited 13 October 2026, before and during the build. Source of truth: `docs/hcccg-build-pack/`.

## Stack (as found)

| | |
|---|---|
| Framework | Laravel 13.17, PHP 8.4 runtime (8.3+ required) |
| UI | Livewire 4 single-file components (`resources/views/pages/**/⚡*.blade.php`), Flux UI free v2, Tailwind v4 CSS-first, Alpine |
| Database | SQLite locally (`.env`), migrations portable to MySQL |
| Queue | `database` driver; scheduler in `routes/console.php` |
| Tests | Pest 5 (`php artisan test --compact`), Pint, PHPStan level 1 |
| House style | `.agents/my-skills/` (read before writing code), `CLAUDE.md`, `AGENTS.md` |

## Commands that exist

```bash
composer setup                 # install, key, migrate, npm, build
composer dev                   # server + queue + vite
php artisan migrate --seed     # schema + roles, sacraments, standard Mass week
php artisan mass:generate      # Mass occurrences up to the booking horizon (idempotent)
php artisan mass:release-stale # release Masses held by abandoned card checkouts
php artisan payments:reconcile # kit: settle late/abandoned gateway checkouts
php artisan test --compact
vendor/bin/pint
vendor/bin/phpstan analyse --memory-limit=1G
npm run build
```

## Module → kit mapping

| Pack module | Reused from the kit | Added |
|---|---|---|
| Auth, accounts, profile | Password/OTP/passkey/2FA sign-in, account settings, deletion, data export | — |
| Roles & permissions | `roles` + gate map (`GateService`, `kGate`, `x-dashboard.gate.*`), activity log | Seeded roles Catechist, Parish office, Media, Finance (`ParishSeeder`); society offices as a scoped assignment (`society_officers`, `SocietyService`) |
| Parish settings | Site configuration JSON (`SiteConfigurationService`) | `parish` group + **Parish settings** screen; `kParish()` helper; `config/parish.php` |
| One payment ledger | `transactions`, gateways (Paystack, Flutterwave, Monnify, OPay, Korapay), webhooks, verify/reconcile, refunds, `PaymentSucceeded` | `payment_allocations` (split purposes, society/zone snapshots), `receipts`, walk-in payer fields, `received_at`/`recorded_by`/`verified_by`, `ParishPaymentService`, `ReceiptService`, `SettleParishPayment` listener |
| Transfer evidence | `transaction_evidence` | Private disk storage, claimed amount/date/reference, review status & history, authorized download route |
| Mass schedule & booking | — | `mass_rules`, `mass_occurrences`, `intention_types`, `mass_bookings`, `mass_booking_items`; `MassScheduleService`, `MassBookingService` |
| Harvest | — | `harvest_years`, committee, activities, `levy_assessments`; `HarvestService` |
| Projects / giving | Gateway checkout | `projects`; Give + levy pages through `ParishPaymentService::give()` |
| Societies & announcements | Rich-text editor + sanitizer, image library | `societies`, `zones`, `society_members`, `notices` (+ revisions), `NoticeService` |
| News, reflections | Blog (posts, categories, tags) at `/news`; reflections = category `reflections` | — |
| Gallery, videos | Image library (public system folders = albums), video library (provider references) | Public gallery/video pages, `ParishContentService` |
| Events, calendar | — | `parish_events`, list-view calendar |
| History, clergy, sacraments, banns, vacancies | Markdown renderer | Dedicated tables and editors |
| Office & appointments | — | `office_services`, `office_hours`, `office_closures`, `appointments` (unique `slot_key`); `AppointmentService` |
| FAQ, policies, contact | FAQs, policy pages, contact locations | Parish contact page; FAQ page |
| Site popup | Kit announcement popup (kept, renamed "Site popup") | — |

## Removed as unrelated to the parish

- Subscriptions: plans, prices, features, vendors, subscriptions; `SubscriptionService`, sync command, five events, listener, admin and member screens, enums, tests, and every subscription path in the gateways.
- Stripe and PayPal gateways (non-naira, not needed in Nigeria) with their config, env keys and tests.
- Placeholder contact locations (fake Lagos/Abuja addresses and phone numbers) from the site-config defaults.
- Member-workspace image/video library menu entries (routes kept: society officers' editors use the picker).

Kept deliberately: email campaigns/newsletter (parish communications), currencies table (money formatting depends on it; NGN default), countries, social sign-in (off by default).

## Design references

No approved homepage or Mass & Liturgy images were found in `ui/` or `../ui/`. The palette in the pack's wireframe (ink `#20343a`, parchment `#f5f3ee`, bronze `#855c29`) is applied as tokens in `resources/css/app.css` across the public site and both workspaces. **Visual parity with the approved references is unverified.**
