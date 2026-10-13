# Public pages and route briefs

Routes are proposed and may adapt to existing kit conventions. Preserve coverage and behavior, avoid duplicate functionality. All public lists use published records and provide empty/loading/error states. Detail slugs need stable IDs internally, unique indexes, redirects when renamed and public visibility checks.


## Homepage
Group: Home • Proposed route: `/`

Section order:
1. Parish photo hero and welcome
2. Today: effective Mass times, office hours and date notices
3. Quick services: booking, appointment, giving, registration
4. Pinned notices and approved announcements
5. Upcoming activities and calendar link
6. Current harvest and next Sunday activity
7. Latest Mass/homily or reflection
8. Active parish projects
9. Societies preview, news and priest welcome
10. Contact and public footer

Primary action: **Book a Mass**

Behavior: Expose common actions, not administrative workflows. Dates and times use parish timezone. Hide unconfigured fundraising or liturgical modules rather than inventing facts.


## About Holy Cross
Group: About • Proposed route: `/about`

Section order:
1. Parish introduction
2. Verified identity and mission
3. History teaser
4. Leadership teaser
5. Parish life photographs

Primary action: **Explore parish history**

Behavior: Use editorial content and verified records; avoid invented statistics.


## Parish history
Group: About • Proposed route: `/about/history`

Section order:
1. Chronology by year
2. Milestone filters
3. Year/milestone detail and gallery

Primary action: **Browse a year**

Behavior: Each milestone has year/date, title, description, linked clergy and media, publication status. Allow incomplete dates as year-only; do not manufacture dates.


## Current clergy and leadership
Group: About • Proposed route: `/about/clergy`

Section order:
1. Current parish priest welcome
2. Other approved leadership cards
3. Profile, tenure and ministry detail

Primary action: **View profile**

Behavior: A profile includes approved bio, tenure and public contact route. Private contact information stays private.


## Past priests and local ordinaries
Group: About • Proposed route: `/about/leadership-history`

Section order:
1. Past priest tenures
2. Local ordinaries with dates
3. Archived profiles and photographs

Primary action: **View profile**

Behavior: Keep historical offices distinct from current clergy. Tenure metadata belongs in structured records.


## Mass & Liturgy landing
Group: Mass & Liturgy • Proposed route: `/mass-liturgy`

Section order:
1. Intro and Book a Mass CTA
2. Today and weekly Mass schedule
3. Temporary schedule notice
4. Latest Mass/reflection
5. Daily readings and saint links
6. Liturgical calendar teaser

Primary action: **Book a Mass**

Behavior: Content-led page; transactional fields live on the booking page. Confession/adoration only when configured.


## Mass times
Group: Mass & Liturgy • Proposed route: `/mass-liturgy/times`

Section order:
1. Effective today/selected date schedule
2. Standard weekly schedule
3. Upcoming exceptions
4. Confession/adoration if configured
5. Catechist contact

Primary action: **Book a Mass**

Behavior: Clearly distinguish permanent recurring times from dated exceptions. Show cancellation notices and list/calendar views.


## Book a Mass
Group: Mass & Liturgy • Proposed route: `/mass-intentions/book`

Section order:
1. Account or preserved draft sign-in
2. Intention type and privacy
3. Single date or weekly/date-range selector
4. Actual Mass occurrences and preview
5. Offering summary
6. Card or bank transfer; direct-payment guidance
7. Review and submit

Primary action: **Submit booking or continue to payment**

Behavior: Bank evidence is a private upload. Direct catechist payment is staff-entered; a public click cannot claim cash was received. See workflow specification.


## Booking result and detail
Group: Mass & Liturgy • Proposed route: `/account/mass-bookings/{reference}`

Section order:
1. Separate payment and booking status
2. Intention and selected Mass list
3. Transfer/evidence review status
4. Reschedule/cancel request where allowed
5. Receipt or acknowledgement
6. Support/contact

Primary action: **View booking / receipt**

Behavior: Ownership enforced server-side. Pending evidence has an acknowledgement, never a paid receipt. Include card failure and delayed-webhook states.


## Holy Mass and reflections
Group: Mass & Liturgy • Proposed route: `/mass-liturgy/reflections`

Section order:
1. Date/category filters
2. Published Mass, homily or reflection cards
3. Article/video detail
4. Related reflections

Primary action: **Read or watch**

Behavior: Detail route /mass-liturgy/reflections/{slug}. Support authorized YouTube links and kit media; no autoplay.


## Daily readings
Group: Mass & Liturgy • Proposed route: `/mass-liturgy/readings`

Section order:
1. Selected liturgical date
2. Approved readings content or official source link
3. Provider credit and update time
4. Unavailable fallback

Primary action: **View readings**

Behavior: Do not fabricate date-specific texts or silently scrape content. Use approved provider/content rights.


## Saint of the day
Group: Mass & Liturgy • Proposed route: `/mass-liturgy/saints`

Section order:
1. Date and feast/memorial
2. Approved biography and source
3. Related content

Primary action: **Read biography**

Behavior: Show no-content state if unconfigured. Treat liturgical calendar/source configuration separately from event calendar.


## Liturgical calendar
Group: Mass & Liturgy • Proposed route: `/mass-liturgy/calendar`

Section order:
1. Month/list toggle
2. Approved feast or liturgical events
3. Selected-day detail
4. Links to readings and scheduled Masses

Primary action: **Choose a date**

Behavior: Do not infer Mass cancellations or new times from feast labels; actual Mass occurrences control booking.


## Sacraments overview
Group: Sacraments • Proposed route: `/sacraments`

Section order:
1. Sacrament introduction
2. Baptism, Eucharist, Confirmation, Matrimony
3. Reconciliation and Anointing
4. Holy Orders information/referral
5. Office guidance

Primary action: **View requirements**

Behavior: Seven sacraments can be explained; Holy Orders is information/referral, not a local booking flow.


## Sacrament detail template
Group: Sacraments • Proposed route: `/sacraments/{slug}`

Section order:
1. Pastoral explanation
2. Eligibility and approved requirements
3. Preparation/timing
4. Downloads
5. Office contact or appointment CTA

Primary action: **Contact office / request appointment**

Behavior: Approved instructions for baptism, first-holy-communion, confirmation, matrimony, reconciliation, anointing and holy-orders. Sick-call contacts only if verified; do not promise emergency response.


## Marriage banns
Group: Sacraments • Proposed route: `/marriage-banns`

Section order:
1. Approved banns list
2. Publication dates/rounds
3. Individual approved public detail
4. Confidential parish-office contact

Primary action: **Contact parish office**

Behavior: Detail route /marriage-banns/{slug}. Publication is permission-gated and retention controlled; omit home addresses, IDs and private contacts. No public allegations or unmoderated comments.


## Parish Life overview
Group: Parish Life • Proposed route: `/parish-life`

Section order:
1. Announcements
2. Upcoming events
3. Calendar
4. Harvest teaser
5. Gallery and vacancies

Primary action: **Explore activities**

Behavior: Only approved content. Highlight upcoming events rather than duplicate all homepage sections.


## Announcements
Group: Parish Life • Proposed route: `/announcements`

Section order:
1. Pinned/urgent notices
2. Date and society/category filters
3. Announcement cards
4. Detail with attachments

Primary action: **Read notice**

Behavior: Detail route /announcements/{slug}. Only published and within publication window; submitted society drafts never leak.


## Events and activities
Group: Parish Life • Proposed route: `/events`

Section order:
1. Upcoming/past filters
2. Date/location cards
3. Event overview
4. Gallery/video and related harvest/society

Primary action: **View event**

Behavior: Detail route /events/{slug}. Cancelled/postponed states visible. Attendance registration is optional scope, not assumed.


## Parish calendar
Group: Parish Life • Proposed route: `/calendar`

Section order:
1. Month/list view
2. Filter Masses, events and office availability
3. Selected-day summary
4. Detail and booking links

Primary action: **View activity / booking**

Behavior: Separate calendar sources and status; private appointments must not appear on public calendar.


## Vacancies
Group: Parish Life • Proposed route: `/vacancies`

Section order:
1. Open listings
2. Requirements and closing date
3. Approved application instructions

Primary action: **View opportunity**

Behavior: Detail /vacancies/{slug}. Do not invent vacancies. Application upload workflow requires separate authorized requirements; initially contact/link based.


## Societies and apostolates
Group: Societies • Proposed route: `/societies`

Section order:
1. Group directory
2. Search/category filter
3. Group cards
4. Join/contact guidance

Primary action: **View society**

Behavior: Directory exposes approved society information, not membership lists or private phone numbers.


## Society profile
Group: Societies • Proposed route: `/societies/{slug}`

Section order:
1. Identity, mission and approved description
2. Current executives
3. Meeting schedule
4. Approved announcements and activities
5. Gallery/YouTube
6. Contact/join guidance

Primary action: **Contact society**

Behavior: President/Secretary edits are scoped. Membership management happens privately in their dashboards; no public membership roster by default.


## Current Harvest & Bazaar
Group: Harvest • Proposed route: `/harvest`

Section order:
1. Current year/theme and status
2. Committee introduction
3. Next Sunday activity
4. Full Sunday-by-Sunday programme
5. Levy and contribution guidance
6. Approved progress summary
7. Announcements/gallery/videos
8. Previous years

Primary action: **Pay levy / contribute**

Behavior: Current harvest chosen explicitly by admin. Activities begin with committee appointment stage and continue through final day. No arbitrary year hard-coded.


## Harvest programme activity
Group: Harvest • Proposed route: `/harvest/{year}/activities/{slug}`

Section order:
1. Activity date and stage
2. Description/location and responsible group
3. Related announcements
4. Gallery and YouTube link
5. Back to year programme

Primary action: **View programme / contribute**

Behavior: Model stage/order independently from date; permit multiple activities on one Sunday and non-Sunday committee milestones.


## Harvest levy payment
Group: Harvest • Proposed route: `/harvest/{year}/levy`

Section order:
1. Signed-in payer details
2. Society and zone selection
3. Obligation/reference when assessed
4. Amount due or chosen contribution
5. Card/transfer and review

Primary action: **Pay or submit transfer**

Behavior: Capture society/zone snapshots in allocation. Partial payments supported only under configured obligation policy. Do not label unassessed members as debtors.


## Previous harvests
Group: Harvest • Proposed route: `/harvest/archive`

Section order:
1. Year cards
2. Archived themes/programmes
3. Historical galleries and approved results

Primary action: **View harvest year**

Behavior: Year detail /harvest/{year}. Archive retains records. Payment actions disabled for closed years unless admin explicitly permits outstanding settlements.


## Parish projects
Group: Support • Proposed route: `/projects`

Section order:
1. Ongoing/completed/planned filters
2. Project cards and authorized progress
3. Project updates teaser

Primary action: **View project**

Behavior: Planned projects do not automatically accept donations. Progress uses verified funds under explicit gross/net policy.


## Project detail
Group: Support • Proposed route: `/projects/{slug}`

Section order:
1. Overview and status
2. Verified funding target/progress if published
3. Dated updates
4. Gallery/videos
5. Donation call to action

Primary action: **Donate to project**

Behavior: Clear designation; no fake donor counts. Archived/completed project collection requires explicit admin setting.


## Give and donate
Group: Support • Proposed route: `/give`

Section order:
1. Project/cause/free-will/tithe/thanksgiving selector
2. Amount and payer details
3. Society/zone if relevant
4. Card or bank evidence flow
5. Designation review and result

Primary action: **Give / submit transfer**

Behavior: One ledger. Internal intention offering entry is linked from booking, not created as an unrelated donation. Optional split allocation must total exactly to payment amount.


## Catechist office
Group: Offices • Proposed route: `/catechist-office`

Section order:
1. Mass intention guidance
2. Verified office hours
3. Direct-payment explanation
4. Requirements and contact
5. Book a Mass link

Primary action: **Book a Mass**

Behavior: Public informational page. Private queues, evidence and today's intentions belong in staff dashboard.


## Parish office
Group: Offices • Proposed route: `/parish-office`

Section order:
1. Services and requirements
2. General office hours
3. Priest appointment availability summary
4. Contact and location
5. Appointment CTA

Primary action: **Book appointment**

Behavior: Separate priest schedule from reception/office schedule; private appointment details never public.


## Book office appointment
Group: Offices • Proposed route: `/appointments/book`

Section order:
1. Service/provider selection
2. Real availability calendar
3. Date/time and minimal reason
4. Contact details
5. Review and result

Primary action: **Request / confirm appointment**

Behavior: No double bookings; show pending request versus confirmed appointment according to service policy. Proof/documents private if later added.


## News
Group: News & Media • Proposed route: `/news`

Section order:
1. Featured article
2. Category/date filters
3. Published story cards

Primary action: **Read story**

Behavior: Detail /news/{slug}; editor, publication date, article media and related links. Avoid duplicate articles for events.


## Gallery
Group: News & Media • Proposed route: `/gallery`

Section order:
1. Album filters
2. Album cards
3. Accessible album detail/lightbox

Primary action: **View album**

Behavior: Detail /gallery/{slug}; use kit media references. Visibility reviewed before embedding society or event media.


## Videos and livestream
Group: News & Media • Proposed route: `/videos`

Section order:
1. Authorized latest livestream if configured
2. YouTube/video cards
3. Category filters

Primary action: **Watch video**

Behavior: No fake live indicator. Explicit consent behavior for third-party embeds when configured.


## Parishioner dashboard
Group: Account • Proposed route: `/account`

Section order:
1. Upcoming bookings and appointments
2. Payment status summaries
3. Receipts and recent notifications
4. Profile completion

Primary action: **View booking / payment**

Behavior: Private, owner-scoped, server-authorized. No revenue totals or other users' intentions.


## Payments and receipts
Group: Account • Proposed route: `/account/payments`

Section order:
1. Verified and pending transactions
2. Filters by category/status
3. Allocation details
4. Receipt downloads

Primary action: **View receipt**

Behavior: Receipt detail /account/receipts/{reference}; private signed/authorized delivery, audit accessible for staff only.


## Appointments and profile
Group: Account • Proposed route: `/account/appointments`

Section order:
1. Upcoming/past appointments
2. Request/cancellation statuses
3. Profile and notification settings links

Primary action: **Manage appointment**

Behavior: Profile route /account/profile; notifications /account/notifications. Society/zone affiliation editable subject to parish rules; not automatic staff permission.


## Contact
Group: Utilities • Proposed route: `/contact`

Section order:
1. Verified address and directions
2. Office and catechist contacts
3. Hours
4. Accessible contact form if configured

Primary action: **Contact parish**

Behavior: No external mail sent until sender configuration exists; form rate-limited and private. Map is optional and address must be verified.


## FAQ and search
Group: Utilities • Proposed route: `/faq`

Section order:
1. Grouped editable FAQs
2. Links to services
3. Search entry point

Primary action: **Find answer**

Behavior: Search route /search; search only published public content, never private records or evidence.


## Policy and access pages
Group: Utilities • Proposed route: `/privacy`

Section order:
1. Approved policy text and effective date
2. Parish contact for enquiries
3. Related policies

Primary action: **View policy**

Behavior: Also /terms, /cookies, /accessibility; sign-in/register/password reset/email verification and 403/404/500 states reuse kit. Draft legal content is not represented as final approved policy.
