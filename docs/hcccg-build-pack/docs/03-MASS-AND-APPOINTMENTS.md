# Mass scheduling, intentions and office appointments

## Schedule model
A recurring rule says which weekday/time normally exists. A Mass occurrence is a concrete date/time that users book. An override changes selected occurrences and must not alter the entire template unless the operator explicitly chooses 'change recurring schedule'.

Seed only the user-specified standard rules: Mon–Fri 06:00/18:00, Sat 06:00, Sun 06:00/08:00/10:00/18:00 in Africa/Lagos. Store calendar local date/time with timezone; use UTC instants for job execution and timestamp comparisons. Be consistent across database, emails, calendar and display.

Occurrence generator is idempotent within a configurable booking horizon. Changes cannot regenerate duplicate Masses. Give each occurrence a stable ID and retain linkage to its recurring rule. Include added special Masses as well as moved/cancelled occurrences. Past completed occurrences are not regenerated or silently changed.

Override editor: one date, selected dates, or inclusive range + weekday selection; action change-time/add/cancel. Preview original and effective times, affected bookings and conflicts. A change to an already-booked Mass requires an explicit reviewed operation, audit event and notification job. Keep the same occurrence ID when moving a Mass so intentions remain attached. Do not silently move an intention to another Mass when its occurrence is cancelled. Batch changes are atomic or report per-item failure precisely.

## Booking journey
1. Preserve a draft while the user signs in/registers. Display offering policy and configured intention types; don't invent sacramental fees or mandatory offerings.
2. Capture intention type, authorized wording, optional private details, contact identity and publication preference. Distinguish public wording from internal pastoral notes.
3. Choose single Mass or multi-occurrence booking. For a range, user picks start/end (inclusive), weekdays and actual time(s). Example: Mondays 06:00 from 12–26 October 2026 normally yields three selections: 12, 19 and 26 October. If 19 October is moved to 07:00, surface the exception and require explicit inclusion/exclusion. A cancellation is excluded and explained. A range does not mean every day unless selected.
4. Query actual bookable occurrences within horizon and cutoff. Show date, day, effective time, exception and availability for every selection. Preview occurrence count and offering subtotal before submission. No hidden additional Masses.
5. Calculate from server-side configured offering rules: per occurrence/type, fixed batch, voluntary amount or no payment. Rules may differ by type but must be explicit; save pricing snapshot and currency. Validate selection again on submission.
6. Review intention, dates, number of Masses, amount and payment method. Intentions and payment allocations get stable references so retries do not duplicate submissions.
7. Card: create pending records and payment attempt; redirect/embedded provider checkout. Verified server callback/webhook changes financial status. Booking confirms only when payment and booking rules are satisfied; explicitly show catechist approval if required.
8. Transfer: show configured bank details and unique reference; capture transfer date/reference/amount where applicable plus private evidence. Submit as awaiting verification. Reviewer sees amount, bank evidence and booking details, verifies actual receipt outside the image alone, approves or rejects with reason. Re-submission retains history.
9. Direct catechist payment: catechist records payer, received amount/date, payment source, intention, selected Masses and receipt reference. Public users cannot self-confirm cash. Staff can link the booking to a verified account later; no duplicate account creation just to record a walk-in.
10. Result page and account show booking status separately from payment status, actual dates, receipt if verified, and contact route. If webhook is delayed, show pending verification rather than a false failure/success.

## State and concurrency rules
Booking item states: draft, awaiting_payment, awaiting_review, confirmed, completed, cancellation_requested, cancelled. Track payment status separately; failed/expired attempts do not erase the intention record. Record rejection reasons as review history; let rejected transfer submissions be corrected without mutating verified money.

Capacity: some Masses accept many intentions. Do not model a Mass as a single appointment slot. Configure optional intention capacity and cutoff; unlimited capacity is supported. Any finite hold is time-limited and allocation must lock/recheck capacity server-side. Multi-occurrence submission is all-or-nothing by default; if an item became unavailable, return the revised list for explicit review instead of charging a different total. Cleanup expired payment holds, allow abandoned draft recovery, and handle late payment after hold expiration as an exception requiring reconciliation/refund or new booking approval.

Once money is verified, cancellation, rejection or rescheduling never deletes payment records. Refunds use linked adjustments and actual provider/refund status. A moved confirmed occurrence notifies affected users once with original and new time. Completion labels follow explicit staff action or configured rule; payment alone is not proof a Mass took place.

## Catechist dashboard
- Today view by actual effective Mass time: confirmed intentions, internal pending list and cancellation notices, public-safe print sheet distinct from private staff view.
- Upcoming bookings with date/weekday/time/status/type filters; range preview and batch reference.
- Transfer queue with private evidence and reasoned approve/reject actions for users with payment verification authority.
- Manual/direct booking entry with received-payment details and traceable collector.
- Calendar and recurring-rule editor, date override preview, affected-booking count, notification result.
- Catechist office-hours editor if authorized; office hours are not Mass schedule rules.
- Export/print permissions restricted; log sensitive exports. Assistant catechists have only explicitly assigned privileges.

## Appointments
Services/providers have separate hours, appointment duration, buffers, closed dates and approval mode. General office opening hours do not imply priest availability. Create concrete provider slots or enforce overlaps transactionally. Double-submit and concurrent users cannot claim the same slot. Pending reservations expire according to policy. Rescheduling releases the original only after the replacement is secured; cancellation history is retained.

Collect minimal reason and private contact details, enforce ownership and restrict staff access. Confirmation/cancellation messages disclose no unnecessary sensitive pastoral details. Public calendar exposes only availability, never names or reasons.
