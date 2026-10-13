# Ordered build plan

Work in the existing repository. Complete and verify one coherent phase before advancing; a single enormous 'build everything' prompt hides failures and makes review harder. The master scope remains this entire pack.

| Phase | Implement | Exit criterion |
|---|---|---|
| 0: audit | Inspect kit, existing instructions, references, auth/media/payment helpers, tests and configuration; map modules | REPO_AUDIT.md + IMPLEMENTATION_STATUS.md + proposed schema/module map, actual commands and gaps |
| 1: foundations | Shared public/staff shells, tokens from approved design, navigation, permission scaffolding, parish settings, private files, content publication rules | Responsive shell, roles enforced, missing references explicit, no invented production facts |
| 2: Mass schedule and booking | Recurring rules, occurrences/overrides, offering policy, batch/single booking, range preview, catechist today/manual forms | Schedule/range/capacity tests pass; simulated payment states identified as simulated |
| 3: unified finance | Payment domain/allocations, gateway adapter in sandbox, evidence/reviews, manual posting, receipts, reconciliation, refunds/adjustments and reports | Idempotency/amount/privacy tests pass; all booking payment paths use canonical ledger |
| 4: annual harvest and giving | Years/committees/programme, society/zone attribution, levy assessments/application, projects/causes, giving pages | Dynamic year/archive, verified totals and levy tests pass; no duplicate ledger |
| 5: society/content workflows | Society profiles/members, scoped dashboards, announcement review/revisions, events/calendar, news/gallery/reflections | Cross-society/publish/privacy tests pass; kit media reused |
| 6: offices and parish information | Provider availability/appointments, office pages, history/clergy, sacrament pages, banns, contact/FAQ/search/policies | No double booking or private data leaks; editorial publication controls complete |
| 7: account and finish | Account history/receipts/notifications, auth polish, homepage live queries, responsive/accessibility QA | Route coverage complete, honest empty/error states, reference comparison recorded |
| 8: launch readiness | Full integration checks, queue/scheduler/payment sandbox runbook, admin content/setup, backups/rollback and environment documentation | Acceptance matrix passes; outstanding external config or parish decisions explicitly listed |

Dependency rule: phases 2 and 3 overlap in domain planning; do not create an interim second ledger. Establish the payment/booking interfaces during phase 2, then complete real verification in phase 3. Until then, keep payment actions disabled or unmistakably local mocks. No live financial collection before the ledger and gateway verification are complete.

Each phase report: changed behavior, schema/config changes, commands/tests and results, screenshots if appropriate, unresolved decisions, next phase. Update status checkboxes and record exact routes done. Avoid deleting/replacing other kit functionality to accelerate a phase.

## Status file template
```
# Implementation status
Current phase:
Repository/stack audit:
Approved design references found:
Completed modules/routes:
Acceptance checks passed:
Commands and results:
External integrations: disabled / mocked / sandbox verified / live verified
Unconfirmed parish settings:
Remaining scope:
Known defects and production blockers:
Next concrete action:
```

Do not ask for permission after every routine reversible step. Proceed through authorized local work; isolate unknown live settings. Do not deploy, activate live collection or send messages as a side effect of a phase prompt.
