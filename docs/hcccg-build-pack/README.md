# Holy Cross Catholic Church, Gwarinpa — Build Pack
Version 1.0 • 7 October 2026 • VS Code / Claude / Codex • Existing EzehStarter project

This is a complete implementation handoff: specifications, route and page briefs, workflows, conceptual data model, permissions, acceptance checks, phased prompts and an offline wireframe browser. It is not a completed backend or a copy of the previously approved mockup images.

## Start in VS Code
1. Extract this folder. Copy it to `docs/hcccg-build-pack/` inside your existing EzehStarter repository. Keep the existing app.
2. Put the approved homepage and Mass & Liturgy mockups in the project's `ui/` or `../ui/`. The approved images were not attached to this handoff. `references/ASSETS-TO-SUPPLY.md` explains what to add. Do not replace them with the included structural wireframes.
3. Open the **existing repository root** in VS Code. Start Claude or Codex there. Paste the entire relevant file from `prompts/CLAUDE-START.md` or `prompts/CODEX-START.md`.
4. The first pass audits the kit and records an implementation plan. Then implement phases in `docs/09-IMPLEMENTATION-PLAN.md`, one at a time. Use `prompts/PHASE-PROMPT.md` for subsequent phases.
5. View `design/page-wireframes.html` in a browser to inspect the full page inventory, section order and interaction requirements. It works offline; it is a planning aid, not production UI.

## Read order
- `docs/00-SOURCE-OF-TRUTH.md`: confirmed requirements, proposals and unresolved parish settings.
- `docs/01-DESIGN-SYSTEM.md`: visual continuity, mobile and content rules.
- `docs/02-PUBLIC-PAGES.md`: public page specification and URL coverage.
- `docs/03-MASS-AND-APPOINTMENTS.md`: recurring Masses, date overrides, intentions, multiweek booking and office appointments.
- `docs/04-FINANCE-AND-HARVEST.md`: one payment ledger, receipts, transfer approval and annual harvest.
- `docs/05-ROLES-AND-DASHBOARDS.md`: scoped permissions and dashboard views.
- `docs/06-DATA-MODEL.md`: entities, constraints and relationships.
- `docs/07-INTEGRATION-AND-SECURITY.md`: reuse of kit, payment and media boundaries.
- `docs/08-ACCEPTANCE-CHECKS.md`: observable completion tests.
- `docs/09-IMPLEMENTATION-PLAN.md`: ordered build phases and exit criteria.
- `docs/10-ADMIN-CONTENT-AND-LAUNCH.md`: editors, settings and launch checklist.

## Scope and cautions
This pack is exclusively for the Catholic church project. Do not import skincare, training, commerce, Telegram cohorts or unrelated project requirements. Finance here records parish receipts and adjustments; expenses, payroll and full accounting are a future scope decision.

Parish schedules below are user-specified defaults. Offering amounts, address, contacts, clergy, bank details, harvest theme and historical facts are unconfirmed. They must remain editable, unpublished or clearly marked as demonstration content until supplied. Never claim a payment gateway, email sender or private storage integration works when it is only mocked.

No credentials or parishioner data are included. Public reference assets and quotations must be authorized for use. Deployment is a separate step after implementation and verification.
