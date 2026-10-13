# Unified finance and dynamic harvest

## One parish payment ledger
Do not build separate ledgers for Mass, harvest, projects and tithes. Every financial receipt has a single canonical payment record. It may have one or more allocations linking its purpose to an intention batch, harvest obligation, project or cause. Use separate attempts for failed/retried card transactions, evidence submissions for transfers and adjustments for refunds/corrections. A receipt is a rendering of verified records, not a second transaction.

Required fields: stable internal ID, human reference, payer/account or verified walk-in identity, amount in integer minor units, currency, category/allocations, received date, submitted date, source, status, collector/creator, verifier/date, bank/provider/external reference where applicable, evidence references, audit history. Optional anonymous-public-display flag never removes internal traceability. Private financial records do not become public donor lists.

Separate origin (site/admin/import if later authorized) from method (card/bank_transfer/cash/other_configured) and verification state. A manual entry might describe a transfer already received; 'manual' is not itself a payment method. Avoid both a manual entry and later webhook recording the same money: duplicate checks and reconciliation must connect them rather than double count them.

Suggested canonical payment statuses: pending, verified, rejected, failed, expired, partially_refunded, refunded, voided. Valid transitions need actor and reason. Failed attempts should live on attempts, not force a verified canonical payment back to failed. A post-verification refund/void/correction preserves original data via reversal or linked adjustment; do not hard-delete verified records.

## Card integration
Server creates provider attempt from authoritative total, currency and stable reference. Verify signature using current official provider documentation at implementation time. Independently verify transaction/reference/amount/currency and metadata ownership before posting. Persist external event ID/idempotency key. Duplicate callbacks, delayed callbacks and out-of-order events must not create additional payment/receipt/booking.

Successful payment and financial posting should commit atomically with relevant local state; enqueue notification/receipt generation after commit. Use retry-safe jobs and an exception queue when local state cannot match provider settlement. Card refund intent is not a settled refund until provider confirms. Never expose secret keys in front-end code or logs.

## Transfer and manual workflows
Transfer evidence is private and reviewed against actual bank receipt. It is not proof merely because an image exists. Reviewer sees account/reference, payer, submitted versus expected amount, allocations and previous attempts. Approval/rejection requires permission and an audit record. Underpayments, overpayments and duplicate references require reconciliation; do not silently approve incorrect amounts or assign surplus to free-will donations.

Manual payment form selects actual method, payer, received date, amount/currency, purpose and reference; record collector and verifier. Parish policy controls whether authorized collectors self-verify cash or need another staff review. Never bulk mark all manual entries verified without a deliberate configured policy. Allow walk-in records without making fake accounts; account linking is a separate audited ownership action.

## Receipts and reports
Issue a unique paid receipt only for verified funds, including authorized cash/manual receipts. Rejected/pending transfers receive a submission acknowledgement. Receipt fields: parish approved identity, unique receipt number, payment reference, received/issued dates, payer-display policy, amount/currency, method, itemized purposes, issuer, verification status. Never include evidence URLs, full bank details, card PAN, private intention notes or unnecessary IDs.

Generate PDF/print view using the existing kit approach. Immutable issued snapshot; later refund/correction creates linked adjustment notice and status rather than altering history invisibly. Owner-scoped download, authorized staff access and signed temporary private file links if used. Receipt numbers must not collide under concurrent requests. Receipt generation failure does not make a successful payment fail; retry it and show verified payment with receipt pending.

Staff reports filter received date versus created date explicitly; source/method, category, society, zone, harvest year, project, collector and state. Show verified gross receipts, refunds and net receipts separately. Pending/rejected/failed totals never inflate progress or revenue. Sum allocation amounts without counting the full parent payment repeatedly. Currency totals stay separate. Export only under permission, audit exports and prevent CSV formula injection. Reconciliation queue shows duplicate references, unmatched provider funds, allocation errors, late payments and amount mismatch.

This is receipts/revenue tracking; expenses and general-ledger accounting are not assumed. If the parish requires them, extend scope explicitly.

## Annual harvest structure
HarvestYear: explicit year, theme, intro, cover media, start/final date, stage/status, current flag, publication status, contribution/settlement settings. Do not infer 'current' just from calendar year. Enforce at most one current year.

Committee: title/role, authorized public name/profile, term, optional linked account and ordering. Appointment milestones can precede Sunday activities. Private contact details do not become committee-page content by default.

HarvestActivity: year relation, title, date/time, stage/order, location, description, responsible society/zone, status, approved announcements and media references. Permit multiple activities on a Sunday, committee meetings on weekdays, postponements and new activities. A dated activity can link to a normal event; designate one canonical record to avoid duplicate calendar cards.

Public year page: year/theme/committee, next activity, complete programme, levy/contribution CTA, approved progress, galleries and YouTube videos. Admin can attach existing kit media rather than re-upload per module. Each activity has its own detail page and album references. Closed years stay archived.

## Levy attribution and balances
Store societies and zones as separate catalog entities, with inactive/unknown states. Capture IDs plus name snapshots with financial allocation to preserve historical reporting when names change. A payer's profile affiliation is a default suggestion, not the final attribution; show it for review.

Assessment model must define the obligation subject: member, household, society or zone. Store year, subject, assessed amount, currency, due date and status. If no assessment exists, collect contribution and attribution without claiming an amount is owed. Multiple memberships require explicit selection; never debit every society automatically.

Verified allocated payments reduce the assessed balance; refunds/reversals increase it where appropriate. Partial settlement requires policy support; overpayment handling requires staff resolution. Lock balance/application updates transactionally. One payment may be applied to multiple obligations only if split allocations are explicit and sum to the payment amount. Online and manual payments use the same allocation code.

Do not publish named debtors, individual balances or private payment evidence. Public society/zone totals require admin publication setting and aggregate-only output. Archive keeps committee, programme, media and financial linkage; no deletion to start next year.
