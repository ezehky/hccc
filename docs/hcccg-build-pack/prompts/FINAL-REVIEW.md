# Final review prompt
Review the Catholic parish system against every document in `docs/hcccg-build-pack/` and the approved references in ui/ or ../ui/. Audit actual code, routes, schema, server authorization, UI states, financial queries and external integration configuration. Do not rely on previous claims of completion.

Check page coverage, all three Mass-payment paths, range occurrence counts, date overrides with existing intentions, card event idempotency and amount/currency verification, private evidence/receipts, refund/net reporting, manual/provider reconciliation, annual harvest archive and levy balances, society scope and announcement revisions, appointment concurrency and public/private content boundaries.

Run meaningful tests and production build using the repo's real commands. Fix authorized local defects, record any unverified service or missing reference clearly, and update IMPLEMENTATION_STATUS.md. Report ready versus blocked scope precisely, including any draft parish facts/policies and required deployment setup. Do not deploy or activate live payment/message sending as a side effect of this review.
