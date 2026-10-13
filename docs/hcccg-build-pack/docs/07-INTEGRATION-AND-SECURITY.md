# Starter-kit integration and operational boundaries

## Audit before coding
Read the project's existing AGENTS.md/CLAUDE.md and developer documentation. Inspect framework/package versions, package locks, directory conventions, routing, auth, role policies, models/migrations, public/staff components, queue/scheduler/storage/mail configuration, payment helpers and test commands. Inspect the existing media library and supported YouTube flow. Do not assume a specific Laravel/Livewire version, invent EzehStarter APIs or replace the stack with Next.js/WordPress.

Output an audit mapping each requested module to existing kit components and proposed additions. Record exact commands that actually exist. Preserve unrelated features and existing user/role records. Migrations should be additive and reversible where practical; do not run destructive resets on a real database. Test in isolated local/test database. Do not overwrite existing AGENTS.md or CLAUDE.md; reference this pack or merge scoped guidance carefully.

## Media reuse
Gallery, events, projects, harvest activities, societies and articles reference existing public media entries and album relationships. Preserve kit upload metadata, ordering, captions and access control. Authorized YouTube URL/ID should use the existing validator/embed component. Allow only approved HTTPS provider hosts; disallow arbitrary iframe HTML, script URLs and server fetches of user-provided URLs. Upload visibility must be explicit.

Payment evidence, pastoral attachments and receipts are private documents. They must never enter a publicly accessible album or CDN bucket because the media library is convenient. Use private kit collections if supported; otherwise add a separate private-document abstraction with authorized access. File extension/MIME/content validation, size limits, randomized storage names and safe image/PDF handling apply. Deny HTML/SVG/script/executable evidence. Serve downloads with safe content headers and log sensitive staff access as policy requires.

## Payments and jobs
Prefer existing supported provider integration; otherwise design an adapter so sandbox/live config and verification can change without altering finance domain logic. Consult current primary provider documentation when implementing actual signatures/APIs; this pack deliberately does not prescribe outdated endpoints.

No secrets in checked-in examples, public settings, output screenshots or logs. Use environment variables/secure configuration. Preserve raw provider evidence only under appropriate retention/redaction; do not log card data. Webhook auth, unique event processing and amount/currency checks are mandatory.

Scheduled occurrence generation, temporary hold expiry, daily summaries, publication windows, notification delivery and reconciliation use existing scheduler/queues. Jobs are retry-safe, bounded and observable. Document how to run scheduler and worker in local and production environments after auditing the stack. If unavailable, display accurate pending states and do not falsely report delivery success.

## Access and content safety
Server authorizes every list, detail, create/update/delete, upload, download and export. CSRF/session protection, input validation, rate limits and safe escaping use framework features. Avoid indirect object reference leaks through guessed payment, booking, member and appointment IDs. Search and feeds apply publication filters too. Sanitize rich text according to existing kit renderer; never render user announcement HTML unsafely.

Staff accounts use kit verification and stronger authentication options where supported. Role/scope grants require administrator permission and audit. Hide private contact and internal notes from public serializers, calendar exports, printable public sheets, receipts and notifications.

## Privacy/content policies
Provide editable draft policies and an explicit approval/publication step. Do not claim automatic legal compliance or invent retention deadlines. Keep consent preferences and third-party embed handling compatible with the existing platform. No public debtor lists, raw evidence, member rosters or sensitive appointment reasons. Uploaded parish photos/banns require authorized publication practices.

## Deployment handoff
Produce setup/migration/rollback notes, required environment-variable names without values, configured storage disks, queue/scheduler commands, backup/restore approach, gateway sandbox checklist and deployment blockers. Deploy only when separately requested or already explicitly authorized. Local build completion is not permission to activate live collection, mass email or production migrations.
