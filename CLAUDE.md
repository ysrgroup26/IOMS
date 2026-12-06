# CLAUDE.md — IOMS Project Knowledge Base

This file is the entry point. Read this first, then follow links below as needed. Don't re-derive
what's already written here by re-scanning the repository — it's slower and more error-prone than
using this document, which is kept current specifically so that isn't necessary.

## What this project is

**IOMS — Industrial Operations Platform** — formerly "Shipyard Management System,"
formerly "SAFETY LOG." An enterprise operations platform for an industrial/HSE-heavy organization:
employee records, PPE (personal protective equipment) lifecycle, KPI tracking and reporting,
project manpower assignment, and an increasingly general-purpose workflow layer (Material Request
today, more modules planned) built on shared, reusable engines rather than per-module one-offs.

Current version: **2.140.0 Beta**. Check `config/ioms.php` (`version`, `stage`, `build`) for the
authoritative current number — this document doesn't restate it elsewhere to avoid it going stale
in two places.

## Language rule (owner decision, 6 Dec 2026)

IOMS is **bilingual on purpose** and stays that way -- do not "fix" it into one language. Field and document
terms keep the English the yard already uses (Permit To Work, Approval Flow, Final Verification, PTW Access,
HSE, Hot Work, Submitted/Active/Closed); a full translation reads strange to the people who use it, and a full
English UI reads like machine translation to the owner.

**Tone: formal, polite and friendly -- the way established corporate apps and websites write.** IOMS is sold to
industrial companies, so it is NOT casual (no "punya", "bisa", "jadi", "minta", "kalau"); it is also not stiff or
machine-sounding. Write like standard product microcopy: address the reader as "Anda", use "Silakan ..." for
instructions, "telah/dapat/memiliki/sehingga/beserta" are fine. Structure: state what happened or what is
needed first, then the reason, then the action (e.g. "Akun Anda belum memiliki PTW Access, sehingga belum dapat
membuat Permit To Work. Silakan hubungi admin IOMS di perusahaan Anda untuk mengaktifkannya."). Avoid
convoluted or translated-sounding phrasing: long multi-clause sentences, "merupakan", "dalam rangka", "hal ini",
"adapun", "memenuhi syarat" where "dapat dipilih" says it, "penyetuju" (use approver). ADR 035's full language
switch remains not started.

## Stack

Laravel 12 (PHP) + Inertia.js + React 18 + Tailwind CSS + MySQL + Sanctum. `barryvdh/laravel-dompdf`
for PDF generation, `maatwebsite/excel` for Excel import/export. `spatie/laravel-permission` was
added in Milestone 2 (Tenancy Foundation) as RBAC infrastructure (roles/permissions exist, are
tenant-scoped, and are editable from Settings) — but no controller has been migrated from the
original `role` column + `isX()/canX()` methods to permission checks yet; that remains the live
authorization path. See `docs/ADR/008-tenancy-foundation.md` for the reasoning and
`docs/ARCHITECTURE.md` § Authorization for the current state.

## Where things actually are

- `app/Models/`, `app/Http/Controllers/` — standard Laravel locations, one file per model/controller.
- `app/Concerns/` — reusable traits models opt into (`HasApprovals`, `HasWorkflow`). This is where
  the "engine" pattern lives on the backend. See `docs/ARCHITECTURE.md`.
- `app/Services/` — stateless service classes (`PdfGeneratorService`, `MasterDataDetector`,
  `ReportTemplateResolver`, `TenantContext`).
- `app/Services/Documents/` — the **Document Platform** (v2.110.0): reading (`FormatDetector`,
  `Extraction/`, `Support/TableLocator`, `DocumentIngestionService`), writing
  (`Export/BrandedWorkbook`, `Export/BrandedWordDocument`), the document registry (`Library/` —
  `DocumentDefinition`, `DocumentRenderer`, `DocumentLibrary`, `Library/Definitions/`), and
  `TabularBridge`, which is how a CSV, Word or PDF table reaches the EXISTING employee importer
  instead of a second one. Read `docs/ADR/053-...` before adding a parser or an export class.
  Eleven documents are registered in `Library/DocumentLibrary::DEFINITIONS` (v2.112.0), one class
  each; adding a register needs no route, controller, export class or Blade view. Per-RECORD
  documents (Permit to Work, HSE Inspection, Incident, Investigation) stay as their own Blade views
  in `resources/views/pdf/` — the library renders registers, not forms.
- `app/Imports/`, `app/Exports/` — Maatwebsite Excel import/export classes. Two importers today:
  `EmployeesImport` (creates people) and `EmployeePpeImport` (v2.120.0 — issues PPE to people who
  already exist, and creates nothing). Both read their upload through
  `app/Http/Controllers/Concerns/ReadsImportedSpreadsheets.php`, which is the one place that
  decides which formats are accepted, when the CSV/Word/PDF bridge is taken, and how a row number
  maps back to the customer's own file. A third importer extends that trait rather than copying it.
- `resources/js/Pages/` — one Inertia page per route, grouped by module folder (`Employees/`,
  `MaterialRequests/`, `Ppe/`, etc.).
- `resources/js/Components/shared/form/` — the IOMS Form Experience System (v2.65.0): `FormSection`,
  `FormField`, `FormActions`, `ErrorSummary`, `SearchableSelect`, plus `lib/useUnsavedChanges`. Every
  new or edited form should use these rather than hand-rolling labels, error markup or action bars.
  See `Pages/Employees/Form.jsx` for the reference implementation.
  `FormDocumentHeader` (v2.72.0) is the top of an **operational** form — document type, reference
  number, state, who is accountable, what happens next. `Pages/PermitsToWork/Form.jsx` is its
  reference implementation. Master-data forms deliberately do **not** get one.
- `resources/js/Components/shared/` — the reusable frontend components every module is expected to
  use rather than reinvent: `StatusBadge`, `ApprovalActions`, `ActivityTimeline`, `ModuleTabNav`,
  `PageHeader`, `EmptyState`, `LoadingState`, `StatCard`, `EmployeeImportDialog`,
  `RecordChain` (v2.73.0 — a record's INC → INV → CAPA lineage, rendered identically from both
  ends), `DetailFields` (`FieldGrid`/`Field`/`DetailSection` — facts set as a record rather than as
  prose), `ChipSelect` and `TagInput` (v2.73.0), `ApprovalStamp`
  (v2.72.0 — the digital approval seal; takes the server-side authorization record, never a boolean,
  and renders nothing without one), `BrandWordmark` (the one place the IOMS logo is referenced —
  `tone` picks the official light/dark lockup per surface), and others.
- `resources/js/lib/useFocusTrap.js`, `resources/js/lib/useMediaQuery.js` — the shell's two behavioural
  primitives (v2.67.0). `useFocusTrap` is what makes an overlay a *dialog* rather than a div on top:
  focus enters, Tab cycles, Escape closes, focus returns to the opener. `useMediaQuery` exists
  because `role` is an attribute, not a style — the sidebar is a landmark above `lg` and a modal
  below it, and no media query in CSS can say so. Reach for these before hand-rolling either.
- `resources/js/lib/workspaces.js` — the workspace navigation registry (Workspace → Item), the
  single source of truth for the top workspace switcher and dynamic sidebar. See
  `docs/ARCHITECTURE.md`'s Navigation Architecture section and
  `docs/ADR/007-workspace-navigation.md`. A route prefix may be declared by **more than one**
  department when the capability genuinely spans them (Man-Hour, Material Request); the department
  you are already in wins the tie.
- `resources/js/lib/navigationMemory.js` — session-scoped navigation memory (v2.71.0): the sidebar's
  scroll offset and the last active department. It exists because all 144 pages wrap their own
  `<AuthenticatedLayout>` and nothing uses Inertia's persistent-layout pattern, so the rail is
  remounted — and reset to the top — on every navigation. See
  `docs/ADR/034-capability-reach-and-navigation-hierarchy.md`.
- `config/ioms.php` — app version/branding/changelog-summary metadata (not Laravel framework config).
- `config/modules.php` — the module toggle registry (Settings → Modules).
- `config/workflow.php` — role-based permission lists for workflow actions (approve/process/
  override). See `docs/ARCHITECTURE.md` § Authorization.
- `docs/ADR/` — Architecture Decision Records for the larger, less-obvious design calls (see below).
- `CHANGELOG.md`, `ROADMAP.md`, `README.md` — existing project docs, not duplicated here. This file
  is about orientation and "how to think about the codebase," not a changelog.

## Start here for product state: the Obsidian knowledge base (`docs/kb/`)

`docs/kb/` is IOMS's long-term memory, and the fastest way for a new session to get oriented. It is
a **map over the documents below, not a copy of them** — it links outward rather than restating, and
adds the layers that live nowhere else: what is implemented, pending, deferred or superseded; a
decision index; a glossary; a unified release index; and an honest record of what was actually run
versus carefully reasoned about.

Open `docs/kb/IOMS Knowledge Base.md` first. Four notes are usually enough to act safely:
`Product Identity and Principles` → `Current State` → `Requirements Register` →
`Working with This Knowledge Base` (which is also how you record what you did when you finish).

The repository root is an Obsidian vault, so every document below is a linkable note. Reasoning:
`docs/ADR/032-obsidian-knowledge-base.md`.

**When you finish a change, update the knowledge in the same session.** A separate cleanup pass does
not happen — `CHANGELOG.md` fell 71 releases behind exactly that way.

## The reference documents, and when to read which

| Document | Read it when you need to know... |
|---|---|
| **CLAUDE.md** (this file) | Where to start, how the pieces fit together at a glance. |
| `docs/kb/` | Current product state, tracked work, decisions, terminology, release history. |
| `docs/ARCHITECTURE.md` | How the reusable engines work (Approval, Workflow, Timeline, Import, PDF, Report Export), the multi-tenant/company-scoping model, and the authorization approach. Read before building anything that might duplicate an existing engine. |
| `docs/ADR/053-a-document-is-a-definition-not-an-export.md` | **Read before adding a document export, a file parser, or a new import format.** A document is described ONCE (columns, rows, who may read it) and rendered as XLSX/DOCX/PDF from that one definition; the registry is code, not config; tenant scoping lives in the definition and nowhere else; and every input format is normalised into a spreadsheet so it reaches the ONE employee importer rather than a second copy of its rules. |
| `docs/runbooks/DUITKU-PRODUCTION-ACTIVATION.md` | **MANDATORY TRIGGER. Open it and work through its §8 checklist before ANY work that activates Duitku Production** (production merchant code or API key, `DUITKU_IS_PRODUCTION=true`, "go live"). Status: **Pending Activation**. Production currently runs Duitku Sandbox on purpose for Duitku's review; do NOT run the cleanup until every trigger condition in §2 holds. Covers retiring Sandbox from production (credentials, endpoint, test flows, Cloudflare Skip rule with production IPs), keeping it isolated on staging, verification and the completion report. |
| `docs/ADR/085-the-invoice-is-issued-under-the-brand-and-a-return-is-never-believed.md` | **Read before touching `InvoiceDocumentService`, the invoice PDF, `ioms.merchant`, `DuitkuGateway`'s payer fields, `RegistrationController::status()` or `PaymentTransaction::expireStale()`.** Supersedes ADR 071 on one point: the customer-facing issuer is the IOMS brand at its published address; `ioms.merchant.legal_name` stays internal and is rendered nowhere (a test pins it). The payer sent to Duitku is the customer, not IOMS. A return from Duitku is never believed: it may trigger one signed `transactionStatus` READ that can only close a failed/cancelled session; "paid" from it shows *confirming* and settles nothing. Checkout is live wherever the four Duitku variables are set; staging sandbox steps in `docs/PAYMENTS-DUITKU.md` §6a. |
| `docs/ADR/084-staging-is-operated-through-one-forced-command.md` | **Read before touching `.github/workflows/staging.yml`, `deploy/tencent/hermes/ioms-staging-*`, `enable-staging-ci.sh` or anything that operates staging.** Staging is operated from GitHub only: a manual workflow (read-only token, pinned host key, `IOMS_STAGING_*` secrets, `claude/*` branches, CI-green commits only) SSHes as `iomsstgci`, whose ONE key is the forced command `ioms-staging-ci` (six verbs, plain words only, refused before sudo); the root-owned `ioms-staging-ops` knows only `/srv/ioms-staging/app` / `iomsstg` / `ioms_staging`, proves it is on staging before any change, backs up, deploys the exact commit, health-checks and rolls back code AND database (the restore empties the DB first). Never reuses `iomsci`, never calls `ioms-ops`, never restarts a shared service. Runbook `docs/runbooks/STAGING-CI.md`; not installed until the owner approves. |
| `docs/ADR/083-a-permit-runs-on-its-companys-flow-and-is-never-verified-by-its-requester.md` | **Read before touching `ApprovalEngine`, `approval_flow*`, `App\Services\Approvals\*`, `PtwWorkflowService`'s flow mode, the Settings approval-flow editor (`Components/settings/approval-flow/`, React Flow) or Tasks access.** A request is pinned to an immutable `ApprovalFlowVersion`; editing or removing a flow never changes one under way; escalation widens one request; a decided "any one" stage closes its other rows (`skipped`). A PTW flow ends with ONE `final_verification` stage, decided never by the requester nor by anybody who approved an earlier stage, with no Super Admin override (A8b) -- enforced in `authorize()`, validated before publish (`ApprovalFlowValidator`, refused with the reason) and again at submission. PTW runs on the flow per operating unit (`approval_mode`, default `legacy`); after Final Verification a flow permit waits for its start time and is activated by `PtwActivationService` / `ptw:activate-due` (tenant-aware, row-locked, flow permits only; a system action through `SystemActor`). The `skipped` migration is NOT additive -- see `docs/runbooks/P4-SKIPPED-STATUS.md`. D1: Department Users and My Work accounts see only their own tasks. |
| `docs/ADR/082-midnight-frosted-glass-is-a-starter-pilot.md` | **Read before touching the dark theme, `lib/useTheme.js`, `Components/shared/ThemeSwitch.jsx`, `App\Support\DarkTheme`, `config('ioms.dark_theme')`, anything under `.dark` in `app.css`, or before adding a light colour class to a page.** Midnight Frosted Glass is the dark theme of the WHOLE signed-in application since v2.140.0 (piloted on Starter in v2.139.0): who is offered it is ONE server answer (`DarkTheme::availableTo()`, `ioms.dark_theme.plans` = `['*']`; a slug list narrows it, empty is the kill switch), printed before first paint in app.blade.php and shared as the `darkTheme` prop, re-read on every Inertia visit. Light colour classes get their dark value from ONE generated block (`python3 resources/css/tools/midnight-map.py` rewrites `midnight-map:start..end`; re-run it after adding a light colour class), never a page-by-page `dark:`. Every Midnight rule is scoped under `.dark` (a test parses app.css). Semantic hues keep ADR 081's meanings. Chart.js charts are themed in `lib/chartSetup.js` (a canvas is out of CSS's reach) and an inline style is too -- pass colours as CSS variables instead. `staging.sh pilot` seeds the Starter review accounts. |
| `docs/ADR/081-one-meaning-one-colour-and-one-typeface-for-identifiers.md` | **Read before colouring a status, a badge or a KPI card, or setting an identifier.** Status tones come from ONE map, `resources/js/lib/semantics.js` (`STATUS_TONE`/`statusTone()`) -- never a page-local STATUS_VARIANT. Informational blue = underway, success = done, warning = awaiting/due soon/high, critical = expired/overdue/rejected, neutral = draft/closed. KPI warning/critical accents go neutral at zero. Identifiers people read use `.type-code` (Manrope, tabular); `font-mono` is only for machine output. |
| `docs/ADR/080-the-iomsbackdrop-and-milky-glass.md` | **Read with ADR 079 before touching the backdrop (`.ioms-canvas::before`, `public/images/app/ioms-backdrop*.webp`), `.surface`/`.chrome`/`.surface-nested`/`tint-*`, `.icon-tile-*` capsules, or component sizes.** The owner's artwork is diffused once at build time (source kept in `resources/images/`); cards are milky glass that diffuses it, muted ink is deepened on glass for contrast, semantic tints are reserved for information that warrants them, icons are frosted capsules coloured by meaning, and sizes target 100% browser zoom. |
| `docs/ADR/079-icy-frosted-shell-and-one-interface-face.md` | **Read before touching `app.css` surface classes (`.ioms-canvas`, `.surface`, `.chrome`, `.surface-feature`, `.icon-tile-*`), `Components/ui/*`, the rail or top bar in `AuthenticatedLayout`, or fonts.** Manrope is the one interface face, bundled via `@fontsource-variable/manrope` (Satoshi could not be fetched or verified); Archivo only for a document's type band. Titles/headline figures 700; columns tabular, headline figures proportional. Cards are frosted bubbles, navy heroes are the azure feature panel, icons sit on meaning-coloured tiles. The rail is light and floating (supersedes ADR 078 §4) and only ONE row can be lit (`pickActiveItem`). Workspace pills are the same list and switch as the dropdown. |
| `docs/ADR/078-one-motion-language-and-an-inspection-is-judged-from-its-checklist.md` | **Read before touching `tailwind.config.js` motion/radius tokens, `Components/ui/*`, the page entrance in `AuthenticatedLayout`, equipment IDs (`SafetyEquipment::codeKey`, `ioms:equipment-codes`), `SafetyEquipmentInspection::judge`, equipment checklist templates, or the waste unit list.** One motion language (out-soft/in-soft; 150/200/260 ms; reduced motion global; the page entrance ends at `transform: none`); one concentric radius scale; 13 px interface text. IDs are PREFIX-NN and a NUMBER is taken once however padded. An equipment inspection is judged by the SERVER from a checklist per equipment type (critical Fail = Fail, expired date / out-of-range reading fail by themselves, Damaged never Pass), findings need a risk level, follow-ups are CorrectiveActions verified in CAPA. Reference checklists only START a template. Waste units come from one list plus the type's own; nothing converts liters to kilograms. Labels stay English (v2.53.0) unless the owner changes the rule. |
| `docs/ADR/077-a-waste-figure-is-a-count-and-duration-is-not-capacity.md` | **Read before touching `WasteDashboardController`, `WasteRecordController::assignStorage` or `Hse/WasteManagement/*`.** Every summary figure and lifecycle step is a count of real rows that filters the register; storage DURATION comes only from the company's per-type `storage_limit_days` (none set is "no limit", never "within"), CAPACITY is compared only when units match and is never converted; missing data is a named finding, never a pass. The one new write (assign/move TPS) is HSE-only, tenant-scoped, on-site only, and keeps the original received date. No migration. |
| `docs/ADR/076-github-deploys-through-one-forced-command.md` | **Read before touching `.github/workflows/deploy.yml`, `enable-ci-deploy.sh`, `ioms-ci-deploy`, `migration-policy.php`, or `ioms-ops deploy`.** CI-green `main` deploys itself: GitHub SSHes to `iomsci`, whose only key is a forced command (`deploy <sha>` / `status`), and `ioms-ops` keeps the test gate, backup, health check and automatic rollback on the server. Migrations deploy without a person only when ALL are additive (tokenized, never executed, fail closed). A deployer must never call `deploy.sh` (it `git pull`s past the tested commit). Each result is a GitHub Deployment `tencent` with the server's `IOMS_RESULT`. |
| `docs/ADR/075-a-release-loop-is-bounded-and-the-server-never-edits-code.md` | **Read before touching `.github/workflows/ci.yml`, `ioms-release-watch`, `ioms-ops deploy`, or the remediation scheduled task.** The server deploys exactly the SHA CI passed (`ioms-ops deploy <sha>`), retries a transient failure at most twice with backoff and blocks a deterministic one at once; it never edits code. Failures become redacted GitHub issues (`deploy-failure`, `production-health`) that a scheduled Claude session works with a three-attempt budget, escalating with `needs-human`. Migrations still need a person. Runbook: `docs/runbooks/RELEASE-LOOP.md`. |
| `docs/ADR/074-equipment-standing-is-derived-and-the-register-is-its-own-page.md` | **Read before touching `SafetyEquipment`, `SafetyEquipmentController`, `HseEquipmentType`, `Hse/Equipment/*` or `Hse/Master.jsx`.** A unit's standing is DERIVED (`complianceState()`) from the dates its TYPE tracks plus its latest inspection, never stored; a unit nobody scheduled is Not Scheduled, never fine. The register (`/hse/equipment`) and a unit's record are their own routes; types, templates, hazard categories and supplies stay on Hse/Master behind one shared `AreaNav`. IDs are `{prefix}-00001` per company, never renumbered. |
| `deploy/tencent/migrate-all.sh` + `cpanel-handoff.sh` | **Read before migrating data between hosts.** One command per side: cPanel exports a consistent snapshot + storage + row counts + the production config Tencent needs, encrypts it (AES-256, one-time key) and publishes it briefly under a random name; Tencent pulls it over HTTPS with a one-line transfer code, checks it, applies config (APP_KEY must MATCH, Duitku forced to sandbox, VAPID carried), HOLDS the scheduler and worker (a production copy must not email customers), imports with per-table parity, validates the Cloudflare Origin certificate before publishing behind Caddy, and gates READY FOR CUTOVER on every check. Runbook §5. |
| `docs/ADR/073-an-agent-is-trusted-with-what-it-cannot-silently-break.md` | **Read before changing what Hermes may do (`ioms-ops`, sudoers, `finish-hardening.sh`, the dev workspace).** Capability follows reversibility: Hermes deploys `main` ON ITS OWN (test gate on the target commit → backup → deploy → health → automatic rollback), restarts services, runs allow-listed artisan, reads redacted logs, and develops in its own SQLite workspace; a person approves only migrations, arbitrary rollbacks and taking the site down; never root shell/tinker/SQL/.env. A user unit inherits its MANAGER's groups, so privilege removal ends with restarting `user@UID.service`. Rehearsal caught a test gate passing a failing suite (exit status of `tail`). |
| `docs/ADR/072-a-migration-is-rehearsed-and-an-agent-asks.md` | **Read before touching `deploy/tencent/`, the Tencent runbook, `ioms-ops`, or anything Hermes Agent may run.** The migration runs ON the instance from `migrate.sh` (preflight · app · env-set · import · verify) and was rehearsed for real in an Ubuntu 24.04 container first, which found eight defects reading had not (nginx 1.24 rejects `http2 on;`, no-IPv6 hosts, root git vs an ioms-owned repo, `mysqldump` rejecting `database=` in `[client]` -- every backup -- and PHP-FPM as www-data unable to write logs, now its own `ioms` pool). Import PROVES per-table row parity. Cloudflare stays DNS/proxy (Origin CA cert, Full (strict), real IP, lockdown after cutover); mail records are out of scope. Hermes gets ONE sudo command, `ioms-ops`: reads run, changes are requested by the agent and approved by a person (the agent's account is refused at approve), bound to a commit, expiring, audited append-only; restore/.env/DNS/firewall are not reachable through it. |
| `docs/ADR/071-a-merchant-is-reviewed-on-what-a-stranger-can-reach.md` | **Read before touching `ioms.company` / `ioms.legal` / `ioms.merchant`, the public footer or About dialog, registration, any `Mail::send` on a request path, open-order pricing, or the Duitku adapter.** Duitku's review (D25218): `/register` answered 500 because the verification email was sent SYNCHRONOUSLY after the users row was written, and it was the one unguarded Mailable, so a mail failure is now never a request failure. The public site names IOMS only; the platform operator is published only when configured; the LEGAL MERCHANT stays on the invoice (never globally replace "Tahada"). `RegistrationController::repriceOpenOrder()` is the one rule for an unpaid order's price: never a paid invoice, never one with a live payment session. The payment-method list is signed HMAC-SHA256 (plain SHA-256 is obsolete), and `returnUrl` honours `finish_url`. Runbooks: `docs/runbooks/EMAIL-ZOHO.md`, `docs/runbooks/TENCENT-MIGRATION.md` (+ `deploy/tencent/`, prepared, not executed); reviewer-facing explanation: `docs/DUITKU-INTEGRATION-OVERVIEW.md`. |
| `docs/ADR/070-type-has-a-voice-and-a-badge-counts-one-thing.md` | **Read before touching the notification badge, any fetch that POSTs from React, typography or a font, the boot splash, or an input that should be upper case.** The bell badge was `unreadCount + ppeAlertCount` and a PPE alert cannot be read, so it showed 2 forever. Marking read then answered 419 because `<meta csrf-token>` goes stale after login — Inertia never reloads the document — so POSTs read the `XSRF-TOKEN` COOKIE through `lib/csrf.js`, and send ONE token, because Laravel prefers `X-CSRF-TOKEN` and would pick the stale one. Read state is RECONCILED from `unread_ids`, never inferred. Typography is three named roles in `app.css` (Inter interface, Archivo display, Archivo at 75% width for a document's type band, IBM Plex Mono for identifiers) at 700/800 — 600 is the weight this release exists to stop using — and the PDF embeds STATIC INSTANCES from `resources/fonts` because dompdf cannot render a variable font and must not fetch one. The splash now renders on `/` too: SSR is off for every page, so the public entry point was blank, which is why the last fix appeared to do nothing. `uppercase` on an Input is per field and transforms on the EVENT (never a name, email, password, address, or a value whose case carries meaning). |
| `docs/ADR/069-a-notification-arrives-without-being-asked-for.md` | **Read before touching notifications, `NotificationService`, the live-sync endpoint, `lib/realtime.js`, the service worker, or anything that wants a page to update itself.** Notifications reached the browser only through a page VISIT, so a permit that came back while somebody sat on the dashboard said nothing. Now: a CURSOR-based delta endpoint while a tab is visible (no WebSocket — cPanel shared hosting runs no long-running process, which is also why SSR is off), and self-hosted VAPID WEB PUSH while it is not. The push carries NO payload: the service worker fetches over the person's own session, so nothing operational crosses a lock screen the server did not just authorise. Delivery is deferred to after the commit and after the response, so a dead push endpoint cannot undo a decision. An open page is refreshed by Inertia's PARTIAL RELOAD — never from the notification payload — so every scope and gate runs again; a record may also be followed by an opaque, company-scoped CHANGE MARKER. `absent` and `cursor=0` are different questions, and conflating them broke live delivery for every account that had never received a notification. Every module that calls `notify()` inherits all of it. |
| `docs/ADR/068-a-job-title-is-configured-and-a-role-is-not-one.md` | **Read before printing a job title on a document, before touching `ptw_workflow_settings`, `signatureFor()`, the boot splash, the app chrome metas, My Work sign-in or `EnsureAccountIsActive`.** A ROLE decides who may press the button; a JOB TITLE is what the paper says, and the second is never derived from the first — `roleLabel()` as a title fallback is gone, each PTW stage carries a configured title, and it is snapshotted at action time. Also: Remember Me for My Work through Laravel's own remember token (and `is_active`, which only two sign-in forms had ever checked, now re-checked every request); the server-rendered boot splash and white chrome that replaced the dark Android band; the stacked lockup COMPOSED from official paths and never redrawn; a one-line field whose placeholder wraps (`ExampleInput` — an autosized textarea cannot do this, and the reason is in the file); and the permit letterhead, where the issuer had been set smaller than the document type. |
| `docs/ADR/067-a-permit-is-verified-and-then-approved.md` | **Read before touching the PTW lifecycle, `PtwWorkflowService`, `ptw_workflow_settings`, the PTW transition route, or any notification sent from inside a transaction.** A permit is VERIFIED by HSE and then APPROVED, and the order is enforced by the state machine — `submitted => approved` is not a transition, so it cannot be skipped by a direct call or by holding both authorities. Who holds each gate is the COMPANY'S configuration (roles and named people per stage, per company, through real UI in Settings), read by one service that both the gate and the button ask (ADR 061, fourth application). Verify authority is not approve authority. The approver cannot be notified early because the audience derives from the permit's CURRENT STATUS, not from the action. And the decision commits under a row lock BEFORE anyone is told: `HasWorkflow` had been notifying inside the caller's transaction, so a throwing notifier rolled the approval back — silently true for every workflow model in the product. |
| `docs/ADR/066-an-import-is-screened-before-it-is-trusted.md` | **Read before touching the PPE import, `PpeImportInterpreter`, `PpeColumnVocabulary`, `WorkbookGrid`, or anything that reads a customer's own spreadsheet.** An import is a SCREENING then a confirmation: seven stages, nothing written until the last, every correction posted back and re-read by the server rather than patched in the browser. The dictionary PROPOSES a concept; the company's catalogue DECIDES whether it exists, and a concept with no row is reported by name, never created. A work uniform is not a coverall, and a bare "Baju" proposes nothing and asks. `WorkbookGrid` is the ONE reader the screening and the import share -- two readers would make the preview a description of a different file. Row classification (separator, subtotal, blank) travels with the plan, or the importer reports a department heading as a missing employee. |
| `docs/ADR/064-a-notification-is-a-destination-not-a-sentence.md` | **Read before touching any notification, `HasWorkflow`, `ApprovalEngine`, or anything that builds a user-facing label out of a model.** Every workflow notification in the product was created with a NULL url while the menu navigates only when one is set, so the chain fired and had nowhere to go: a permit came back, the creator was told, they tapped it, it went grey, and nothing opened. A model now names the route that shows one of its records, explicitly per model; null stays legal, because opening nothing beats opening a 403. The row carries its route NAME and the menu checks it through the same allow-list the sidebar uses (ADR 061, third application). Also closes three copies of `class_basename()` reaching customer copy, including "PermitToWork moved from Draft to Submitted." on the activity timeline. |
| `docs/ADR/065-a-stamp-is-an-action-record-and-its-title-belongs-to-the-company.md` | **Read before touching `StampRenderer`, `ApprovalStamp`, `authorizationFor()`, `activity_logs.actor_title`, or the PTW document/PDF.** Stamps are drawn ONCE on the server as SVG and the same data URI goes to the PDF and the page -- v2.125.0 had two implementations and they diverged; its claim that Dompdf cannot render a rotation or an ink texture was never tested and is wrong (corrected at the top of the ADR). A STATE stamp (ACTIVE green, CLOSED red) is a standing: slanted, distressed, and carrying NO date. An ACTION stamp (approved blue, verified green) names the person, their job title and the time. Only a standing gets a stamp. The job title is the COMPANY'S (`positions.name` via `users.employee_id`), captured at action time so a reorganisation cannot rewrite a filed permit. No stage, status or authority was invented to fit the design: PTW has one gate, and the seal still cannot render without a server-side authorization record. |
| `docs/ADR/063-a-document-number-is-reserved-by-saving-not-by-looking.md` | **Read before showing a document number on a create page, and before touching `NumberGeneratorService`.** `generate()` CONSUMES a sequence number; `preview()` forecasts the next one and writes nothing. Twenty-four create pages previewed with `generate()`, so opening a form and abandoning it burned a number for good (measured: three views of /incidents/create moved the sequence 2 -> 5 with one incident in the table) and the number the form promised was never the number the record got. Every model with a `generateX()` has a `previewX()` beside it; a test fails if a consuming generator reappears in an Inertia prop. |
| `docs/ADR/062-a-my-work-account-is-an-employees-login.md` | **Read before touching the Add My Work User flow, My Work sign-in, access codes, `users.employee_id` or `users.email`'s nullability.** A My Work account is an EMPLOYEE'S LOGIN: created by picking somebody from the Employee Register (never by describing them), with no role and no department asked, an optional email, and an access code stored in `users.password` through the existing `hashed` cast. Signing in at `/my-work/login` resolves an Employee ID or an exact full name to at most five candidates and lets the CODE decide which account it is -- a name finds, the code proves. A Share Access Link carries the badge number and never the code. Supersedes v2.89.0's refusal of a second login page, which was right while both classes used an email and a password. |
| `docs/ADR/061-an-offer-is-bound-to-what-the-server-allows.md` | **Read before adding a menu item, a quick action, a tile or a stat-card link, and before touching `RestrictMyWorkUser`, the My Work rail or `storeUser()`.** Anything that OFFERS a link asks the same question the gate that would refuse it asks, from the same source: the My Work rail and tiles read `RestrictMyWorkUser::ALLOWED_PREFIXES` itself, and plan-gated offers ask `EntitlementService::tenantCanUseRoutePrefix()`, which reproduces `EnforceTenantEntitlement`'s rule once from `config('departments')`. A My Work account was reported as impossible to create when it was in fact created, signed in, and then offered eight links of which six answered 403. |
| `docs/ADR/060-ppe-completeness-is-computed-from-declared-roles.md` | **Read before touching the PPE completeness status, `ppe_types.compliance_role`, or the PPE import file format.** Completeness is work clothing (Work Uniform OR Coverall) + Safety Shoes + Safety Helmet, in THREE states (compliant / needs_replacement / incomplete). Which type satisfies which group is read from the type's DECLARED ROLE, never its name — ADR 050 permits renaming, and a string match would report a renaming tenant's whole workforce as non-compliant. An override inherits its template's role unless declassified explicitly. The import file is WIDE (one row per person, one dated column per type); an empty cell is not a fact and produces no transaction. |
| `docs/ADR/059-bulk-ppe-issuance-is-its-own-import.md` | **Read before touching either import, or adding a third.** Bulk PPE issuance is its OWN importer on the Employee PPE tab, not more columns on `EmployeesImport` (which only ever CREATES — a row whose Employee ID exists is skipped) and not on PPE Master (configuration, Super-Admin-only, while issuing is Super Admin + HSE). Both importers share the Document Platform's front door through the `ReadsImportedSpreadsheets` trait — extend that, never copy it. An import matches master data and never invents it. The duplicate guard resolves a type FAMILY (a built-in and a company's override are one kind with two ids), because `(employee_id, ppe_type_id)` is a plain index, not unique. |
| `docs/ADR/058-a-shared-catalogue-is-overridden-not-rewritten.md` | **Read before touching `ppe_types`, `kpi_categories`, or any table where a null `company_id` means "the shared built-in".** A built-in belongs to the installation: it is never rewritten and never deleted by a tenant. An edit is ACCEPTED onto a company-owned override carrying `source_default_id`; a delete deactivates that company's own copy. Read the catalogue through `visibleForCompany()` (per company) or `withoutSupersededTemplates()` (cross-company) — a new surface that reads it through neither will show a built-in beside its override with the wrong one selectable. Generalises ADR 050 from PPE to every shared catalogue. |
| `docs/ADR/057-a-release-must-be-able-to-prove-what-is-running.md` | **Read before reporting any change as delivered, and before touching `deploy.sh`, `app:deploy` or the release panel.** A passing suite and a clean build are statements about the code YOU loaded, never about the code production is running — three releases were reported as delivered while PPE Master went on refusing an action the committed code allowed. `ReleaseStatusService` reports the running version, branch, commit and content signature, and the operations console renders it from a WEB request because that is the process whose answer matters. `app:deploy` asserts the release's schema and fails before `artisan up`. The honest claim after a deploy is "the two signatures match", not "the tests pass". |
| `docs/ADR/055-deleting-an-employee-is-permanent.md` | **Read before touching employee deletion, `EmployeeEraser`, the employee importer's duplicate handling, or anything that adds a foreign key to `employees`.** Deletion is PERMANENT: records that only describe the person go with them, records of their own keep themselves and lose the pointer, and the two documents that PRINT the name keep it as a tombstone written only at erasure. Never re-add `SoftDeletes` to `Employee` — it was the defect, not the safety. The erasure is in application code, not in delete rules, so MySQL and SQLite agree; a schema-reading test fails if a new reference has no policy. Supersedes ADR 054, which is kept for the history of the defect. |
| `docs/ADR/038-account-organization-subscription.md` | **Read before touching registration, login, `isPlatformAdmin()`, or anything that creates a tenant-less user.** Account / Organization / Subscription are three separate things since v2.74.0, and `tenant_id IS NULL` no longer means "platform operator". |
| `docs/PAYMENTS-DUITKU.md` | **Read before touching checkout, the payment callback, or anything about Duitku.** The sandbox runbook, the signature formulas, what the callback refuses and why, the three idempotency layers, reconciliation, and the production cutover checklist. No credential appears in it. |
| `docs/ADR/049-an-add-on-is-a-purchase-with-its-own-clock.md` | **Read before touching capacity add-ons, `updateAdditionalUsers`, the Billing Centre, or the nightly add-on renewal pass.** An add-on is PAID BEFORE IT IS GRANTED, runs on ITS OWN period, is never prorated in either direction, and a renewal paid early extends from the existing end date. Cancelling stops the next renewal and keeps the period already paid for, which is why a cancelled add-on still counts. |
| `docs/ADR/048-complimentary-access-is-an-evaluation.md` | **Read before touching complimentary duration, re-granting, or the nightly lifecycle job.** A free period is an EVALUATION: 3–30 days, re-grantable by hand on an existing subscription, and it ends itself by flipping `billing_mode` back to paid so the ordinary billing flow takes over. Nothing auto-renews and nothing is deleted. |
| `docs/ADR/047-complimentary-access-provisioning.md` | **Read before touching registration provisioning, `TenantProvisioningService`, or anything that grants a tenant access without payment.** A complimentary grant provisions the VERIFIED REGISTRATION through the same body a payment uses; it never raises or settles an invoice, and it never extends access past its dates. |
| `docs/ADR/041-billing-mode-is-not-entitlement.md` | **Read before touching subscription access, the nightly lifecycle job, or anything that decides whether a tenant may write.** `billing_mode` (paid / manual / complimentary) says only who takes the money; it never grants or withholds access, and lifecycle position stays derived from the dates. |
| `docs/ADR/042-support-queue-is-not-an-inbox.md` | **Read before touching `/platform/support`, the support tables, or anything about inbound mail.** Support tickets are platform-owned and deliberately NOT tenant-scoped (role-gated instead); the status rules live on the model; inbound mail ingestion is BLOCKED and must not be faked. |
| `docs/ADR/046-admin-space-is-a-context.md` | **Read before touching Admin Space, the header context, `config/departments.php`, or payments.** ADMIN SPACE = how the account is CONFIGURED; WORKSPACES = how the company OPERATES — and administrative authority must not appear inside a workspace (nor operational functions inside Admin Space). Exactly one context is lit at a time. The payment provider abstraction is where a gateway goes; nothing outside an adapter may name one. |
| `docs/ADR/045-five-spaces-and-the-global-dashboard.md` | **Read before touching workspaces, the sidebar, `/dashboard`, or anything about which plan sees what.** IOMS is FOUR operational workspaces (HSE, People / HRD, Logistics / Warehouse, Management) + Admin Space, over shared data. The Global Company Dashboard is Business-only, is NOT a workspace, and REDIRECTS rather than refuses. Seven departments are retired from the customer-facing product with their code intact. Workspace access is one question for all four — never add a per-workspace role gate. |
| `docs/ADR/044-management-workspace-and-admin-space.md` | **Read before touching the workspace switcher, `users.workspace_focus`, `/management` or `/admin`.** Management is a Business-tier workspace that owns no data and invents no metric; Admin Space is the CUSTOMER's administration and is not Master Admin (`isTenantAdmin()` requires a tenant); workspace focus decides where somebody starts and is read by nothing in the authorization chain. |
| `docs/ADR/039-public-search-identity.md` | **Read before touching public-page metadata, robots.txt, the sitemap, or images in emails.** `config/seo.php` is the one allow-list of indexable pages; everything else is noindex by default. `IOMS_PUBLIC_URL` (not `APP_URL`) is the canonical origin for SEO and for email images. |
| `docs/MODULES.md` | What a specific module (Employees, PPE, Material Request, Projects, KPI, Tasks, Settings) actually does, its key files, and its module-specific business rules. Read before touching a module you haven't worked in yet. **Incident Management is the INITIAL REPORT; HSE Investigation is a separate workspace** — see ADR 036 before assuming either owns the other's fields. |
| `docs/CONVENTIONS.md` | The house style: migration patterns, naming, status-enum conventions, verification habits, things that have caused real bugs before and how they were fixed. Read before writing a migration, adding a role check, or touching anything cache-related. |
| `docs/ADR/*.md` | The *reasoning* behind a handful of specific, larger decisions (why the Approval Engine is shaped the way it is, why "Pending Approval" isn't a stored status, why Tenancy/RBAC/Platform Super Admin are shaped the way they are in `008`). Read the relevant one before revisiting a decision it documents, so you don't re-litigate something that was already deliberately decided with tradeoffs in mind. |

## The product speaks two languages, and which one depends on the slot

Before editing any user-facing string, know this rule (v2.53.0, full version and rationale in
`docs/CONVENTIONS.md` § *The language hierarchy*):

- **English** — module and feature names, navigation labels, page titles, column headers, status
  labels, stat labels, action labels and buttons, accessible names.
- **Indonesian** — subtitles, card descriptions, help text, hints, empty-state guidance, and the
  `whats_new` list. Legal documents are Indonesian deliberately.

So `<Head title>`, `label=`, `<CardTitle>` and `<th>` are English; `subtitle=`, `description=`,
`<CardDescription>` and `emptyTitle=` are Indonesian, **on the same page**. The split is per slot,
not per page. Established terms (HSE, PPE, JSA, HIRADC, PTW, LOTO, CAPA, TBM, NCR, RFQ, FPB, SPK) are
never translated either way.

This is not decoration: a menu item and the page it opens must be recognisably the same thing. The
rule was broken three times in sixteen releases because it previously existed only inside a changelog
summary. `tests/Feature/LanguageHierarchyTest.php` now pins it — and pins it against **both** the JSX
literals and the rendered server props, because copy reaches a page from either.

## The single most important habit in this codebase: verify before building

Across this project's history, the instruction "verify first, don't assume a feature is missing"
has repeatedly caught real gaps that a fresh build would have duplicated (e.g. `ActivityLog` already
existed and was already used 32+ times before the Activity Timeline viewer was built — only the
*viewing* UI was actually missing). It has also caught two genuinely severe bugs that static
reading alone would have missed if the check had stopped at "the code looks right":

- Material Request and PPE Replacement Request routes were once accidentally nested inside a
  `role:super_admin` middleware group, silently locking out every non-Super-Admin user.
- A settings cache (`CompanySetting`) used `Cache::rememberForever()` in a way that could
  permanently hide a newly-registered module from the sidebar, and a first attempt to fix that
  introduced a *second* real bug (a cache-key mismatch between `get()` and `set()`).

Both are written up in `docs/CONVENTIONS.md` because they're the kind of mistake that's easy to
repeat in a slightly different shape. Before adding a new module, route group, or cached setting,
skim that document.

## What this knowledge base is *not*

- Not a substitute for reading actual source code when implementing something — it documents
  shape and reasoning, not line-by-line behavior.
- Not proof that production is running what this repository contains. See
  `docs/ADR/057-a-release-must-be-able-to-prove-what-is-running.md`: that question is answered by
  comparing the signature `app:deploy` prints with the one Master Admin → Running Release prints,
  and by nothing else.
- Not a runtime verification tool. Nothing in this repository's development history has ever been
  confirmed by actually running `php artisan migrate`, `npm run build`, or clicking through the app
  in a browser — every prior verification was static (balance/brace checks, route cross-references,
  prop-contract matching). Treat "documented as working" as "reasoned through carefully," not
  "tested." Say so plainly if you're in the same position.
- Not exhaustive. It covers what's architecturally significant, not every field on every model.

## Maintaining this knowledge base

Update these documents in the same session as a change that makes them stale — not as a separate
cleanup pass later, which tends not to happen. Concretely:

- New reusable engine or shared component → add it to `docs/ARCHITECTURE.md` and the table above.
- New module → add a section to `docs/MODULES.md`.
- A migration/caching/auth mistake gets made and fixed → add it to `docs/CONVENTIONS.md`'s "Known
  Pitfalls" list, the same way the two bugs above were captured, so the *next* person (human or AI)
  doesn't rediscover it the hard way.
- A genuinely significant, non-obvious design decision gets made (something a future reader would
  reasonably ask "why was it done this way?") → write an ADR in `docs/ADR/`, don't just fold the
  reasoning into a code comment where it's easy to miss.
- If a document starts duplicating another, merge or cut — the goal is one clear place per kind of
  question, not maximum coverage.
