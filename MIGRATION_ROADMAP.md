# MediaCreative CodeIgniter-to-Laravel Migration Roadmap

Latest Goals notification increment: Laravel now has a dry-run-first `migration:goals-notify` command for built-in goal types 1–8. Explicit apply mode is gated by a disabled-by-default feature switch, the global clone write gates, and `goals_notification_owner=laravel`; the CodeIgniter cron hook respects that same owner value. Laravel scheduling is conditional and every five minutes, with overlap/single-server locks. No ownership option was changed, and notification hooks, Pusher, custom goal types, and real-MySQL cutover validation remain pending.

Latest Goals dashboard increment: the Laravel admin dashboard now renders a read-only widget for visible, unnotified built-in goals, with progress calculated by the existing Goals report. Per-type invoice/customer/contract/estimate permissions and the staff-only widget boundary match the legacy behavior. Module-defined goal types remain unsupported; notification ownership and real-MySQL cutover validation are unchanged.

Latest dashboard analytics increment: the Laravel dashboard now presents live base-currency invoiced/collected trends, payment methods, payment-and-credit-adjusted receivables, aging, invoice statuses, estimate status and latest estimates, active customers, the active lead pipeline, overdue invoices, and recent activity. Global figures are admin-only, financial totals are withheld if the default currency is missing, and all dashboard queries are read-only. This does not constitute domain cutover or production parity sign-off.

Latest customer sales-document increment: customers with the existing estimate/proposal permission can view or download private A4 PDFs for their visible estimates and proposals. Read-only share links now also render estimates and proposals at the legacy `/estimate/{id}/{hash}` and `/proposal/{id}/{hash}` URL shapes, with constant-time hash checks, private/no-store and noindex headers, and the legacy estimate login-only option. Proposal HTML is sanitized. These remain read-only Laravel renditions; acceptance/decline, identity confirmation/signature, selectable items, public PDF actions, email, hooks, and conversion to invoices remain pending.

Latest Estimate Request increment: staff directory and detail are Laravel-owned at `/admin/estimate_request`, including global/assigned-only visibility, search, filters, sanitized submission data, related contact/lead links, tags, and guarded downloads of files already imported into Laravel private storage. Administrators can inspect, create, edit and delete form definitions, add/edit/reorder/remove supported fields with `ESTIMATE_REQUEST_FORM_WRITES_ENABLED=true` on the clone, and test sample input in an administrator-only preview without saving or sending a request. The normalizer validates required email, field types, dates and configured choices, and fails closed for unsupported file fields. Deleting a form preserves historical requests and clears their form association. Status, assignee and tag edits remain separately gated; guarded request deletion removes related metadata and moves imported attachments to private recovery storage, refusing to proceed when any attachment is missing from Laravel storage. Both Estimate Request write switches default off. The legacy drag-and-drop designer and arbitrary third-party field types are not equivalent. Assignment email, notifications, hooks, public `/forms/quote/{key}` submissions, upload/import and estimate/proposal conversion remain pending. Do not cut this module over for production intake.

Latest Support increment: customer ticket creation is now available at Laravel `/clients/open_ticket` behind `SUPPORT_CLIENT_TICKET_CREATE_WRITES_ENABLED=false` plus the global clone write gate. It binds the authenticated customer, validates visible departments and same-customer projects, records ticket/activity rows transactionally, blocks form replay, and can save separately gated private attachments. Customer-visible editable ticket custom fields now use the original `customfieldsvalues` structure, with required/choice validation and escaped display for customers and staff. Unsupported field types and required non-editable fields fail closed. Staff ticket custom-field editing is available behind `SUPPORT_STAFF_TICKET_CUSTOM_FIELD_WRITES_ENABLED=false`, with role and department checks, validated field types, transactional writes, and hidden admin-only values. Outbound email, notifications, hooks and real-MySQL cutover validation remain blockers; the original database has not been changed.

Latest Sales increment: manual invoice draft creation/editing is implemented behind `SALES_INVOICE_DRAFT_WRITES_ENABLED`, and draft publication behind a separate `SALES_INVOICE_ISSUE_WRITES_ENABLED` gate. Both default off. The form stores legacy item/tax rows, billing/shipping snapshots, discounts, payment modes and totals; issuing locks and advances `next_invoice_number` in the cloned database. Editing is limited to authorized drafts without task/expense item links. Legacy invoice hooks, custom fields/tags, merging, recurring generation, send/email, gateway side effects and real-MySQL concurrency parity remain cutover requirements. Credit-note allocation remains behind `SALES_CREDIT_WRITES_ENABLED`.

## 1. Executive decision

Migrate the application as a **modular Laravel monolith using a strangler pattern**. Do not rewrite or switch the whole application in one deployment. The existing CodeIgniter application remains the behavioral reference while bounded contexts are moved behind controlled route cutovers.

Target platform:

- Laravel 13
- PHP 8.4 locally and in CI/production
- MySQL through Laravel's PDO driver
- Blade, Vite, and progressively enhanced JavaScript
- Laravel queues, scheduler, events, notifications, policies, filesystem, and cache
- PHPUnit or Pest characterization, feature, integration, and browser smoke tests

Laravel 13 currently requires PHP 8.3 or newer. The local PHP 8.4 runtime is compatible.

### Implementation status — 25 September 2026

- Laravel 13.33.0 is scaffolded in `laravel/` and runs on PHP 8.4.24.
- Local Laravel URL: `http://localhost/mediacreative-laravel-migration/laravel/public/`.
- Runtime status URL: `http://localhost/mediacreative-laravel-migration/laravel/public/migration/status`.
- Laravel uses its SQLite metadata/testing database plus a dedicated writable MySQL clone named `mediacreative_laravel`.
- The original `mediacre_account` database remains preserved and is not used by Laravel.
- Standard client and staff password authentication now runs in Laravel with separate guards, throttling, active-account checks, compatible session identifiers, and logout flows.
- Staff capability checks now support the legacy administrator bypass and exact `feature` + `capability` permission semantics through `staff.can` middleware.
- Currency, tax, contract-type, department, payment-mode, expense-category, support-setup, lead-setup, customer-group, staff-role, announcement, and knowledge-base-group administration are implemented as Laravel slices. Staff/client announcement feeds and dismissals are also migrated, alongside reference guards, configured-default cleanup, activity logs, serialized compatibility, legacy credential encryption, sanitized rich text, transactional synchronization, and capability-specific authorization.
- Laravel write ownership requires `LEGACY_WRITES_ENABLED=true` and `LEGACY_DB_READ_ONLY=false`; selected financial operations also have separate, disabled-by-default domain switches.
- Password recovery, 48-hour initial password invitations, staff email/Google Authenticator two-factor authentication, and successful-login metadata now run in Laravel at legacy-compatible URLs; remembered login remains pending.
- The customer directory and profile run at `/admin/clients`, scoped to global customer visibility or staff assignments. Laravel now supports basic customer-profile creation/update, group synchronization, creator assignment, contact create/edit with contact custom fields, opt-in billing/shipping edits with separately gated document-address propagation, and customer custom-field editing on the database clone. Welcome/set-password email, customer attachments, module hooks, and the remaining profile tabs are still pending.
- The project directory and basic project overview run at `/admin/projects` and `/admin/projects/view/{id}`. Only staff with global project-view permission or project membership may see records. Staff-private project notes have read/create/edit/delete, gated by `PROJECT_NOTE_WRITES_ENABLED=false` by default; only the author may edit/delete. Project discussions and replies have staff-only read pages. New internal discussions and staff replies are gated by `PROJECT_DISCUSSION_WRITES_ENABLED=false` plus the global clone write gate. Customer-visible discussions remain read-only because the legacy email/notification workflow is not migrated; internal writes require explicit notification acknowledgement. Project files now have a paginated list and authorized download from Laravel private storage; external files and absent physical files are unavailable. Project creation/update, customer-visible file sharing and thumbnails, discussion edit/delete/attachments, finance, notifications, and extension hooks remain pending.
- The task directory and detail run at `/admin/tasks` and `/admin/tasks/task/{id}`. Visibility follows the legacy assigned/follower/creator/public rules and the `show_all_tasks_for_project_member` option; filters for name, status, and project plus checklist/comment display are available. Status transitions (including timer closure and project activity), staff comments, and checklist add/toggle are now implemented behind the default-off `TASK_ACTIVITY_WRITES_ENABLED` switch and global clone write gate. Status/comment forms explicitly acknowledge that legacy notifications are not sent. Task creation/editing, attachments, notifications, extension hooks, and complete timer workflows remain pending; keep the task switch off for production.
- Sales links to invoice, payment, estimate, proposal, and credit-note directories under their legacy `/admin` URL families. The invoice list/detail share a Perfex-style two-column workspace with status cards, a paginated list, selected-invoice preview, billing snapshot, line amounts, payment/credit sections, visibility-scoped merge candidates, and the latest 20 legacy sales-activity entries. Estimate detail now has a staff-only read-only preview workspace with formatted addresses, item/tax/discount/totals, acceptance details, PDF output, scoped tasks/reminders/notes/activity/email/view tracking, and guarded downloads of imported private attachments. Gated manual invoice draft creation/editing and separately gated issuing now exist; this is not full functional parity for invoice actions. The authorized `/admin/invoices/print/{id}` page supports browser printing, and `/admin/invoices/pdf/{id}` generates a private A4 Laravel PDF with inline or download disposition. The latter is not yet equivalent to Perfex's TCPDF layouts, filters, branding, or module hooks. Legacy global/own/assigned visibility is enforced per document type. Credit-note refund create/edit/delete is implemented as a gated Laravel test slice (`SALES_REFUND_WRITES_ENABLED=false` by default). Do not enable financial cutover for production until legacy hooks, gateway modes, real-MySQL concurrency, and module side effects are reconciled. Manual payment create/edit/delete, atomic batch payments and authorized receipt PDFs are implemented; write controls default off via `SALES_PAYMENT_WRITES_ENABLED`. Estimate edit/status actions, reminder and email writes, proposal/estimate conversion, legacy PDF customization, notifications, payment/status hooks, gateway mutations, recurring jobs, and extension filters remain pending.
- Invoice Notes add/edit/delete is an isolated, tested Laravel slice behind `SALES_INVOICE_NOTE_WRITES_ENABLED=false` plus the global legacy write gate. Existing note extension hooks are not emitted yet, so keep it disabled for production pending installed-module parity checks. The other invoice tabs remain read-only; this does not change the financial cutover status above.
- Invoice attachments now have a bounded tab and authorized download route backed by Laravel private storage. External storage, visibility changes, email inclusion, and module hooks still require migration.
- Staff-private project file upload/delete and invoice attachment upload/delete now use Laravel private storage, transactional metadata and recoverable delete, behind separate default-off `PROJECT_FILE_WRITES_ENABLED` and `SALES_INVOICE_ATTACHMENT_WRITES_ENABLED` switches plus the global cloned-database write gate. File type/size policies, row visibility and owner/admin deletion are covered by feature tests. Customer-visible files, email/notification hooks, thumbnails and external storage are not yet parity-complete.
- Expense receipt upload/delete now uses Laravel private storage under `EXPENSE_RECEIPT_WRITES_ENABLED=false` plus the global clone write gate. It enforces one receipt per expense, expense edit permission, uploader/admin deletion, and rollback cleanup; full expense lifecycle and hooks still require migration.
- Expenses now have list/detail at `/admin/expenses` and `/admin/expenses/list_expenses/{id}`, preserving global/own visibility, filters, tax-inclusive amounts, billing context, and authorized local receipt downloads. The index also shows read-only legacy-style totals for all, billable, non-billable, paid-invoice billed, and not-yet-invoiced expenses, scoped by staff visibility, year, customer and a single selected currency; tax is summed before final currency rounding. One-off expense create/edit at `/admin/expenses/expense` is available on the isolated clone behind `EXPENSE_RECORD_WRITES_ENABLED=false` and the global write gate. It validates category, currency, customer/project relation, taxes and payment mode, saves visible custom fields and the activity entry transactionally, and refuses edit of invoiced or recurring records. A separately gated copy operation duplicates stored expense fields and active visible custom fields transactionally. Both write flags default off and need clone-MySQL parity testing before cutover. Delete, recurring generation, project activity, invoice conversion, PDFs, non-receipt uploads, reminders, and expense hooks remain under CodeIgniter ownership.
- The support ticket directory and conversation run at `/admin/tickets` and `/admin/tickets/ticket/{id}`. Non-staff and assigned-department access options, numeric status/customer URL filters, and reply ordering are enforced. Merged child tickets are excluded from the directory but directly viewable; ticket messages render sanitized rich text. Ticket attachment downloads now resolve only from Laravel private storage with staff/department authorization. New tickets and staff replies can include validated, bounded attachments under `SUPPORT_TICKET_ATTACHMENT_WRITES_ENABLED=false`; metadata retain the ticket/reply relationship with cleanup on transaction failure. Authorized deletion moves private files into recoverable storage. Physical old ticket uploads are absent from the clone and are not read from CodeIgniter folders. Status changes and internal-note create/update/delete work on the clone when the existing write-cutover switches are enabled. Staff guest/customer-contact ticket creation and staff replies remain behind separate default-off switches (`SUPPORT_TICKET_CREATE_WRITES_ENABLED` and `SUPPORT_TICKET_REPLY_WRITES_ENABLED`); these paths deliberately do not send email or notifications. The customer ticket list/detail, guarded reply and independently gated ticket creation are now in Laravel, with customer replies gated by `SUPPORT_CLIENT_TICKET_REPLY_WRITES_ENABLED=false` and creation by `SUPPORT_CLIENT_TICKET_CREATE_WRITES_ENABLED=false`. Customer ticket custom-field creation and detail display are implemented for supported legacy types. Staff ticket custom-field editing is available behind `SUPPORT_STAFF_TICKET_CUSTOM_FIELD_WRITES_ENABLED=false`; edits preserve unavailable fields and fail closed on duplicate values. Outbound mail, hooks, merging, piping, and scheduled processing remain pending.
- Customer invoices now have Laravel-only authenticated list/detail/PDF and customer-visible private attachment downloads, with customer/permission checks on every route. Gateway payments, public hash links, statements, email, tracking and hook parity remain pending; financial cutover is not approved.
- The clone root now redirects to Laravel's `/laravel/public/`; CodeIgniter source remains in the clone as a behavioral reference, not the attachment-serving runtime.
- `php artisan migration:import-private-attachments` previews a read-only inventory; `--apply` copies metadata-linked files from this clone into Laravel private storage with source/destination checks and SHA-256 verification. Seven files were copied locally; 13 metadata references lack source binaries. No source file or database row was changed. Leads, contracts, tickets, projects, invoices, and expenses no longer read CodeIgniter upload folders at runtime. Orphaned or module-specific files still require separate inventory and parity work.
- Staff notification inbox now runs at `/admin/notifications`, with recipient-only visibility, pagination, unread/read filters, escaped legacy messages and safe links to migrated detail routes. The bell shows the legacy new-notification counter. Mark-one/all-read and the legacy misc read-state POST endpoints are guarded by CSRF and the global clone-write gate, with no administrator bypass of recipient ownership. GET remains read-only. Notification creation/delivery, Pusher/desktop polling, module-specific translations/links and scheduled ownership are still pending.
- The Laravel staff shell, sign-in and invoice print view now load pinned Adminator 4.3.0 assets through a backend-only Vite bundle. Existing Perfex-derived text, menu order, data and action positions remain Blade-owned; the demo's static navigation and scripts are excluded. Staff sign-in passed a local visual smoke check; dashboard and invoice workspace passed desktop/375px mobile smoke checks using isolated authenticated test fixtures. Real-data comparison with the legacy UI is still outstanding. This visual milestone does not authorize financial writes or production cutover.
- Foundation and identity tests, formatting, Composer validation, dependency security audit, and Vite production build pass.

## 2. Verified current baseline

| Area | Observed state |
|---|---|
| Framework | CodeIgniter 3.1.11 |
| Application version | 3.4.0, derived from migration version 340 |
| Minimum legacy PHP | 8.1 |
| Local PHP | 8.4.24 |
| Controllers | 83 files, approximately 880 public controller methods |
| Models | 48 |
| Services | 76 |
| Views | 547 PHP views |
| Legacy migrations | 240 sequential migrations |
| Database tables referenced | At least 216 table names |
| Database access | Approximately 3,159 query-builder calls and 993 raw-query calls |
| Explicit DB transactions | Only one workflow, with three transaction operations |
| Hooks | 100 actions and 44 filters |
| Global service locator | 395 `get_instance()` calls |
| Global helper functions | Approximately 604 |
| Custom modules | backup, einvoice, exports, goals, ideal, menu_setup, openai, surveys, theme_style |
| Automated application tests | None found |
| User content | `uploads/` approximately 46 MB; `media/` approximately 17 MB |

High-coupling bridge functions found by the architecture graph:

- `db_prefix()`
- `hooks()`
- `_l()`
- `get_instance()`
- `admin_url()`
- `staff_can()`, `staff_cant()`, and `is_admin()`
- session alert and current-staff helpers

These bridges must be isolated behind Laravel services and adapters instead of being translated line by line.

## 3. Main risks

### Critical

1. There is no automated behavior baseline. A rewrite can silently change calculations, permissions, notifications, or document totals.
2. Database logic is highly distributed. Models, controllers, helpers, services, hooks, and views all access shared table conventions.
3. The application uses convention-based CodeIgniter routing, so the small route file is not the complete HTTP contract.
4. Staff and client authentication are separate concerns and include session state, permissions, password reset, auto-login, and two-factor flows.
5. Payment and document domains contain webhooks, totals, taxes, status transitions, PDF generation, and email side effects.

### High

1. The cron model is a large orchestration unit covering recurring documents, reminders, emails, surveys, and module hooks.
2. Only one explicit transactional workflow was found despite many multi-table operations.
3. Legacy modules add behavior dynamically through hooks and filters.
4. Upload paths are part of existing business records and must remain backward-compatible.
5. The HMVC loader renders views through `eval`, and queued email attachments use serialized, base64-encoded data. These patterns should not cross into Laravel.

## 4. Target architecture

Use a modular monolith. Suggested Laravel domains:

```text
app/
  Domain/
    Identity/
    Customers/
    Leads/
    Sales/
    Billing/
    Projects/
    Tasks/
    Support/
    KnowledgeBase/
    Communications/
    Files/
    Reporting/
  Application/
    Commands/
    Queries/
    DTOs/
  Infrastructure/
    Legacy/
    Payments/
    Mail/
    Storage/
  Http/
    Controllers/
    Middleware/
    Requests/
  Jobs/
  Listeners/
  Notifications/
  Policies/
```

Rules:

- Controllers coordinate requests only; business rules live in application/domain services.
- Eloquent models declare the legacy table name, primary key, casts, timestamps, and relationships explicitly.
- Do not rename legacy tables or columns during route migration.
- Wrap raw SQL in tested repositories or query objects.
- Use database transactions for workflows that update multiple records or emit side effects.
- Replace hooks with typed events/listeners and documented extension points.
- Replace global permission helpers with policies and gates.
- Replace the monolithic cron runner with individual commands and queued jobs.
- Keep third-party gateways behind interfaces and persist idempotency records for webhooks.

## 5. Database strategy

Do not rebuild production by replaying the 240 CodeIgniter migrations.

1. Capture a schema-only dump and a sanitized development snapshot from the authoritative database.
2. Record table counts, primary keys, indexes, collations, nullable behavior, and orphan records.
3. Create Laravel models against the existing prefixed tables.
4. Generate a Laravel schema baseline for new environments.
5. Add only forward Laravel migrations created after the baseline date.
6. Keep CodeIgniter and Laravel from writing the same aggregate concurrently unless a transaction-safe compatibility design is proven.
7. Remove prefixes or normalize columns only after the relevant domain is fully owned by Laravel.

The first compatibility layer must preserve current identifiers and URLs. Data cleanup and schema redesign are separate projects.

## 6. Migration waves

### Wave 0 — Safety and behavioral baseline

- Initialize Git in the clone and exclude dependencies, runtime cache, logs, and secrets.
- Verify the clone against the known-clean source and repeat an IOC/security scan.
- Capture route, controller-action, database-schema, cron, webhook, and file-path inventories.
- Create a sanitized database fixture.
- Add smoke tests for login, dashboard, customer portal, permissions, invoice view, payment callback, uploads, and cron.
- Freeze new CodeIgniter features unless they also receive a Laravel migration plan.

Exit gate: reproducible legacy environment plus tests that detect behavior drift.

### Wave 1 — Laravel foundation beside CodeIgniter

- Scaffold Laravel 13 without moving the legacy directories.
- Configure a separate Laravel URL prefix or virtual host.
- Add CI, static analysis, formatting, test database, health endpoint, structured logging, and exception reporting.
- Build read-only legacy database models and a legacy upload disk.
- Introduce signed one-time authentication handoff; do not attempt to deserialize CodeIgniter sessions directly.

Exit gate: Laravel can authenticate a controlled test account and read selected legacy data without changing it.

### Wave 2 — Shared platform capabilities

- Staff/client identity mapping
- Roles, capabilities, policies, and two-factor flows
- Localization adapter replacing `_l()`
- Filesystem compatibility for current upload paths
- Mail, templates, notifications, audit log, and settings adapter
- Events/listeners replacing the hook bridge
- Scheduler and queues replacing cron orchestration

Hook extraction follows `HOOK_BOUNDARY_PLAN.md`. The first executable cut is the action-only `after_cron_run` module seam, beginning with Goals notifications. Authentication, mail payload filters, invoices, and payments remain legacy-owned until their typed contracts and parity tests pass.

Exit gate: shared services are tested and can support migrated domains.

### Wave 3 — Low-risk reference domains

- Currencies
- Taxes
- Departments
- Payment modes
- Contract types
- Knowledge-base categories/articles
- Announcements and reusable templates

Start read-only, add writes after parity tests, then cut over routes individually.

### Wave 4 — CRM domains

- Leads
- Staff Leads directory/detail use legacy visibility rules, search, status/source filters, notes, activity, reminders, and guarded local attachment downloads. Core lead create/edit is available on the clone behind `LEAD_RECORD_WRITES_ENABLED=false`, with staff visibility checks, status/source/assignee validation, transactional legacy activity, and an assignment-notification acknowledgement. Active lead custom fields and comma-separated tags now use the original `customfieldsvalues`, `tags` and `taggables` tables within the same transaction; required types/choices are validated and admin-only fields are hidden from non-admin staff. Creation fails closed if a required administrator-only field cannot be shown to the current staff member. Lead note CRUD and contacted-date activity are opt-in on the isolated clone. Reminder CRUD is disabled until cron notification/email/SMS parity is verified. Local attachment upload/delete is implemented behind a separate disabled cutover flag with file-type, ACL, canonical-path, and recoverable-delete guards. A separately gated Lead-to-Customer action now creates customer, primary contact, default permissions, optional note/consent copies and converted status transactionally. It rejects duplicate conversion, inaccessible customer assignment, unmapped/restricted custom fields and GDPR delete-after-conversion. Staff may explicitly copy lead fields to customer/contact custom fields, merge into whitelisted text columns, or skip them; incompatible destinations and invalid values roll back the transaction. Matching unowned email tickets and replies are transferred to the new contact within the same transaction. Outgoing mail, module hooks, full conversion parity, Kanban, integration, external attachments and batch/ZIP operations remain pending; this is not a production lead cutover.
- Customers and contacts: Laravel now has opt-in staff contact create/edit under the existing customer profile, with customer-assignment authorization, duplicate-email validation, password hashing, primary-contact switching, portal-permission synchronization, notification preferences, contact custom fields, and legacy-format activity logs. Contact custom fields use the original `contacts` field scope and `customfieldsvalues` rows, validate required/choice/type rules, hide admin-only fields from other staff, and save in the contact transaction. `CUSTOMER_CONTACT_WRITES_ENABLED=false` remains the separate default-off cutover. Billing/shipping address editing and copy controls are behind `CUSTOMER_ADDRESS_WRITES_ENABLED=false`; document-address propagation requires `CUSTOMER_ADDRESS_PROPAGATION_ENABLED=false`. Active customer custom fields now have a read-only tab and separately gated editor (`CUSTOMER_CUSTOM_FIELD_WRITES_ENABLED=false`) for validated legacy field types. New contacts now claim matching unowned email tickets and replies transactionally. Welcome/set-password email, profile images, proposal-email propagation, field-name translation, and module hooks remain pending; do not use as a production customer-workflow cutover yet.
- Custom fields, tags, reminders, consent, and GDPR records
- Staff-facing and client-facing authorization checks

Exit gate: record totals, filters, permissions, import/export, and activity logs match the legacy system.

### Wave 5 — Operations domains

- Projects
- Customer Projects now has read-only Laravel list/overview, customer-visible private file downloads, milestones, tasks/detail, activity, discussions/comments, and project-scoped invoice, estimate, contract, proposal, and support-ticket lists. Every route checks Projects contact permission, customer ownership, per-project feature/view settings, and row-level visibility. Customer task writes, finance transactions, upload, notification, and custom hook parity is still pending.
- Tasks, assignees, followers, comments, timers, and milestones
- Tickets, departments, priorities, attachments, and email piping
- Goals: Laravel now has a permission-gated directory/detail and read-only dashboard widget with progress for built-in types 1–8, plus separately gated create/edit/delete (`GOAL_RECORD_WRITES_ENABLED=false`). Writes validate legacy fields and save activity logs transactionally; extending a processed deadline resets notification status. Module-defined types, complete notification-hook/Pusher parity, scheduled ownership transfer and clone-MySQL parity remain pending.
- Surveys

The current `Projects_model`, `Tasks_model`, `Tickets_model`, and cron integrations are large. Split commands from queries before route cutover.

### Wave 6 — Financial and contractual domains

- Proposals
- Estimates
- Customer Estimates and Proposals have read-only Laravel list/detail views and private A4 PDF view/download with contact permission, ownership, linked-lead proposal, and draft-suppression checks. Staff estimates also have a read-only detail workspace, staff PDF, scoped legacy tracking tabs, and private attachment downloads when files have been imported. Legacy-shaped hash links provide read-only public detail views; public acceptance/decline, identity confirmation/signature, selectable items, public PDF actions, email, hooks, and conversion to invoice remain pending.
- Invoices and recurring invoices
- Payments and payment attempts
- Credit notes
- Expenses
- Contracts
- Staff Contracts register/detail use legacy `view`/`view_own` scope, filtering, history, sanitized terms, and guarded local attachment downloads. Contract notes have opt-in CRUD on the isolated clone. Customer Contracts list/detail and customer-visible private attachment downloads are now available with contact permission, ownership and visibility checks. Contract record writes, comment notifications, signing, PDFs, public hash-link access, and hooks remain pending.
- Subscriptions and e-invoices

This wave requires golden-master calculation tests, transactional writes, immutable monetary value objects, webhook signature verification, and idempotency tests.

### Wave 7 — Reporting, integrations, and retirement

- Reports and exports
- Backup automation
- OpenAI features
- SMTP OAuth, payment gateways, Pusher, Twilio, and remaining integrations
- Route-by-route removal of CodeIgniter ownership
- Final data reconciliation, redirect verification, and rollback rehearsal
- Archive CodeIgniter only after all traffic, cron, webhook, and worker paths are proven on Laravel

## 7. CodeIgniter-to-Laravel mapping

| CodeIgniter mechanism | Laravel replacement |
|---|---|
| Controller public method | Route + invokable/resource controller |
| `$this->input` | Form Request / Request |
| `$this->db` | Eloquent, Query Builder, repository/query object |
| Model with mixed responsibilities | Eloquent model + domain/application services |
| `get_instance()` | Constructor dependency injection |
| `hooks()->add_action/filter` | Events/listeners or explicit pipeline |
| `staff_can()` / `is_admin()` | Gates, policies, middleware |
| `_l()` | Laravel translation keys |
| `$this->session` | Laravel session/auth guards |
| Cron controller/model | Scheduler, commands, queued jobs |
| Email queue | Notifications/Mailables + queue workers |
| `uploads/` direct access | Laravel filesystem disk + streamed authorization |
| PHP view partial | Blade component/layout |
| Laravel Mix | Vite |
| Module bootstrap file | Service provider + routes/events/config |

## 8. Frontend migration rule

Do not redesign while migrating business behavior.

1. Preserve current URLs, form names, validation messages, and responsive behavior.
2. Convert layouts and shared partials to Blade components first.
3. Keep Bootstrap-compatible markup during parity work.
4. Move new frontend assets to Vite.
5. Use Vue only for genuinely interactive islands; use Blade and lightweight JavaScript elsewhere.
6. Perform visual regression checks before every route cutover.

## 9. Testing gates for every migrated domain

Each domain must pass:

- Characterization tests against legacy behavior
- Authorization matrix for admin, staff roles, clients, and unauthenticated users
- Validation and CSRF tests
- Database transaction and rollback tests
- Query-count and pagination checks
- File and attachment access tests
- Queue retry and idempotency tests
- URL/redirect compatibility tests
- Browser smoke tests for desktop and mobile
- Data reconciliation before and after route cutover

## 10. Current continuation guidance

The original Wave 0 list describes bootstrap work before the Laravel application existed; it is not the current execution queue. Continue with the pending domain work listed in Waves 1–8, one independently testable vertical slice at a time, and update this roadmap only after implementation and validation. Customer estimates/proposals now include read-only PDF renditions and hash-protected share views; the next estimate/proposal work still needs explicit acceptance/decline and signature behavior, including legacy side-effect parity and disabled-by-default clone write gates. Do not initialize a second repository, recreate Laravel scaffolding, or infer production cutover approval from local tests.

No production deployment or live/production database mutation is authorized by this roadmap.
