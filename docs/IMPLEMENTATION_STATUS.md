# Implementation status

**Current phase:** 7 complete locally (account & finish); phase 8 (launch readiness) open.
**Last updated:** 13 October 2026.

## Repository/stack audit
See `docs/REPO_AUDIT.md`.

## Approved design references found
None. Palette and layout matched to the approved reference designs (2026-10-13): navy `#13294a`, gold `#d19526`, white and cream `#fbf7ee`, Crimson Pro headings over Inter. Home, header, footer, page intro, section and card rebuilt to the homepage design; inner pages inherit them. Still to supply: logo, hero and parish photographs.

## Completed modules and routes

**Public** (`routes/web.php`): `/`, `/about`, `/about/history`, `/about/clergy`, `/about/leadership-history`, `/mass-liturgy`, `/mass-liturgy/times`, `/mass-liturgy/readings|saints|calendar`, `/mass-liturgy/reflections` (→ news category), `/mass-intentions/book`, `/sacraments`, `/sacraments/{slug}`, `/marriage-banns`, `/parish-life`, `/announcements`, `/announcements/{slug}`, `/events`, `/events/{slug}`, `/calendar`, `/vacancies`, `/vacancies/{slug}`, `/societies`, `/societies/{slug}`, `/harvest`, `/harvest/archive`, `/harvest/{year}`, `/harvest/{year}/activities/{slug}`, `/harvest/{year}/levy`, `/projects`, `/projects/{slug}`, `/give`, `/catechist-office`, `/parish-office`, `/appointments/book`, `/news`, `/news/{slug}`, `/gallery`, `/gallery/{id}`, `/videos`, `/contact`, `/faq`, `/search`, policy pages (kit), auth (kit).

**Member** (`/app`): dashboard, Mass bookings + detail (separate booking/payment status, slip history and resubmission, card retry, cancellation request), receipts (printable, snapshot-based), appointments, payments (kit ledger view), **My society** (officers only: roster, announcement drafts/submission/revisions).

**Admin** (`/app-splash`): dashboard parish checklist; Mass & intentions (Today with print sheet, Bookings with office entry/approve/cancel/link, Schedule with previewed date overrides + recurring week + special Masses, Intention types); Finance (Parish ledger with gross/refund/net by currency, split manual entry, two-person verification, receipts, CSV export; Transfer review); Harvest (years, current year, committee, programme, levy assessments and balances); Parish content (Announcements review queue, Events, Projects, Clergy, History, Sacraments, Banns, Vacancies); Societies & zones (officer assignment); Parish office (services, hours, closures, appointments); Parish settings.

## Acceptance checks passed (automated)
- Standard week produces the specified times; Africa/Lagos instants (`MassScheduleTest`).
- Generating the same horizon twice creates no duplicates.
- 12–26 Oct 2026 Mondays 06:00 → three Masses; moved 19 Oct flagged and keeps its id; cancelled Mass unbookable; empty weekday selection finds nothing.
- Server-side pricing; finite capacity cannot be exceeded; multi-Mass submission all-or-nothing.
- Transfer: awaiting review, no receipt; rejection needs a reason; approval verifies, allocates, receipts.
- Cash: staff-entered only, receipted once; duplicate slip reference refused; receipt issuance idempotent.
- Member A cannot open member B's booking or transfer slip; owner can.
- Society officer confined to own society (URL tampering, guessed member id).
- Concurrent appointment requests for one slot → one appointment; general office hours never create slots.
- Submitted society notice absent from list, direct URL and search.
- All 32 public pages, member and admin parish screens render on an unconfigured install.
- Kit suite (gateway signature/idempotency/reconcile/refund tests) still green.

## Commands and results
- `php artisan test --compact` → **1102 passed**.
- `vendor/bin/phpstan analyse --memory-limit=1G` → 0 errors.
- `vendor/bin/pint --test` → clean. `npm run build` → OK.

## External integrations
| Integration | State |
|---|---|
| Paystack / Flutterwave / Monnify / OPay / Korapay | **Unconfigured** — kit adapters present, offered only when keys are set. Not sandbox-verified in this build. |
| Bank transfer | **Disabled** until bank name + account number are entered in Parish settings |
| Email sender | Kit mailers; not configured/verified here |
| Readings / saints source | **Unconfigured** — link-out only when set; no scraping |
| Private evidence storage | `local` disk (`PARISH_EVIDENCE_DISK`); confirm private in production |

## Unconfirmed parish settings (empty until supplied)
Logo, photos, address, phone/email, clergy and tenures, history milestones, sacrament requirements, sick-call process, confession times, office and catechist hours, office services/priest availability, intention types and offering amounts, booking cutoff (default 12 h) and horizon (default 120 days), capacity, bank beneficiary, harvest year/theme/committee/programme/levy policy, projects and targets, societies/zones, banns policy, readings source, livestream link, refund/cancellation policy, approved policy texts.

## Remaining scope / deferred (with reason)
- **Guest booking** — deferred by design (pack default is authenticated booking with preserved draft; implemented).
- **Notifications on schedule changes** (one per affected booking) — schedule changes are logged and visible on booking pages; outbound messages not sent until a sender and policy are confirmed.
- **Refund/adjustment UI for parish payments** — kit `RefundService` handles gateway/transfer refunds from *All transactions*; no parish-specific adjustment screen yet.
- **Overpayment/underpayment resolution workflow** — reviewer rejects with reason; no dedicated reconciliation queue beyond kit "confirmed but not logged" + ledger filter.
- **Society executive approval flow, member account linking by officers** — officers manage the roster; executives shown are the assigned officers.
- **Month-grid calendar** — list view implemented (accessible fallback); grid not built.
- **Contact form** — intentionally absent until a mail sender and reader are confirmed.
- **Reflection/news split** — uses blog categories; create a `reflections` category.
- `CLAUDE.md` still describes the starter kit; update its "What this is" section when the kit rule on editing migrations in place is retired for this project.

## Known defects and production blockers
- No approved design references → visual parity unverified.
- No gateway sandbox run; no live keys. Do not enable live collection until sandbox callbacks and webhooks are verified end to end.
- Evidence disk must be private in production; queue worker and scheduler must run (`queue:work`, `schedule:run`).
- Backups/restore rehearsal, HTTPS, mail sender — not done here.
- Seeded admin `admin@example.test` / `password` must be changed.

## Next concrete action
Supply the parish facts above through **Configuration › Parish settings** and the Parish content screens; create intention types with approved offerings; configure Paystack (or chosen gateway) in sandbox and run a full card booking through callback + webhook; then review against the approved design images.
