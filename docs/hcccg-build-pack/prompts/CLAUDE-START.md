# Paste this complete prompt into Claude in VS Code

You are working in my existing EzehStarter repository in VS Code. Build the Holy Cross Catholic Church, Gwarinpa, Abuja system described in `docs/hcccg-build-pack/`. This is exclusively the Catholic church Site project.

Read the repository's existing instructions first. Then read README.md and docs/00-SOURCE-OF-TRUTH.md through docs/10-ADMIN-CONTENT-AND-LAUNCH.md in the pack. Inspect `design/page-inventory.json` and `design/page-wireframes.html`. Inspect approved references in `ui/` or `../ui/`; those approved designs control final visual styling. If they are missing, record visual parity as unverified, isolate provisional tokens and continue authorized work without inventing assets.

The repo already exists. Audit the actual framework, versions, auth, role permissions, models, media library/YouTube support, payment code, queues, storage, components and test tooling before deciding implementation. Reuse the kit. Do not create a replacement app, change stacks, rewrite unrelated features or assume EzehStarter APIs. Do not overwrite existing AGENTS.md or CLAUDE.md.

Start phase 0 and create REPO_AUDIT.md and IMPLEMENTATION_STATUS.md in the project documentation. Record module-to-existing-code mapping, required additions, available commands, unconfirmed settings, and phased plan. Then proceed with local implementation in dependency order, keeping progress resumable. If this session cannot complete all phases, finish the current coherent phase, record precise remaining scope and next action; do not claim the system is finished.

Non-negotiable behavior:
- User-specified Mass template: weekdays 06:00/18:00, Saturday 06:00, Sunday 06:00/08:00/10:00/18:00. Africa/Lagos display. Concrete occurrences with stable IDs, date/range overrides, capacity/cutoff policy and preserved intention links.
- Single and multiweek Mass booking show actual selected occurrences, count and configurable server-side offering totals. No hard-coded offering amount. Card, transfer with private evidence and review, and catechist-entered direct payments.
- Separate booking state from financial state. Browser redirects or screenshots do not prove payment. One payment ledger across Mass, harvest, tithes, projects/causes/free-will and manually entered receipts. Attempts, allocations, receipts, refunds and audit history must be idempotent and consistent.
- Receipts only for verified funds, with private authorized access. Evidence and pastoral files never enter a public gallery. Duplicate callbacks and manual/provider reconciliation cannot double-count money.
- Society President/Secretary have scoped accounts and can add members and submit announcements. Admin/media approval before public publication, including revisions. No cross-society access or public member roster.
- Harvest annual programme from committee stage to final day; Sunday activities, society/zone levy attribution, galleries/YouTube via existing media, archive and configurable obligation subject. No guessed balances or public debtor lists.
- General office hours and priest availability are separate. Appointment concurrency enforced. Public calendar excludes private appointments and unapproved intentions/content.
- All public pages and role dashboards in the pack have honest responsive loading/empty/error states and server-side authorization. Approved Catholic design is consistent across pages.
- Financial settings, contacts, clergy, bank details, historical facts, policies and media must not be invented or published from fictional demo data. Use configurable settings and block only unconfigured live actions.

Consult current official framework/provider documentation when implementing version-dependent integrations. Use isolated local/test database and meaningful tests from docs/08-ACCEPTANCE-CHECKS.md. No destructive resets, production migrations, deployment, live payment activation or external message sending as an incidental action. Never commit secrets.

For each phase, update status with actual changed behavior, migrations/config, test commands/results, page coverage, reference comparison and unresolved production dependencies. Describe integrations as disabled, mocked, sandbox verified or live verified accurately. Build real functionality, not a collection of static pages masquerading as completed workflows.
