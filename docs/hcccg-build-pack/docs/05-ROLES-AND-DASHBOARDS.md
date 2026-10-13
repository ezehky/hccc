# Roles, permissions and dashboards

Roles are assignments of explicit server-side permissions, not just navigation labels. Reuse the kit's role system. A person may hold multiple roles, and a society role must have a specific active society assignment. No user-selected profile field grants staff access.

| Capability | Parishioner | Catechist/assistant | Priest/office | Media/announcements | Society President/Secretary | Admin/finance permission |
|---|---|---|---|---|---|---|
| Own bookings/payments/receipts/profile | Own only | Own only | Own only | Own only | Own only | Own plus explicitly authorized support access |
| Today's intentions and booking entry | No | Assigned parish/service scope | Only if granted pastoral access | No | No | Authorized |
| Change recurring Mass rules/dated overrides | No | Explicit schedule permission | If granted | No | No | Authorized |
| Verify transfers / edit financial attribution | No | Only with finance permission | Only with finance permission | No | No | Explicit verifier/finance permissions |
| Financial reports/exports/reversals | No | Separate permission | Separate permission | No | No | Separate reporting/export/adjustment permissions |
| Office/provider appointments | Own | Assigned catechist service if configured | Assigned provider/service | No | No | Authorized office management |
| Submit society announcements | No | If separately assigned | If granted | Yes, authorized content scope | Assigned society only | Yes |
| Approve/publicize announcements | No | No unless assigned | If granted | Explicit approval permission | No by default | Yes |
| Add/update society members | No | No unless assigned | No unless assigned | No | Assigned society only | Authorized membership management |
| Manage public media and articles | No | No unless assigned | If granted | Yes within permitted library scope | Attach permitted media to assigned society drafts | Yes |
| Manage harvest programme/committee | No | If assigned | If assigned | Content-only if assigned | Submit assigned activity content | Yes, separate content/finance privileges |
| Publish banns | No | Explicit permission only | Explicit permission only | Explicit permission only | No | Explicit banns publisher |
| Manage users/roles/settings | No | No | No unless assigned | No | No | Explicit administrative privilege |

## Parishioner
Dashboard prioritizes upcoming Mass bookings, pending payment verification, appointments and receipts. Lists show own records only; totals represent the user's history, never parish revenue. Profile includes contact preferences and optional society/zone affiliation. Permissions do not change when affiliation changes.

## Catechist
Today/tomorrow intentions grouped by effective Mass time; upcoming calendar, manual entry, bank-evidence queue if authorized, recurring schedule and dated exceptions, office-hour settings and notification failures. Show confirmed/pending/rejected clearly. Print sheet excludes private contact/payment/evidence/internal notes. Assistant roles can be read-only, entry-only or queue-only depending on explicit assignment.

## Parish Priest / office staff
Assigned appointments, provider availability, appointment request review, upcoming pastoral obligations and intentionally authorized intention access. Private appointment reasons use least access needed. This is not automatically a full financial or role-management dashboard.

## President / Secretary
Active society context selector where more than one assignment exists, own-society members, executives where authorized, meeting details, drafts and approved announcements, activities and permitted gallery references. Both can add members as requested; audit creator and edits. Duplicate member identity checks and controlled linking; cannot edit roles or view another society roster via guessed IDs. Executive changes require admin approval by default unless delegated explicitly. Membership data stays private.

Announcement workflow: draft → submitted → in_review → approved → published (immediate or scheduled), or rejected with reason. Editing published material creates a revision for approval while retaining the published version; do not let a society officer replace live approved wording directly. Reviewer identity/reason/date retained. Media replacement and attachments also require visibility/approval checks.

## Media / announcement staff
Queues, review comparison, publish windows, urgent/pinned notice settings, news, events, reflections and permitted library assets. Finance evidence is not public media. No automatic access to intention details, society membership rosters or payment dashboards.

## Admin / finance-authorized staff
Operational dashboard: today schedules, pending review counts, appointment exceptions, payment reconciliation and receipt failures. Finance screens: unified ledger, payment detail, evidence verification, manual posting, allocation/levy assessment, gross/refund/net reports, adjustments and export controls. Content screens: annual harvest, committees, programmes, history, clergy, sacraments/banns, projects, society catalogs, contacts and hours. User administration and permissions need independent authorization.

Use audit records for privilege changes, account linking, manual payments, verification, adjustments, schedule changes, sensitive exports and publication. No audit log editing by ordinary staff. All mutation actions enforce policy on the server; hiding a button is not sufficient.
