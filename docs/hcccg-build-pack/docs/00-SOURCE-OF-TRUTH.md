# Source of truth and decision register

## Confirmed scope
- Parish: Holy Cross Catholic Church, Gwarinpa, Abuja, referenced by the user as HCCCG Abuja. Provided reference: https://www.instagram.com/hcccg_abuja/?hl=en . This profile has not been fetched or verified for this package; do not infer contacts, address or personnel from memory.
- Extend the user's existing EzehStarter project. Its existing media library already supports gallery and YouTube links. Discover the actual kit before choosing architecture or adding dependencies.
- Preserve the approved Catholic homepage direction and Mass & Liturgy design. Exact reference images and design tokens are unavailable in this turn; an asset handoff is required for visual parity.
- Public modules: parish background/history, leadership, Mass & Liturgy, Mass intentions, sacraments, marriage banns, parish life, announcements, activities/calendar, societies/apostolates, harvest/bazaar, support/projects/donations, catechist office, parish office/appointments, news/media, accounts and utility pages.
- Standard Mass schedule: Monday–Friday 06:00 and 18:00; Saturday 06:00; Sunday 06:00, 08:00, 10:00 and 18:00. Catechist can alter a date or selected days/period without unintentionally changing the permanent recurring schedule.
- Mass payments: pay catechist directly (catechist enters the booking), bank transfer with intention form and attached evidence (approved/rejected), or card online. Show today's intentions to the catechist; handle bookings for date ranges/weekly Masses with calculated occurrence counts.
- Show office hours; distinguish priest availability from general parish-office hours.
- Society President and Secretary have accounts and dashboards, can add members and submit announcements; admin or announcement/media role approves announcements before publication.
- Harvest is an annual dynamic programme from committee appointments to the final harvest day; each Sunday can have its own activity. Capture society and zone with levy payments. Activities can have a gallery and YouTube link using the kit media library.
- One financial record covers site/card payments, transfers and payments manually added by authorized staff, including tithes, project/cause donations, free-will donations and harvest levies. Receipts can be generated for verified payments across those sources.

## Implementation proposals, not historical facts
These defaults make the system buildable; keep policy fields configurable and document deviations.
- Primary navigation: Home, About, Parish Life, Sacraments, Mass & Liturgy, Societies, News, Support Us, Contact; Book a Mass is the emphasized action. Harvest nests under Parish Life and Support Us rather than adding another full header item.
- Nigeria deployment defaults: Africa/Lagos timezone, NGN display; store currency on every transaction and money in integer minor units. Do not aggregate different currencies.
- A finance permission set separate from media and society roles; admin may assign finance permissions without introducing an unnecessary new user type.
- Verified payment and booking approval are separate states. A successful card transaction cannot silently override catechist policies or a cancelled Mass.
- Default booking mode: authenticated user, including registration/sign-in with preserved draft. Guest booking is a future configurable option requiring ownership verification before records can be viewed.
- One society levy obligation and optional personal contribution attribution may coexist; policy must define who owes the levy before enabling balances.
- History and leadership use structured records with publication control. Content roles, approval logs and audit events reuse kit facilities where possible.
- Use UI examples only in local/demo mode; production starts with no invented clergy, phone numbers or project totals.

## Decisions to record before production
| Item | Build behavior until confirmed |
|---|---|
| Real logo, approved mockups, photographs and palette | Structural wireframes; isolate adjustable tokens; no invented parish seal |
| Clergy, address, office/contact details | Empty content states; do not publish fabricated details |
| Offering rules and fees | Admin configuration; no hard-coded ₦5,000 or fabricated policy |
| Intention types and publication privacy | Configurable catalog; private contact details; consent-aware public text |
| Mass capacity and booking cutoff | Configurable; no assumption that one intention consumes the whole Mass |
| Meaning of weekly Mass booking | Explicit weekday/time selection plus inclusive range preview; never infer seven Masses per week |
| Multiple intentions per person/payment | Batch model supports it; itemized calculation and clear confirmation |
| Card provider, webhook credentials, live accounts | Adapter in sandbox/disabled mode; block live collection until configured |
| Bank beneficiary and transfer verification rules | Transfer option hidden until verified settings exist |
| Catechist cash authority and verification | Authorized manual entry with received date, collector and reference; audited |
| Levy assessed against member, household, society or zone | Configurable obligation subject; disable 'outstanding' totals until assessed |
| Sacrament requirements, confession times and sick-call process | Editable pages; no guessed requirements or emergency guarantees |
| Official readings/saints provider and usage rights | Curated links/editorial content; optional approved adapter, no invented daily content |
| Refund/cancellation/reschedule policy | Record decisions and adjustments; no automatic refunds without provider/policy support |
| Public banns fields, authorization and retention | Draft until approved policy; no public addresses, phone numbers or identity documents |
| Notifications and retention periods | Configure approved channel and policy; no invented legal claims |

Unknowns should not halt repository audit or local development. Use explicit feature flags and safe empty states; block only the affected live action. Maintain `IMPLEMENTATION_STATUS.md` with pending decisions, mocks and blockers.
