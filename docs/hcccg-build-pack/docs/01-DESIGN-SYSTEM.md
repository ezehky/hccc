# Design continuity

## Authority
Approved homepage and Mass & Liturgy reference images control the visual direction. Inspect `ui/`, `../ui/` and existing design assets before editing components. Extract actual colors, fonts, radii, photography treatment and spacing into tokens. If references are absent, implement flexible components with provisional tokens and mark visual parity unverified. Do not claim that these wireframes reproduce the approved design.

## Character and layout
Contemporary Catholic parish: calm, welcoming, dignified and readable. The church and parish community are the visual identity. Avoid unrelated health/wellness templates, decorative dashboard widgets on public pages, fake seals, stock commerce layouts and fabricated testimonials.

Use one public shell: logo/wordmark, hierarchical navigation, Book a Mass CTA, account link, breadcrumb on inner pages, content area and structured footer. Nine navigation labels need grouped dropdowns and a compact mobile drawer, not one overflowing horizontal row. Footer includes address, contacts, office hours, schedule link, socials, archdiocesan links, policies and accessibility contact when supplied.

The starter kit's staff shell can differ in density while sharing tokens. No separate visual identity per module. Each page has one primary action and a short explanation of what happens next.

## Reusable components
PublicHeader, MobileNavigation, PublicFooter, Breadcrumbs, PageIntro, PhotoHero, SectionHeading, NoticeBanner, EventCard, NewsCard, ProjectCard, SocietyCard, MassSchedule, DateOverrideNotice, OfficeHours, CalendarFilter, GalleryBlock, YouTubeEmbed, Stepper, MoneySummary, FileEvidenceField, StatusBadge, EmptyState, InlineError, ConfirmDialog and ReceiptPreview.

Adapt names to actual kit conventions rather than duplicating existing equivalents. Data collections need loading, empty, error and populated states. Transaction screens also need submission, pending approval, failed payment, retry and confirmed states.

## Responsive and accessible behavior
- Check phone 360–390px, tablet 768px and desktop 1280–1440px. No horizontal overflow from navigation, calendar, tables or amount summaries.
- Use semantic headings, visible keyboard focus, labeled inputs, usable touch targets, screen-reader announcements for async errors and status changes. Pair status color with text.
- Prefer accessible tables for dense staff financial records with a mobile card alternative; calendar must have a list view.
- Respect reduced motion. No autoplay audio. Use concise image alt text; galleries and embeds need titles/captions and keyboard access.
- Inputs preserve values after errors; the user can navigate backward through a booking without losing a draft. Payment success pages must not rely solely on a redirect for truth.
- Dynamic announcements should be easy to edit; public pages show published content only. Do not render empty optional sections as giant gaps.

## Transaction copy
Keep status precise: 'Transfer submitted — awaiting verification', 'Payment verified', 'Mass booking confirmed', 'Transfer rejected — see reason', 'Payment failed — try again'. Avoid saying 'Booked' when only a payment attempt exists. Public direct-payment guidance: 'Paid at the catechist office? Your booking is entered by the catechist. Sign in to see it once linked to your account.'

## Wireframe interpretation
`design/page-wireframes.html` is a route-by-route planning browser with section and action briefs. Its neutral palette is intentionally provisional. It has no real booking, payment, authentication or file upload implementation. Use it to check information hierarchy before applying the approved references.
