# Acceptance checks

Execute meaningful tests using the actual kit's framework and test tooling. These checks are system invariants, not snapshots that merely mirror the implementation. Record pass/fail, evidence and any untested external dependency in IMPLEMENTATION_STATUS.md. 'UI looks finished' is not completion of payments or permissions.

## Schedule and booking
- Standard recurring rules produce the specified weekday/weekend times; dates display in Africa/Lagos.
- Generating the same horizon twice creates no duplicate occurrences. Special Masses remain intact.
- A one-day move changes only that occurrence; selected-day/range overrides change only previewed occurrences. Recurring-rule edits clearly differ from overrides.
- Existing intentions remain attached after time change; cancellation exposes affected bookings, preserves history and queues one notification per event/recipient.
- Range 12–26 October 2026 with Monday 06:00 yields three default selections; a moved 19 October Mass is explicitly reviewed and a cancellation excluded. Totals derive from the resulting selection and actual rule snapshots.
- Invalid ranges, out-of-horizon dates, cutoffs and capacity changes fail with recoverable draft state. Concurrent users cannot exceed configured finite capacity; unlimited-intention Masses support multiple bookings.
- Multi-item checkout cannot partially change selection or charge a hidden different amount. Expired holds and late paid callbacks enter reconciliation rather than silently overbook.
- Direct payment is staff-entered only. Public users cannot assert money was received by choosing an option.
- Card UI redirect alone cannot mark paid. No-payment booking rules work without fake transactions.

## Payments and receipts
- Card success uses verified signature/provider transaction, amount, currency and reference; tampering or mismatches do not confirm booking or post money.
- Duplicate/out-of-order webhook and browser callback produce one financial posting and one paid receipt. Retry attempts preserve original verified status.
- Evidence upload creates awaiting-review state, with no paid receipt/progress contribution. Rejection requires a reason; resubmission preserves history. Verification requires authorized actor.
- Confirmed transfer, card and authorized manual cash all use the same ledger and receipt logic.
- Reconciliation prevents one payment entered manually and later matched to a provider event from double counting.
- Refunds, partial refunds and corrections retain original records; gross, refunds and net are accurate and allocations remain auditable.
- Allocation sum equals payment amount; split allocations do not double count financial totals. Currencies are not summed together.
- Concurrent receipt issuance has unique receipt numbers; job retry does not issue duplicates. Receipt failure leaves payment verified with receipt pending.
- Unauthorized receipt/evidence downloads fail; public media URL cannot expose private evidence. Unverified acknowledgement cannot masquerade as paid receipt.

## Harvest/content
- A new year can be added without code changes; only one year is current. Archive retains old committee/programme/media/payments.
- Programme supports committee stage, multiple Sunday activities, postponement and final day; next activity uses actual date/status.
- Society and zone attribution remain readable after catalog rename/deactivation. Existing allocations don't shift when profile affiliation changes.
- Levy balances require assessed obligations. Partial verified payment/refund changes balance correctly; pending payments do not. Concurrent applications cannot apply money twice.
- Submitted society announcements are hidden from public listing, direct detail, search and feeds. Edit to published content requires a new approval revision.
- Gallery and YouTube rendering reuse kit media; private documents cannot be attached to public galleries.
- Project progress follows documented gross/net policy and verified allocations; incomplete project settings show honest empty states.
- Banns/public profiles contain only approved public fields; publication window and retention rules work.

## Authorization and appointments
- User A cannot retrieve User B's booking/payment/receipt/appointment, including guessed references and export endpoints.
- Society officers cannot view/change another society's members, announcements or executives. Multiple scoped assignments work without granting parish-admin access.
- Media role cannot read financial evidence or private pastoral notes. Catechist payment verification is allowed only when separately granted.
- Public calendar/search never leaks members, intentions without publication consent, appointment reasons or evidence.
- Two concurrent appointment requests cannot claim the same provider slot. General office hours do not create priest slots.
- Provider unavailable dates, buffers, reschedules/cancellations and request-versus-confirmed states work.

## UI and readiness
- Every route/template in page inventory is implemented or explicitly listed as deferred with reason; no misleading dead primary buttons.
- Account drafts survive validation and sign-in. Failed payments and uploads show specific recovery instructions.
- Phone/tablet/desktop layouts, keyboard navigation, visible focus, labels, contrast and reduced motion verified. Calendar has a list fallback.
- Approved reference comparison recorded; if references absent, visual parity remains unverified.
- Seed/demo content unmistakably fictional and not exposed as live parish facts. No hard-coded offering, fake bank details, false donor totals or fake live stream.
- Required migration, unit/feature tests, build/lint commands pass; queues/scheduler documented, backup/rollback and sandbox gateway runbook ready.
- External services are reported as sandbox-verified, live-verified or unconfigured, never merely 'working'.
