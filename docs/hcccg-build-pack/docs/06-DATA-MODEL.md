# Conceptual data model and invariants

This is an implementation blueprint, not a migration script. Inspect existing kit entities before introducing tables; map/reuse users, permissions, media and content structures. Use migrations compatible with the installed framework/database version.

| Entity | Core fields / relationships | Invariants |
|---|---|---|
| ParishSetting | key/value/type, editor, update date | No client-readable secrets; version critical policy settings |
| User / scoped role assignment | existing user, role, society/provider/service scope, active dates | Scope validated on every record action |
| Society / Zone | name, slug, status, approved description, public contacts | Deactivate rather than remove referenced entities |
| ParishMember / membership | user optional, verified identity, society, start/end, status | Do not require fabricated account for every walk-in; no cross-society leak |
| Executive assignment | member/profile, society, role, tenure, approval | Validated term; publication controlled |
| MassRule | weekday, local time, timezone, effective dates, active | Generator idempotent; overlapping rules validated |
| MassOccurrence | rule optional, local date, start instant, effective time, status, capacity/cutoff | Stable ID through reschedule; index date/status; distinguish special instances |
| ScheduleOverride | scope/range/selected days, action, previous/new values, actor, reason | Audit and affected bookings preserved; no silent template mutation |
| IntentionType / offering rule | name, wording guidance, pricing mode, amount/currency, approval policy, effective dates | Version/snapshot at checkout; configurable no-payment support |
| BookingBatch | owner or walk-in identity, reference, private contact, pricing snapshot, state | Stable reference and submission idempotency |
| BookingItem / MassIntention | batch, occurrence, type, approved/public wording, private notes, publication preference, status | Capacity lock/recheck; public/private text separated |
| Payment | reference, payer, currency, amount_minor, origin, method, received_at, verified_at/by, status | One canonical receipt of funds; not one row per retry |
| PaymentAttempt | payment, provider, external reference, expected amount/currency, state | Unique provider/reference; retry-safe |
| PaymentEvent | attempt/payment, external event ID, signature result, processed timestamp | Unique provider/event; redact payload secrets and personal data |
| TransferSubmission | payment, evidence reference, claimed transfer details, review actor/reason | Private file, history; reject/resubmit without erasing prior evidence |
| PaymentAllocation | payment, purpose type, target FK, amount_minor, society/zone IDs and snapshots | Allocation sum equals amount; target type valid; no report double count |
| PaymentAdjustment | payment, refund/reversal/correction type, amount, provider/reference, reason, author/state | Retain original; verified adjustment drives net totals |
| Receipt | unique number, payment, issued_at, immutable snapshot, private document ref | Verified funds only; unique number; retry-safe generation |
| HarvestYear | year, theme, dates, current flag, status, settings, published | Unique year; at most one current record |
| CommitteeAssignment | harvest, public profile/name, role, term, order | Public field approval; private contact separate |
| HarvestActivity | harvest, canonical event optional, stage/order, date/time/location, group, status, media refs | One public/calendar source; supports multiple activities per Sunday |
| LevyAssessment | harvest, subject_type/id, assessed amount/currency, due date | Unique configured obligation key; audited changes |
| LevyApplication | allocation, assessment, applied amount | Applies verified funds only; concurrency-safe balance |
| Cause / Project | slug, status, target/currency optional, collection/publish flags, media | Progress uses declared verified allocation policy |
| ProjectUpdate | project, date, content, media, published | Revision/publish control |
| Announcement + revision/review | society optional, submitter, content, attachments, status, publish window, pin | Revision approval; public query excludes drafts |
| Event / News / Reflection / Album | content fields, status, publication date, media references, slug | Reuse kit content; only public assets in public embeds |
| HistoryMilestone / ClergyTenure | year/date precision, type, person/profile, content/media, order/status | Year-only dates supported; no invented day/month |
| SacramentPage / BannsRecord | approved requirements/content, privacy fields, publication dates, reviewer | Sensitive/private data omitted from public serializer |
| OfficeService / ProviderHours | provider, service, duration/buffer, weekday, timezone, exceptions | Reception hours and priest availability independent |
| Appointment | user, provider/service, start/end, status, private reason | Overlap constraint/locking, ownership; cancellation retained |
| Notification / DeliveryAttempt | recipient, event/reference, channel, payload, status, retry key | After commit, minimal private content, deduplicated |
| AuditEvent | actor, action, subject, timestamp, redacted before/after, reason | Append-only by application policy; no secrets |

## Relationships
User → booking batch → booking items → concrete Mass occurrences.
Payment → allocations → booking batch, project/cause or levy assessment; avoid loosely typed unvalidated targets.
Payment → attempts/events, evidence/reviews, receipts and adjustments.
Harvest year → committee, activities and levy assessments. Activity/event → shared media references.
Society → scoped role assignments, memberships, executives and approved announcements.
Office provider → availability → private appointments. No linkage from public calendar to private appointment details.

## Constraints and transactions
- Money in integer minor units; never binary floats. Currency explicit; offering snapshots survive rule edits.
- Paid receipts and allocations are created using transactions and unique constraints; jobs cannot race receipt numbers.
- Atomic verification covers payment state, linked allocations/obligations and eligible booking transitions; notifications run after commit.
- Booking capacity, hold expiry and appointment overlap checks require concurrent-write protection supported by the actual database. A UI disabled button is not concurrency control.
- External provider identifiers and processed events are uniquely indexed. A verified payment cannot regress on a late failed event.
- Submitted evidence and receipt references use private storage; public media reuse never changes this classification.
- Foreign keys preserve history; do not cascade-delete money, receipts, booked occurrences or harvest attribution with a deleted user/group. Follow approved privacy retention policy for personal fields.
- Financial export queries join allocations carefully; group by payment when counting payments and by allocation when totaling purposes.
- Use factories/fixtures with obviously fictional demo content isolated from production; no real parishioner personal data in tests.
