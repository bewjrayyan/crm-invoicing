# MediaCreative Laravel 13 Migration Notes

## Dashboard analytics

The Laravel staff dashboard now follows the Accordee-style analytics layout while using live legacy CRM records only. Administrator-only panels show base-currency invoiced and collected trends, payment methods, open receivables after payment and applied-credit deductions, aging buckets, invoice statuses, active customers, the non-converted/non-lost lead pipeline, estimate status and latest estimates, overdue invoices, and recent activity. Financial totals are withheld when a default currency or the required invoice fields are unavailable; invoices in other currencies are not added into the base-currency totals. Non-admin staff receive no organization-wide dashboard totals, even when they have invoice/customer view permissions. Personal to-dos, announcements and the permission-filtered Goals widget remain available. All dashboard queries are read-only; this visual/dashboard slice does not transfer ownership or authorize a production cutover.

## Staff notification inbox

Staff can now read their own legacy notifications at `/admin/notifications`, with pagination, unread/read filtering and a bell badge using the legacy `isread` counter. Inbox unread status uses `isread_inline`. Administrators have the same strict `touserid` boundary as other staff; customer authentication never grants access. GET requests do not mark anything read. CSRF-protected POST actions support marking one/all read, plus the original `/admin/misc/set_notifications_read`, `set_notification_read_inline/{id}`, `set_desktop_notification_read/{id}` and `mark_all_notifications_as_read_inline` URLs with their original separate state semantics. All writes use the global clone-write gate and every update scopes to the authenticated recipient. JSON clients receive a success response; form actions return to the inbox.

The bell now opens the notification inbox; Announcements remains accessible from that inbox. A Laravel-owned English catalog carries the existing core and Goals notification messages. A bounded flat scalar parser reads legacy serialized arguments without calling PHP deserialization or instantiating objects; malformed, nested or object data produces a readable fallback. Output and sender names are escaped. Only recognized read-only Laravel detail routes are linked, including legacy `#taskid=` and `#leadid=` references; external URLs, mutation URLs, unmigrated destinations and arbitrary query strings are not linked. Destination controllers retain their own authorization checks. This inbox slice does not enable browser/desktop pushes or poll Pusher. Other locales and module-specific translations/links remain pending. Original database contents were not changed during implementation; automated writes use isolated SQLite fixtures.

## Goals management

Laravel now serves `/admin/goals` and `/admin/goals/goal/{id}` with subject search, type/notification filters, pagination and escaped goal details. The original `goals:view` permission is required for all reads; `view_own` alone does not grant access. Detail progress reuses the existing read-only calculation for built-in types 1–8, including already-notified goals. Unknown module types remain visible without a fabricated total and cannot be changed through Laravel.

Create/edit/delete use `GOAL_RECORD_WRITES_ENABLED=false` plus the global clone write gate and the corresponding legacy capability. They validate dates, positive integer targets (matching the legacy INT column), active staff, and contract types, and save the original columns with activity logs transactionally. Extending an already-notified goal beyond the legacy local current date resets `notified`, matching the CI workflow. Saving notification preferences requires explicit acknowledgement that Laravel sends no notifications. Delete requires a CSRF-protected DELETE request and explicit confirmation; the old mutating GET is unavailable. The dashboard now has a read-only Goals widget for unnotified built-in types 1–8, using the existing progress calculation and the legacy per-type feature permissions; it is hidden for non-staff accounts and when no visible goals exist. Module-defined dashboard goal types remain pending. Delivery is described below; leave goal writes off for production until clone-MySQL parity and those integrations are verified. No original database or scheduler ownership setting was changed.

## Goals notification delivery

`php artisan migration:goals-notify` is read-only by default; `--date=YYYY-MM-DD` is allowed only for dry runs. Applying notifications requires `--apply`, `GOALS_NOTIFICATION_DELIVERY_ENABLED=true`, the global clone write gates, and `goals_notification_owner=laravel` in the cloned `options` table. The CodeIgniter `after_cron_run` hook checks that same owner option and stays active when it is absent or set to `legacy`; no owner value was changed here. When enabled, Laravel schedules the command every five minutes with overlap and single-server locks. Each due goal is locked and its notification rows plus `notified` state are committed in one transaction, making retries safe. Only built-in goal types 1–8 are processed. The legacy `notification_data`/`notification_created` hooks and realtime Pusher delivery are not emitted. Custom goal types and production MySQL concurrency/cutover validation remain outstanding; the feature flag defaults off and must remain off until a deliberate clone-only ownership transfer.

The invoice issue test now fixes the clock and covers both unpaid and overdue publication, eliminating the previously date-dependent failure without changing production invoice behavior.

## Customer custom fields

The Laravel customer profile now displays active `customers` custom fields from `customfields`/`customfieldsvalues` with plain-text, escaped output. Staff can edit supported field types at `/admin/clients/client/{id}/custom-fields/edit` only when `CUSTOMER_CUSTOM_FIELD_WRITES_ENABLED=true` and the global clone write gate is open. Admin-only fields are hidden from non-admin staff. The editor validates required fields, allowed options, dates, numbers, colours, and HTTP(S) links; it updates existing value rows or inserts new rows transactionally and fails closed if field definitions change or use unsupported types. Contact create/edit also handles active `contacts` custom fields in the same transaction when `CUSTOMER_CONTACT_WRITES_ENABLED=true`; no separate contact-field write switch is used. Legacy field-name translation/hooks, customer-create-time custom fields, and production MySQL parity remain pending. The switches default off.

## Customer billing and shipping addresses

The Laravel customer profile now displays legacy customer billing/shipping fields and has an opt-in editor under `/admin/clients/client/{id}/addresses/edit`. `CUSTOMER_ADDRESS_WRITES_ENABLED=false` and the global clone write gate must both be enabled to save. Country IDs are checked against `countries`, street text is HTML-escaped before legacy-compatible `<br>` storage, and address changes produce the original activity-log description. Profile-to-billing and billing-to-shipping copy controls run in Laravel JavaScript. Historical sales documents are unchanged unless the separate `CUSTOMER_ADDRESS_PROPAGATION_ENABLED=false` switch is enabled and the corresponding explicit checkboxes are submitted; then non-paid invoices, all estimates, and non-refunded credit notes receive the same address columns in one database transaction. Legacy hooks and email side effects are still absent; both switches remain off for production.

## Estimate Request migration

Laravel now serves the staff Estimate Request directory and detail at the original `/admin/estimate_request` URL family. `view` sees all requests; `view_own` sees only assigned requests. Search, status/assignee filters, counts, form name, matching contact/lead links, submission data, tags and attachment metadata are shown without executing stored HTML. Files are downloadable only when already present in Laravel private storage and the staff member can see the request. Administrators can inspect saved form settings/fields at `/admin/estimate_request/forms` and `/admin/estimate_request/form/{id}`, and use `/admin/estimate_request/form/{id}/preview` to validate sample input without saving or sending a request. The normalization service checks required email, field types, dates and configured choices; unsupported file fields fail closed. With `ESTIMATE_REQUEST_FORM_WRITES_ENABLED=true` and the global clone write gate, administrators can create forms with a required email field, update settings, add/edit/reorder/remove supported fields, and delete forms while preserving requests by setting `from_form_id=0`. Existing untouched field metadata is retained; matched choice options retain extra attributes. The editor is not a replica of the legacy drag-and-drop designer and does not support arbitrary module-defined fields. Administrator status setup retains the `estimate_request_status` table, blocks deletion of flagged or referenced statuses, and records legacy-format activity. Status, assignment, tag and delete writes require `ESTIMATE_REQUEST_STAFF_WRITES_ENABLED=true` plus the global clone write gate; both flags default off. Request deletion also requires the legacy `delete estimate_request` capability, refuses to delete if any attachment is not present in Laravel private storage, and moves imported files to recoverable private trash. Assignee/status/delete forms acknowledge the missing outbound notifications and hooks. Public form intake, attachment upload/import, estimate/proposal conversion, email, recaptcha verification, notifications and module hooks remain pending; this module is not yet production-equivalent. No original database or CodeIgniter upload path was changed.

## Customer contact management

The Laravel customer profile now includes opt-in contact create/edit routes under `/admin/clients/client/{id}/contacts`, controlled by `CUSTOMER_CONTACT_WRITES_ENABLED=false` as well as the global clone write gate. Writes keep the original `contacts`, `contact_permissions`, and `customfieldsvalues` tables, hash passwords, synchronize portal permissions, maintain one primary contact, validate and save contact custom fields, and log activity in one transaction. Admin-only fields are not exposed to non-admin staff. No welcome/set-password email is sent. New contacts now claim matching unowned email tickets and replies transactionally. Profile images, proposal email propagation, and original module hooks are not yet migrated; leave this flag off for production. Only the configured Laravel clone database is in scope.

## Customer ticket creation

Authenticated customer contacts can now open tickets at `/clients/open_ticket` when `SUPPORT_CLIENT_TICKET_CREATE_WRITES_ENABLED=true` **and** the global clone write gate is enabled. Laravel binds the customer/contact from the session, restricts departments to client-visible rows and projects to the contact's customer, validates priority/service, uses a one-use session token, and writes the ticket and activity log atomically. Optional attachments use Laravel private storage only when the separate attachment gate is enabled; failed database writes remove new files. Customer-visible editable ticket custom fields of types input, number, date, datetime, textarea, color, select, multiselect, checkbox and link are validated server-side and inserted into legacy-compatible `customfieldsvalues` in the same transaction. Required fields, allowed choices and unknown/admin-only field IDs are checked; customer and staff detail pages display values as escaped text. If an active customer-visible field has an unsupported type or is required but non-editable by customers, creation fails closed with HTTP 503. Staff-side custom-field editing is separately gated by `SUPPORT_STAFF_TICKET_CUSTOM_FIELD_WRITES_ENABLED=false`; it rechecks access and field definitions, preserves hidden values, and logs changes transactionally. Email, notifications and hooks remain pending. The flag remains off by default; do not use this path for production support traffic yet.

## Project and invoice attachment writes

Laravel now supports staff-private project file upload/delete and invoice attachment upload/delete through authenticated routes and private storage. Both preserve existing metadata tables, apply project/invoice visibility plus editor or member checks, enforce MIME/extension/10 MB and the `allowed_files` option, and clean up physical files if database writes fail. Deletion checks uploader/admin ownership and moves files to recoverable private trash. Project uploads log `project_activity_uploaded_file`; invoice uploads log `invoice_activity_added_attachment`. Customer visibility remains off for new files. `PROJECT_FILE_WRITES_ENABLED=false` and `SALES_INVOICE_ATTACHMENT_WRITES_ENABLED=false` remain default-off and additionally require the global cloned-database write gate. Legacy notifications, emails, customer attachment delivery, thumbnails, project file discussion deletion, extension hooks, and external cloud files are not yet equivalent; do not enable these slices for production.

Expense receipt upload/delete is also implemented in Laravel private storage behind `EXPENSE_RECEIPT_WRITES_ENABLED=false` and the global clone write gate. Only an authorized expense editor may upload; only the uploader or admin may delete. One receipt per expense is enforced, deletion is recoverable, and metadata failure cleans up the uploaded binary. Legacy customer email, hooks, alternate storage, and the full expense lifecycle remain pending.

## Ticket reply update

Staff can now create a guest/customer-contact ticket and save a staff reply with a selected status. Both use the cloned ticket tables, department checks, purified HTML, activity-log rows, atomic transactions and replay-resistant form tokens. Replies update `lastreply`/read flags and automatic first-responder assignment. Creation and replies have independent, default-off switches: `SUPPORT_TICKET_CREATE_WRITES_ENABLED=false` and `SUPPORT_TICKET_REPLY_WRITES_ENABLED=false`, in addition to the global database write gate. A third default-off switch, `SUPPORT_TICKET_ATTACHMENT_WRITES_ENABLED`, enables private Laravel file attachments on new tickets and staff replies, plus recoverable deletion. Initial-ticket attachments retain `replyid = null`; failed writes roll back the ticket and clean up its files. The forms explicitly say **no email or notification is sent**; mail templates, hooks, merging and cron behavior are still unported. Customer replies have a separate gated Laravel path. Do not enable these slices for production support traffic until those side effects are reconciled and tested.

## Invoice draft and issue update

Laravel now has an admin form for manual invoice drafts (`/admin/invoices/invoice`), draft editing and separately gated draft issuing. It preserves legacy invoice, item and item-tax tables, calculates before/after-tax discounts and adjustments, snapshots customer addresses, writes allowed payment modes, and advances `next_invoice_number` under a transaction lock only when issuing. Draft edits are limited to the creator or administrator, exclude items linked to tasks/expenses, and refuse issued/paid invoices. Set `SALES_INVOICE_DRAFT_WRITES_ENABLED=true` on the isolated clone to test drafts; `SALES_INVOICE_ISSUE_WRITES_ENABLED=true` is an additional, independently disabled switch. Both also require global legacy writes. These switches are **not** production cutover approval: legacy invoice hooks, custom fields, tags, merge, recurring, send/email, gateway/module side effects and real-MySQL concurrency testing remain incomplete.

## Credit application update

Credit notes can now allocate credit to a visible, published invoice for the same customer and currency. The form and POST endpoint are gated by `SALES_CREDIT_WRITES_ENABLED=true` and the existing legacy write switches. Credit-note view/own and edit permissions, plus invoice visibility, are checked again on submission. The service locks the credit note before the invoice, subtracts refunds and prior allocations, validates against the remaining invoice balance, and atomically updates both statuses and audit records. Session form tokens prevent replay within that session. No schema change is required. The picker shows the latest 100 eligible invoices. Removal of applied credits, legacy `credits_applied` / status hooks, durable cross-session idempotency and MySQL concurrency validation remain pending. Earlier references to credit application being legacy-only are superseded by this gated implementation; production cutover is not enabled.

## Goals notification shadow report

`php artisan migration:goals-notification-candidates` reports the legacy decision for unnotified Goals without sending notifications or changing goal rows. It mirrors the built-in goal types 1–8, uses the legacy `default_timezone` setting for its default date, and accepts `--date=YYYY-MM-DD` for repeatable comparisons. Module-defined goal types are reported as unsupported rather than guessed. This is a read-only comparison aid only: CodeIgniter remains the sole cron owner, and no Laravel schedule or notification dispatch is enabled.

## Current status

This repository uses a strangler migration: CodeIgniter remains the behavioral reference while Laravel takes ownership one bounded context at a time. The Laravel foundation is runnable, but the full CodeIgniter application has **not** yet reached route or write parity and must not replace production.

Completed foundation work:

- Laravel 13.33.0 on PHP 8.3 or newer.
- Separate Laravel and legacy database connections.
- Application-level query guard and MariaDB session-level read-only mode for the legacy connection.
- Schema-only baseline captured from the authoritative local database in `database/schema/legacy-schema.sql`.
- Eloquent mappings for customers, contacts, staff, roles, and staff permissions, including safe legacy role-permission serialization.
- A dedicated local `mediacreative_laravel` database cloned from `mediacre_account`; Laravel writes are isolated from the original CodeIgniter database.
- Separate Laravel `client` and `staff` authentication guards. Existing `$2a$` password hashes are bcrypt-compatible.
- Laravel-owned client and staff password login/logout flows, active-account checks, session regeneration, legacy-compatible session keys, and per-identity login throttling.
- Laravel-owned client/staff password recovery and staff email/Authenticator two-factor challenges at the existing legacy URLs.
- Laravel staff capability middleware matching the legacy admin bypass and `feature` + `capability` permission-row semantics.
- Administrator-only currency, tax, contract-type, and department management with legacy URLs, validation, pagination/search, reference-protected deletes, activity logging, base-currency invariants, default-tax setting compatibility, and mailbox credential interoperability.
- Read-only customer directory at `/admin/clients` with company/contact-email search, profiles, contacts, groups, and legacy assigned-customer visibility.
- Explicit per-domain write cutover gate; legacy mutations remain disabled by default.
- Responsive Blade login, staff administration, announcement, and customer portal screens with CSRF protection and escaped output.
- Backend-only Adminator 4.3.0 visual assets (MIT-licensed CSS, typography, icon treatment and logo) through Vite. The shared admin shell and dashboard now follow the official demo's sidebar/topbar, type scale, card spacing, and mobile drawer while preserving Laravel's permission-aware menu, real CRM data, routes, and legacy-compatible actions. The customer portal keeps its separate stylesheet.
- Laravel admin, staff/client authentication, customer portal, and migration landing screens share an Inter-based typography scale: 14px body, 12–13px supporting text, 16px section headings, and 28px page titles. Form fields rise to 16px on coarse-pointer devices to prevent mobile input zoom. The original CodeIgniter application remains untouched.
- Reproducible legacy source inventory through `php artisan migration:inventory` and `php artisan migration:inventory --json`.
- Foundation, inventory, model mapping, legacy write-protection, and authentication tests.

Not yet cut over:

- Remembered login and permission mapping for controllers not yet migrated.
- The remaining public/customer/admin controllers and their Blade views outside the migrated announcement, Knowledge Base, and setup slices.
- Remaining CRM, project/task mutations, full ticket creation/reply side effects, sales document mutations, payment processing, subscription, cron, mail, export, backup, and module workflows.
- Write ownership for remaining business domains, queues, scheduled jobs, webhooks, uploads, and production deployment.

## Verified legacy inventory

The uploaded application is CodeIgniter 3.1.11 with application migration version 340 (application version 3.4.0).

| Area | Count |
| --- | ---: |
| Modules | 9 |
| Controllers | 83 |
| Models | 48 |
| Views | 547 |
| Services | 76 |
| Libraries | 177 |
| Helpers | 49 |
| Historical CodeIgniter migrations | 240 |
| Explicit route files | 2 |
| Configuration files | 18 |
| Legacy Composer runtime dependencies | 31 |
| Tables in authoritative schema baseline | 231 |

The modules are `backup`, `einvoice`, `exports`, `goals`, `ideal`, `menu_setup`, `openai`, `surveys`, and `theme_style`. Run the JSON inventory command for every controller, model, view, service, library, helper, migration, route/configuration file, module, and Composer dependency.

## Database decisions

The 240 CodeIgniter migrations are an upgrade history, not a reliable clean-install schema. The Laravel migration therefore uses the authoritative 231-table schema-only baseline. It preserves table names, column types, indexes, defaults, collations, and the `tbl` prefix without copying data.

Baseline checksum:

```text
SHA-256 9cc24330db76bd26f7a86f8c8eecc715ef818b67ae63c466191ed8179294818f
```

Do not load the baseline into an existing database: it contains `DROP TABLE IF EXISTS` statements intended only for creating a disposable empty migration database. Production must be upgraded with forward-only Laravel migrations after a verified backup and reconciliation plan.

The legacy connection defaults to read-only in two layers:

1. `SET SESSION TRANSACTION READ ONLY` is applied when MariaDB/MySQL connects.
2. Laravel rejects every legacy statement except `SELECT`, `SHOW`, `DESCRIBE`, and `EXPLAIN` before execution.

Use a database account granted only `SELECT` in every shared or production-like environment. The application guard is defense in depth, not a replacement for database privileges.

## Authentication interpretation

Legacy staff and contacts are separate identities, so Laravel uses separate `staff` and `client` session guards. No `remember_token` column exists. The insecure serialized legacy auto-login cookie is not consumed by Laravel; a signed one-time handoff or a new Laravel remember-token store is required before authentication cutover.

Legacy password hashes currently begin with `$2a$`. PHP 8.4 reports this historical phpass bcrypt variant as an unknown algorithm, so Laravel's strict bcrypt verifier rejects it. `LegacyPasswordVerifier` now verifies `$2a$`, `$2b$`, and `$2y$` hashes through the platform `crypt` implementation with constant-time comparison, while malformed or unsupported hashes fail as invalid credentials instead of causing HTTP 500.

The local Laravel runtime now points to the writable `mediacreative_laravel` clone. Automatic password rehashing is intentionally deferred so authentication never changes a password as a side effect; password reset and initial password setup write Laravel-native hashes explicitly.

Laravel now owns standard password authentication at the existing URLs:

- Clients: `GET|POST /authentication/login`, with `/login` and `/clients/login` compatibility entry points.
- Staff: `GET|POST /admin/authentication`.
- Authenticated placeholders: `/client-area` and `/admin`.
- Logout: `POST /logout` and `POST /admin/logout`.

Login attempts are limited to five per minute for each normalized email and IP combination. Authentication errors do not disclose whether an email exists; inactive accounts retain the legacy inactive-account distinction. Successful logins regenerate the session and populate the legacy session identifiers needed by later parity work.

Laravel owns password recovery for clients and staff at the original `/authentication/forgot_password` and `/admin/authentication/forgot_password` URLs. Reset links retain the legacy `{staff}/{userid}/{token}` shape, use the existing token columns, expire after one hour, and clear the token transactionally. Existing `/authentication/set_password/{staff}/{userid}/{token}` invitation links remain valid for 48 hours. Password changes retain the original activity descriptions and send an account change notice. Responses are deliberately generic to prevent account enumeration, reset requests are limited to three per minute, and new passwords require at least eight characters. Production must configure a working mail transport before cutover.

Staff email and Google Authenticator challenges now stay in Laravel at `/admin/authentication/two_factor/{email|app}`. Email codes preserve the legacy storage format and one-hour lifetime; app codes use `pragmarx/google2fa` 9.1 and decrypt existing CodeIgniter AES-128-CBC/HKDF/HMAC secrets with `LEGACY_ENCRYPTION_KEY`. Challenge attempts are session-bound, limited to five per minute, compared safely, audited on failure, and only establish the staff guard after successful verification.

Successful staff and client login now updates `last_ip` and `last_login` and records the original activity description when the dedicated legacy write cutover is enabled. Remembered login and per-controller permission mapping remain pending. Laravel intentionally does not consume the insecure serialized legacy auto-login cookie.

The `staff.can:{capability},{feature}` middleware reproduces the legacy authorization rule: administrators bypass capability checks, while other staff require a matching row in `staff_permissions`. It also supports capability-only checks for legacy extensions with globally unique capability names. Migrated admin routes must opt into this middleware with the exact legacy feature and capability pair; no blanket route access should be inferred from successful staff authentication.

## Migrated reference-data domains

The customer directory now reads the existing `clients`, `contacts`, `customer_admins`, and customer-group tables at `/admin/clients` and `/admin/clients/client/{id}`. Global `view customers` permission shows all customers; staff without it see only assigned accounts, matching the original list and profile access rules. Create, edit, status change, deletion, and profile tabs remain on CodeIgniter until their workflows are migrated.

Laravel now implements the currency and tax screens at `/admin/currencies` and `/admin/taxes`. Both retain the legacy table and column names and require a legacy administrator account; production ownership transfers only when their routes are cut over.

Currency behavior preserved:

- Uppercase ISO codes, symbols, separators, and symbol placement.
- Existing base-currency restriction once transactions reference the current base.
- Protection against deleting the base or any referenced currency.
- Cleanup of the legacy `items.rate_currency_{id}` column when it exists.
- Legacy-compatible activity-log descriptions.

Tax behavior preserved:

- Unique names, two-decimal rates, and the legacy prohibition on `|` in names.
- Expense-used taxes cannot be edited.
- Referenced taxes cannot be deleted.
- Serialized `default_tax` option values are updated safely with object deserialization disabled.
- Legacy-compatible activity-log descriptions.

Contract-type management is implemented at `/admin/contracts/types` and preserves:

Staff Contracts now has a Laravel register at `/admin/contracts` and legacy-shaped detail URLs `/admin/contracts/contract/{id}`. It supports subject/customer search, type and status filters, active/expired/trash counts, customer/project/type relationships, sanitized terms, notes, comments, renewal history, and attachment metadata/download. Downloads require contract visibility and a canonical local path under Laravel's private `storage/app/private/attachments/contracts/{id}`; the CodeIgniter uploads directory is not read by this route. Staff with `view_own` see only contracts they created, including on direct detail/download URLs. Contract attachment upload/delete now use Laravel private storage with MIME/extension/size validation, an edit permission check, ownership/admin deletion, transactional metadata, and a recoverable trash copy. `CONTRACT_ATTACHMENT_WRITES_ENABLED` defaults to false pending hook parity and operational review. Contract notes can be created, edited, and deleted under `CONTRACT_NOTE_WRITES_ENABLED`; this is false in `.env.example` and enabled only on the isolated local clone. The legacy `notes` table, line-break storage format, and `default_timezone` option for new timestamps are retained; edit/delete require the note author or an administrator, and all writes recheck contract visibility. Notes are limited to 10,000 characters and the legacy note hook points are not executed, so installations with dynamic hook listeners need a parity review before enabling the switch elsewhere. Contract comments remain read-only because legacy comment creation sends customer email/SMS. Merge-field substitution, PDF generation, contract creation/edit/renewal, signatures, email, client signing, reminders, hooks, and exports remain legacy-owned. The original database and schema were not changed.

Customer Contracts now has Laravel routes at `/clients/contracts`, `/clients/contract/{id}`, and `/clients/contract/{id}/attachments/{file}/download`. Every request checks an active contact with Contracts permission (ID 3), same-company ownership, `not_visible_to_client=0`, and `trash=0`; attachment downloads additionally require customer-visible metadata and a canonical file in Laravel private storage, with private no-store caching. Contract terms are HTML-purified; internal staff notes, comments, and renewals are not loaded into customer views. This is read-only: hash-link access, signing/identity confirmation, customer comments, and contract PDF generation are still pending parity work. No original database mutation was made.

Customer Estimates and Proposals have Laravel read-only routes at `/clients/estimates`, `/clients/estimate/{id}`, `/clients/proposals`, and `/clients/proposal/{id}`. Estimates require active contact permission ID 2 and `clientid` ownership. Proposals require permission ID 4 and are scoped to that customer or its linked lead; draft suppression options apply to list and direct detail URLs. Both views show items, tax and totals using the existing sales presentation. Customers can view or download private A4 PDFs for visible estimates and proposals; both routes recheck ownership and draft suppression, remote resources/PHP/JavaScript are disabled, and proposal HTML is purified before rendering. Estimate currency ID `0` falls back to the configured default currency. Unlike the legacy ungrouped proposal filter, Laravel groups the customer/lead ownership predicates before applying draft exclusion so a linked-lead draft cannot bypass that setting. Public hash-link access, accept/decline/signature flows, selectable items, comments, conversion to invoice, hooks, and email remain pending; no financial writes were enabled.

- The existing `contracts_types` table and `/admin/contracts/type` manage endpoint.
- Administrator-only list, create, update, and delete access.
- Linked-contract counts without per-row queries.
- Protection against deleting a type referenced by `contracts.contract_type`.
- The original activity-log descriptions, including the legacy `Contract Deleted` wording on type deletion.

Department management is implemented at `/admin/departments` and preserves:

- The existing department, ticket, staff, and staff-department table relationships.
- Administrator-only create, update, delete, email-availability, folder-listing, and mailbox-test endpoints.
- Ticket reference protection and the original department activity-log descriptions.
- CodeIgniter 3 AES-128-CBC/HKDF/HMAC credential compatibility through `LEGACY_ENCRYPTION_KEY`.
- Blank-password updates preserving the existing encrypted mailbox password.
- Duplicate staff/department email and Gmail app-password warnings.

As a security improvement, encrypted mailbox passwords are never rendered into HTML. Editing a department uses a blank password field; leaving it blank retains the saved credential. Mailbox tests can use that saved credential server-side without returning it to the browser.

Finance setup now also includes payment modes at `/admin/paymentmodes` and expense categories at `/admin/expenses/categories`:

- Payment modes preserve active, PDF visibility, default selection, invoice-only, and expense-only flags.
- Payment-mode deletion checks both `invoicepaymentrecords.paymentmode` and `expenses.paymentmode`.
- Expense-category deletion remains blocked by `expenses.category` references.
- The `staff_members_create_inline_expense_categories` option still permits non-admin staff to create categories from expense forms and receive the legacy JSON response shape.
- Multi-line descriptions retain the legacy `nl2br_save_html` storage behavior while all administration output remains escaped.
- Status changes and deletes use CSRF-protected POST/DELETE routes instead of legacy GET mutations.

The legacy `change_payment_mode_show_to_client_status` method is not recreated because the authoritative `payment_modes` schema has no `showtoclient` column and no current view calls that endpoint. Reintroducing it would require an unauthorized schema change.

Support setup is implemented under `/admin/tickets` for priorities, statuses, services, and predefined replies:

The staff ticket directory and conversation are available at `/admin/tickets` and `/admin/tickets/ticket/{id}`. Non-staff eligibility and assigned-department visibility follow the existing database options. Numeric status/customer URL filters and the configured reply order are supported. Merged child tickets remain directly viewable but are omitted from the directory. Attachment metadata is shown; downloads require staff and department authorization and a canonical file in Laravel's private `storage/app/private/attachments/tickets/{id}`. The CodeIgniter upload folder is not read at runtime. This tightens the original `Download::file` behavior, which allowed any logged-in staff member to download a ticket attachment without repeating the department check. The clone contains no physical old ticket binaries, so old metadata remains unavailable until files are separately supplied for private import. New tickets and staff replies now accept up to the configured maximum of safe MIME/extension-validated 10 MB attachments under the default-off `SUPPORT_TICKET_ATTACHMENT_WRITES_ENABLED` switch. Ticket/reply attachment metadata is transactional, and private files are removed on database failure. Admins, or non-admin staff explicitly allowed by `allow_non_admin_staff_to_delete_ticket_attachments`, can move attachments into recoverable private trash before metadata deletion. Ticket creation or reply writes must also be enabled for the corresponding upload. Ticket message HTML is purified on display; safe rich text renders while scripts are removed, although the complete legacy layout is not yet visually equivalent. Ticket status changes and internal-note create/update/delete use the cloned tables when write-cutover is enabled. Notes retain the `nl2br` storage format, author ownership on deletion, and no-email behavior. Customer replies, outbound mail, piping, notifications, merge, dynamic hooks, and cron effects remain unported; this page is not a complete support-module replacement.

- Priority and service deletion remain blocked while referenced by tickets.
- Deleting an unused priority clears `email_piping_default_priority` when it points to that priority.
- Default ticket statuses cannot be deleted; non-default statuses retain color and ordering fields.
- The shared `staff_members_save_tickets_predefined_replies` option continues to authorize non-admin inline creation of services and predefined replies.
- Inline service/reply endpoints preserve their legacy JSON response contracts.
- Predefined reply HTML is purified using `ezyang/htmlpurifier` 4.19.1 before storage and again before administration preview rendering.
- Legacy activity-log descriptions, including their historical punctuation, are retained.

Lead setup is implemented at `/admin/leads/sources` and `/admin/leads/statuses`:

The staff Leads directory is available at `/admin/leads`, with legacy `/admin/leads/index/{id}` detail URLs, status/source filters, search, status counts, assignment, notes, and activity. It reads cloned legacy tables without altering their schema. Staff-only and per-lead visibility rules (`view` permission, assigned, creator, or public) apply to list, detail, lead edits, note/reminder writes, and attachment actions. Core lead create/edit uses `/admin/leads/create` and `/admin/leads/index/{id}/edit` behind `LEAD_RECORD_WRITES_ENABLED=false` plus the global clone write gate. It validates status, source and active assignee, rechecks visibility under the lead row lock, and requires acknowledgement when assignment notifications would be omitted. Active lead custom fields and tags now save in the same transaction as the core record and legacy activity, using the original `customfieldsvalues`, `tags` and `taggables` tables. Required fields, choices, field IDs and field-definition changes are checked; admin-only fields are hidden from other staff. Creation fails closed when a required admin-only field is unavailable. Tag definitions are retained when a lead removes a tag; up to 20 comma-separated tags of at most 100 characters each are accepted. These Laravel routes use HTML forms and redirects rather than the legacy AJAX lead modal. The detail page lists the latest 100 attachments and reminders. Local downloads require a canonical file beneath Laravel's private `storage/app/private/attachments/leads/{id}`; external links, missing files, traversal, and escaping symlinks are unavailable. Lead reminder create/edit/delete forms exist behind `LEAD_REMINDER_WRITES_ENABLED=false`; the local `.env` does not enable them. They retain the reminder table, legacy timezone, creator/admin edit/delete rule, notified-reminder edit lock, and activity records. New reminders require an active staff recipient and a future time. Delivery still depends on unported cron notifications, mail, SMS, and hooks; do not enable reminder writes for operational use. Lead note CRUD remains behind `LEAD_NOTE_WRITES_ENABLED` (enabled only on the isolated clone); contacted timestamps update `leads.lastcontact` and add legacy activity transactionally. New note timestamps use the legacy `default_timezone`; author/admin edit/delete applies. Note size is capped at 10,000 characters and dynamic legacy hooks are not executed. The `/admin/leads/index/{id}/convert` form and transaction now cover the core Lead-to-Customer conversion behind `LEAD_CONVERSION_WRITES_ENABLED=false` and the global clone write gate. It creates a customer and primary contact, hashes the password, applies default contact permissions, optionally copies notes/consents, sets converted status/date/link and logs activity. Populated lead custom fields now offer five explicit per-field destinations: customer custom field, whitelisted customer column, whitelisted contact column, contact custom field, or skip. The action requires a mapping for every populated field, rechecks source definitions under the transaction, reuses compatible named destination fields or creates them with metadata, and rolls back on invalid values, hidden/inactive fields or incompatible destinations. Arbitrary database-column mapping and country-code conversion are intentionally unavailable. It still fails closed for inaccessible customer assignment and GDPR delete-after-conversion. Matching unowned email tickets and replies are transferred to the new contact within the same transaction; tickets owned by another customer remain untouched. Users must acknowledge that outbound email and module hooks are not processed. Full conversion parity, Kanban, email integration, exports, assignment email/realtime notifications and remaining hooks remain pending; this slice is not production-equivalent.

Lead local attachment upload and deletion are implemented behind `LEAD_ATTACHMENT_WRITES_ENABLED=false` (also disabled in the local `.env`). Upload accepts one file up to 10 MB, requires both MIME and extension validation plus the cloned `allowed_files` database option, and writes safe randomized names to Laravel's private `storage/app/private/attachments/leads/{id}`. File metadata, lead activity, and database notifications for other active assigned/creating staff are transactional; failed database writes remove the new file. Delete requires the uploader or administrator and moves the private file to `storage/app/private/attachment-trash/leads/{leadId}` for recovery before deleting metadata. Direct HTTP access to the old `uploads/leads` folder correctly remains 403; Laravel's authenticated attachment route serves private files instead. This clone currently contains no binary files in the old Leads or Contracts upload folders, so pre-existing metadata without a private binary remains unavailable; no original/legacy file is silently copied or served. External/cloud attachments, multiple-file batch upload, ZIP export, Pusher realtime notification, and attachment hooks remain unmigrated. The feature flag must stay off until those integration differences and operational recovery/retention policy are accepted.

Because the clone lives under Apache `htdocs`, `laravel/.htaccess` now denies direct HTTP requests to everything except `laravel/public/`. The clone root `/mediacreative-laravel-migration/` redirects to Laravel's public front controller. Local HTTP checks returned 403 for `laravel/composer.json`, `laravel/.env`, and `laravel/vendor/autoload.php`, while the Laravel login page returned 200. Production deployment must set its document root directly to `laravel/public/` and verify equivalent denial rules independently; these local checks do not certify production safety.

- Sources and statuses retain their original tables, URL families, activity descriptions, colors, and ordering.
- New statuses receive the legacy `#757575` fallback color and next sequential order when neither is supplied.
- Deletion checks both live leads and the lead email-integration configuration.
- Deleting unused configured defaults clears `leads_default_source` or `leads_default_status`.
- `staff_members_create_inline_lead_source` and `staff_members_create_inline_lead_status` independently preserve non-admin inline creation and JSON response behavior.
- The legacy list does not expose deletion for `isdefault` statuses, while the underlying historical model permits deletion when no database reference exists; Laravel preserves both behaviors.

Customer-group management is implemented at `/admin/clients/groups`:

- Group definitions remain in `customers_groups`; customer memberships remain in the historically named `customer_groups` pivot table.
- Eloquent relationships map the existing `clients.userid`, `groupid`, and `customer_id` keys without schema changes.
- `staff_members_create_inline_customer_groups` preserves non-admin inline creation and its JSON response.
- Group deletion transactionally removes all memberships and emits the typed `CustomerGroupDeleted` event as the Laravel replacement for `customer_group_deleted`.
- `SyncCustomerGroups` applies only membership differences and is ready for the customer create/edit migration slice.
- Original customer-group activity descriptions are retained exactly.

Staff-role management is implemented at `/admin/roles`:

- Listing and form access require the exact legacy `view` capability for `roles`; create, edit, and delete are independently authorized, with the administrator bypass retained.
- Role capability maps remain PHP-serialized in `roles.permissions`, using object-safe deserialization and an allow-listed capability registry.
- Core capabilities and active Goals, Surveys, and e-Invoice module capabilities reproduce the registrations found in the uploaded application.
- The optional “update staff permissions” operation replaces `staff_permissions` rows for every assigned member, including the legacy exclusion of lead permissions for non-staff identities.
- Deletion remains blocked while any `staff.role` row references the role, and assigned staff are displayed without per-row queries.
- Legacy role activity-log descriptions, URLs, and module activation checks are preserved; mutation endpoints now use CSRF-protected POST/DELETE requests.

Announcements are implemented across `/admin/announcements` and `/clients/announcements`:

- Administrators can create, edit, and delete announcements; all staff can list audience-eligible notices, and staff members can view or dismiss them.
- Customer contacts can list, view, and dismiss announcements marked for clients using the original URL family.
- Names, dates, author visibility, staff/client visibility flags, activity-log descriptions, and deletion of associated `dismissed_announcements` rows are preserved.
- Rich-text messages are purified before storage and again before raw Blade rendering. Legacy names and summaries remain escaped.
- `AnnouncementCreated`, `AnnouncementUpdated`, and `AnnouncementDeleted` are typed replacements for the legacy announcement lifecycle hooks. No installed module registers listeners for the old hooks.
- Dashboard feeds show undismissed announcements, and successful login initializes all audience-visible announcements except the latest as dismissed once announcement writes are enabled.
- Dismissals are idempotent in Laravel, preventing duplicate rows when a request is retried.

The legacy direct-detail endpoints exposed announcements even when their audience flag was disabled. Laravel returns 404 for those unauthorized staff/client direct-ID requests; administrators retain full preview access. This is an intentional authorization correction rather than preserving an information-disclosure flaw.

Knowledge-base management is implemented across `/admin/knowledge_base` and `/knowledge-base`:

- The legacy `knowledge_base_groups` schema, ordering, active state, color, descriptions, and slug-generation behavior are preserved.
- View, create, edit, and delete operations use the corresponding `knowledge_base` staff capabilities.
- Group deletion remains blocked while `knowledge_base.articlegroup` references the group.
- Original group activity-log descriptions are retained and all mutations use the write cutover gate.
- Article create, edit, delete, status, filtering, preview, JSON lookup, and Kanban ordering retain the legacy URL family and exact activity-log descriptions.
- Public and authenticated-client category, search, and article routes honor `use_knowledge_base` and `knowledge_base_without_registration`, exclude internal/inactive articles, and preserve staff preview access.
- Article HTML is purified before storage and again before raw Blade rendering; subjects, group names, summaries, and descriptions outside the rich-text body remain escaped.
- Related-article selection retains the original five-article limit and its separate customer/internal audience behavior.
- Feedback retains the historical `knowedge_base_article_feedback` table name and one-vote-per-article/IP/24-hours rule.
- View tracking retains the one-view-per-article/hour behavior, excludes staff and Bitly validation requests, and cleans up with feedback when an article is deleted.
- Group status, color, and ordering endpoints and article status/ordering endpoints are CSRF-protected POST requests under the existing URL family.

The old GET endpoints that changed or deleted data were intentionally replaced with CSRF-protected POST/DELETE forms at the same URL families. This is a security correction: bookmarks or crawlers can no longer trigger mutations.

Writes are disabled by default. A domain cutover requires both values below and must happen only after CodeIgniter routes for currencies and taxes stop accepting writes:

```dotenv
LEGACY_DB_READ_ONLY=false
LEGACY_WRITES_ENABLED=true
```

Leaving either safety switch in its default state returns HTTP 503 for all migrated setup-domain mutations while keeping their index pages read-only.

## Setup

Requirements:

- PHP 8.3 or newer (PHP 8.4 is the verified local runtime).
- Composer 2.2 or newer.
- Node.js and npm for Vite assets.
- PHP extensions: Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, PDO MySQL, Session, Tokenizer, and XML.
- PHP IMAP is additionally required for department mailbox connection tests and folder discovery.
- MySQL or MariaDB for legacy compatibility; SQLite is used by default for Laravel foundation metadata and tests.

Install and run:

```bash
cd laravel
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install
npm run build
php artisan optimize:clear
php artisan test
php artisan serve
```

Configure the legacy read-only connection in `.env` when live parity checks are needed:

```dotenv
LEGACY_ENABLED=true
LEGACY_DB_READ_ONLY=true
LEGACY_WRITES_ENABLED=false
LEGACY_ENCRYPTION_KEY=
LEGACY_DB_HOST=127.0.0.1
LEGACY_DB_PORT=3306
LEGACY_DB_DATABASE=
LEGACY_DB_USERNAME=
LEGACY_DB_PASSWORD=
LEGACY_DB_PREFIX=tbl
LEGACY_DB_CHARSET=utf8
LEGACY_DB_COLLATION=utf8_general_ci
```

Never place real credentials in `.env.example` or commit `.env`.

### Local migration database

On the verified XAMPP development environment, `mediacreative_laravel` was created with `utf8` / `utf8_general_ci` and populated from `mediacre_account` using a transactional full dump. The clone contains the same 231 tables and application data. The source database was not dropped, altered, or selected as Laravel's writable connection.

Local `.env` uses:

```dotenv
LEGACY_DB_READ_ONLY=false
LEGACY_WRITES_ENABLED=true
LEGACY_DB_DATABASE=mediacreative_laravel
```

`.env.example` deliberately retains read-only defaults and empty credentials for safe fresh installations.

For any production deployment, provide a real `MAIL_MAILER` transport with valid `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, and `MAIL_FROM_ADDRESS`; the local `MAIL_MAILER=log` setting only writes password reset links and two-factor codes to Laravel logs. Set `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, and a dedicated database account before production validation. This application is not yet approved for a full production cutover because the remaining business domains listed above are still owned by CodeIgniter.

## Verification

```bash
php artisan migration:inventory
php artisan migration:inventory --json
php artisan route:list --except-vendor
php artisan migrate:status
php artisan test --compact
composer validate --strict
composer audit
npm run build
```

For each migrated domain, compare authorization, validation, row counts, calculations, URLs, redirects, emails, queued work, files, and database side effects against CodeIgniter before transferring route ownership.

## Architectural changes

- CodeIgniter service-locator calls are replaced by constructor or method injection.
- Models map legacy keys and timestamps explicitly instead of renaming the schema during parity work.
- Global permission helpers are being replaced by route middleware, policies, and the typed capability registry; role administration now uses that registry.
- Payload-mutating hooks will become typed synchronous pipelines; post-commit side effects will become events/listeners or queued jobs.
- The monolithic cron process will become named scheduled commands and idempotent jobs with overlap protection.
- New views use Blade, escaped output, CSRF protection, named routes, and Vite. Legacy UI behavior should be preserved during migration rather than redesigned.
- The shared admin Blade layout now follows the legacy Perfex white topbar, left sidebar, light content canvas, compact panel styling, and mobile sidebar pattern. The dashboard shows real read-only invoice, lead, project, task, todo, and announcement data from the cloned legacy database; it does not fabricate widget values. Non-admin users do not receive global financial/project totals. The customer detail page also has a legacy-style left profile navigation and white content panels. Menu entries for modules not yet migrated are visibly disabled rather than pointing to unrelated setup pages.
- Customer profile creation and updates now use the original `/admin/clients/client` URL family with validated company/profile fields, transactional group synchronization, creator assignment for staff without global customer visibility, and legacy-format activity logs. Mutations require both `LEGACY_WRITES_ENABLED=true` and `LEGACY_DB_READ_ONLY=false` and target only the configured Laravel database clone. Contact create/edit (including contact custom fields), address changes, and customer custom-field edits are separately opt-in, but this remains a bounded profile slice: contact email/hooks, customer files, and other tabs still require parity work.
- Projects now have an Eloquent model and directory/overview at the legacy admin URLs, with `view,projects` or project-membership visibility. Staff-private project notes are shown only to their author; author-only create/edit/delete is gated by `PROJECT_NOTE_WRITES_ENABLED=false` and the global clone write gate. Project discussions and replies are listed at `/admin/projects/view/{id}/discussions`, scoped to staff who can view the project. Internal discussion creation and staff replies are gated by `PROJECT_DISCUSSION_WRITES_ENABLED=false` plus the global clone write gate. Customer-visible discussions are read-only; Laravel deliberately cannot write them until legacy customer email and notification side effects are migrated. The new internal actions log project activity and require explicit acknowledgement that email/notifications are absent. Rich HTML input is reduced to plain text. Project files have a paginated list and authorized local download from Laravel private storage; external references, symlinks, and missing physical files are not downloadable. Attachments/threaded replies, edit/delete, modules, project records, customer-visible file sharing, thumbnails, finance and notifications still require parity work. This is not a production project cutover.
- Customer Projects now has Laravel routes for `/clients/projects`, `/clients/project/{id}`, and scoped shared files. The list defaults to legacy active statuses 1–3 and allows explicit status 1–5 filters; direct project detail remains available for finished/cancelled projects. Every route requires an active contact with Projects permission ID 6 and same-company ownership. Files additionally require the project's serialized `available_features.project_files` flag, customer-visible file metadata, and a canonical file under Laravel private storage. Serialized settings are decoded with PHP classes disabled and fail closed if missing or malformed. External/symlink/missing files are not downloadable. Staff notes are not loaded. Other customer project tabs and write actions remain pending; no original database mutation was made.
- Customer project milestones, tasks, activity, and discussions/comments are now read-only Laravel routes beneath `/clients/project/{id}`. Milestones require both `available_features.project_milestones` and `view_milestones`, exclude `hide_from_customer=1`, and reveal descriptions only when `description_visible_to_customer=1`. Tasks require both `available_features.project_tasks` and `view_tasks`, `visible_to_client=1`, and either an uncategorized or customer-visible milestone; list and direct detail apply identical restrictions. Checklist and comments appear only when their respective `view_task_checklist_items` and `view_task_comments` settings are enabled. Task rich descriptions are purified and comments escaped. Task attachment delivery and customer task writes remain unported. Activity requires both `available_features.project_activity` and `view_activity_log` plus `visible_to_customer=1`. Discussions require `available_features.project_discussions` plus `show_to_customer=1` on list and direct detail; regular comments and discussion HTML are purified before rendering. Missing or malformed settings fail closed. Milestone writes, discussion replies, uploads, timeline translation/hook formatting, and other project tabs still need parity work.
- Customer project Invoices, Estimates and Contracts now have read-only `/clients/project/{id}/{kind}` lists. Each requires Projects contact permission, matching customer/project ownership, its own contact permission and `available_features.project_{kind}`. The invoice and estimate lists honor the legacy client-area draft exclusion options; contracts omit customer-hidden and trashed rows. Links open the existing authorized Laravel document detail routes. Payment, acceptance, conversion, document write, notifications and extension-hook parity remain pending.
- Customer project Proposals and Tickets now have read-only `/clients/project/{id}/proposals` and `/clients/project/{id}/tickets` lists. Proposal visibility follows the legacy customer-or-originating-lead relationship, project ID, contact permission, feature flag and draft exclusion option. Ticket visibility follows customer/project ID, Support permission, feature flag, merged-ticket exclusion and `only_show_contact_tickets` for non-primary contacts. Links use the existing independently authorized Laravel detail routes. Ticket submission, project-tab-specific replies, proposal acceptance and their notification/hook parity are not provided by these lists.
- Tasks now have Eloquent models and directory/detail at `/admin/tasks` and `/admin/tasks/task/{id}`. Non-global viewers see only assigned, followed, staff-created, or public tasks; project members additionally see all project tasks only when the legacy `show_all_tasks_for_project_member` option is enabled. Name/status/project filtering and assignee/follower, checklist, and comment display are available. Description, checklist and comment text is escaped rather than rendering the legacy rich HTML; attachment comments are labeled unavailable because file delivery has not been migrated. Status transitions, staff comments, and checklist add/toggle now write transactionally behind `TASK_ACTIVITY_WRITES_ENABLED=false` by default plus the global clone write gate. Status completion closes open timers and project activity is recorded. The legacy notification and extension-hook paths are not yet ported; status/comment forms require explicit acknowledgement of missing notifications. Task creation/editing, priority changes, attachments, full timer workflows, notifications, and hooks remain pending, so this is not a production task cutover.
- Sales now opens a read-only invoice workspace at `/admin/invoices` and `/admin/invoices/list_invoices/{id}`. It uses the legacy two-column list/preview pattern: permission-scoped status cards, paginated rows with active selection, merge-candidate context, billing snapshot, item amounts, total/balance, payment and credit sections, plus an Activity Log of the latest 20 entries from the original `sales_activity` table. The activity query is bounded but that legacy table lacks an invoice composite index; measure it on realistic MySQL data before production cutover. Additional serialized activity payloads are deliberately not decoded or rendered; common descriptions are translated, other keys are humanized. The merge list shows only invoices already visible to that staff member and is hidden while list filters are active. Legacy `view`/`view_own` invoice permissions and the `allow_staff_view_invoices_assigned` sales-agent option scope both list and direct detail access. Number formatting follows the four legacy formats and draft label using `number_padding_prefixes`; money output uses the linked currency's symbol and separator settings. Stored note, terms and item descriptions convert legacy line breaks to plain text before Blade escaping, so arbitrary rich HTML and extension output are not reproduced. Status totals are all-time visible records, not year-filtered; the year label is intentionally `All years`. Authorized `/admin/invoices/print/{id}` and `/admin/invoices/pdf/{id}` views share invoice data without modifying records. The latter generates a private, server-side A4 PDF; `?download=1` returns an attachment. It is a standalone Laravel/Dompdf rendition, not the legacy TCPDF theme or module-hook pipeline. Visual QA against the authenticated legacy page and unavailable action/tab behavior remain pending, so this is not pixel-perfect or production parity. Invoice document writes, credit application, emails, recurring processing, and financial extension hooks have not been cut over; credit-note refund mutations are isolated behind a separate disabled-by-default switch described below.
- The invoice workspace now scopes its shell styling to the Perfex reference while retaining the pinned Adminator asset bundle; its profile, brand, split panes, tab strip and preview controls follow the supplied screenshots more closely. The preview uses in-panel, hash-addressable tabs for payments, applied credits, related tasks, activity, staff-scoped reminders, invoice notes, tracked emails, and view tracking, all read from the cloned legacy schema with bounded queries. The task list applies existing task visibility rules; direct invoice visibility is checked before any related query. The PDF menu offers inline, new-tab, download, and browser-print access to the authorized Laravel PDF. Remote assets, embedded PHP and PDF JavaScript are disabled. Invoice create/edit/send and More-menu mutations remain disabled. Manual payment and batch-payment controls are available behind the payment cutover switch described below. This is partial visual/read-only parity, not complete legacy tab/action functionality or production readiness. Pixel-level browser comparison against an authenticated legacy session remains outstanding.
- Invoice Notes now supports add, edit, and delete on the cloned legacy `notes` table with invoice-row authorization, note-owner-or-admin mutation checks, CSRF-protected forms, bounded input, and the legacy newline storage format. The route requires `LEGACY_WRITES_ENABLED=true`, `LEGACY_DB_READ_ONLY=false`, and the additional `SALES_INVOICE_NOTE_WRITES_ENABLED=true` gate; all default to off. No installed listener for the legacy note hooks was found in this clone, but dynamically installed modules may rely on `create_note_data`, `note_created`, `before_update_note`, `note_updated`, `before_delete_note`, or `note_deleted`; these are not emitted by Laravel yet. Do not enable this slice in production until extension parity is checked. Invoice financial writes, reminders, mail, legacy PDF customization/hooks, and recurring processing remain unported.
- Existing local invoice attachments now appear in a bounded Attachments tab and can be downloaded from `/admin/invoices/attachments/{invoice}/{attachment}` only after invoice visibility and file ownership checks. Files are served from Laravel private storage, and downloads are private/no-store. External storage records are labeled but their URLs are not fetched or proxied. Customer visibility change, email inclusion, and attachment hooks are still legacy-owned; do not present this as full file-management parity.
- Payment records have a read-only directory and detail at `/admin/payments` and `/admin/payments/payment/{id}`. Staff with global `view,payments` access can browse all records; otherwise records are limited to invoices they created with `view_own,invoices` or invoices assigned to them when `allow_staff_view_invoices_assigned=1`. Unlike the old payment detail endpoint, direct URL access repeats this row-level filter; this is an intentional security tightening. Manual create/edit/delete and atomic batch recording are implemented behind `SALES_PAYMENT_WRITES_ENABLED=true` plus the existing legacy write switches. They lock invoice rows, account for applied credits using integer cents, update status and audit records, reject overpayment and duplicate nonempty transaction references, and use session submission tokens to suppress repeated form submissions. Batch invoices lock in ascending ID order and roll back together. Draft/cancelled invoices and gateway mutations are rejected. The UI requires explicit suppression of customer receipt emails. Private authorized payment receipt PDFs are available without enabling writes; internal notes are excluded. Automatic customer/staff emails, SMS, notifications and legacy payment/status hooks remain pending. No statically registered payment hook listeners were found in the installed modules, but dynamic integrations and MySQL concurrency still require verification before production activation. Form-token protection is session-scoped, not a durable cross-session idempotency ledger. Receipt PDF rendering is a Laravel rendition, not legacy TCPDF customization parity.
- Estimates now have a read-only directory and detail at `/admin/estimates` and `/admin/estimates/list_estimates/{id}`; proposals use `/admin/proposals` and `/admin/proposals/list_proposals/{id}`. Both use legacy `view`/`view_own` permissions and their separate assigned-visibility options, including direct-ID checks. They display stored totals, item taxes, statuses, dates, recipients, and document numbers without rewriting stale formatted-number rows. Proposal currency `0` falls back to the base currency. Customer-authenticated detail/PDF routes preserve ownership, linked-lead, and draft visibility checks. Legacy-shaped public `/estimate/{id}/{hash}` and `/proposal/{id}/{hash}` routes validate stored hashes and render read-only detail pages with private/no-store and noindex headers; estimate links also honor `view_estimate_only_logged_in`. Proposal HTML is sanitized. Public acceptance/decline and signatures, selectable items, staff create/edit/status changes, public PDF actions, email, reminders, files, hooks, and conversion to invoice are not active in Laravel.
- Credit notes have a directory and detail at `/admin/credit_notes` and `/admin/credit_notes/list_credit_notes/{id}`. Global `view,credit_notes` can see all; `view_own,credit_notes` is limited to `addedfrom`, including direct detail access. The page shows item taxes, credits applied to invoices, and refund records. Remaining credit follows the original total minus applied credits minus refunds formula using integer cents from stored two-decimal amounts; paginated rows use relationship sums rather than per-row queries. User-authored notes and terms are escaped. Refund create/edit/delete now have isolated Laravel routes and transactional balance/status logic, protected by `LEGACY_WRITES_ENABLED=true`, `LEGACY_DB_READ_ONLY=false`, and the additional `SALES_REFUND_WRITES_ENABLED=true` switch. All switches default to off. This is a local test slice, not approval to enable financial writes in production: legacy refund hooks, installed third-party gateway modes, module side effects, and concurrent real-MySQL parity have not been signed off. The Laravel path intentionally rejects over-refunding, invalid payment modes, and void-note mutations even where the legacy controller did not server-validate them. Creating/editing credit-note documents, applying credits, PDFs, email, and remaining financial hooks are still legacy-owned.
- Expenses now have a directory and detail at `/admin/expenses`, `/admin/expenses/list_expenses`, and `/admin/expenses/list_expenses/{id}`. The directory keeps legacy `view` versus `view_own` visibility and adds name/reference, category, customer, year, and billable filters. It displays category, customer, project, billing status, recurring indicator, taxes, payment mode, and tax-inclusive totals calculated in integer cents; the detail shows escaped notes and linked recurring children. A read-only summary on the index now reports all, billable, non-billable, paid-invoice billed and uninvoiced expenses for the chosen year/currency/customer, restricted to visible staff records. It mirrors the legacy sum-before-final-rounding behavior, including small taxable amounts; each currency is shown separately to avoid mixing denominations. Existing local receipt files are downloadable only through an authorized Laravel private-storage endpoint, and a missing file returns 404. One-off create/edit is available at `/admin/expenses/expense` and `/admin/expenses/expense/{id}` behind `EXPENSE_RECORD_WRITES_ENABLED=true` plus `LEGACY_WRITES_ENABLED=true` and `LEGACY_DB_READ_ONLY=false`; all default off. Only authorized staff may write, project must belong to the customer, invoiced/recurring records cannot be edited, and visible active custom fields and legacy activity are saved with the expense in one transaction. Required administrator-only custom fields fail closed on non-admin creation. The new form does not process recurring settings, project activity, external gateway hooks or a receipt in the same submission; receipts are handled separately on detail. A narrow expense-copy operation remains behind `EXPENSE_COPY_WRITES_ENABLED=true`; it preserves stored expense columns except ID, linked invoice and recurring parent, resets recurring history, copies nonempty visible active custom values, and writes the activity entry in the same transaction. Laravel uses CSRF-protected POST and requires source visibility. Do not enable these writes on production before checking clone-MySQL behavior and installed module dependencies. Expense delete, recurring generation, invoice conversion, reminders, PDF/export, project activity and hooks remain legacy-owned. The new UI follows the compact admin form pattern rather than claiming pixel-perfect parity with the legacy popup.

Attachment migration is now a separate one-time, dry-run-first command: `php artisan migration:import-private-attachments` previews and `php artisan migration:import-private-attachments --apply` copies linked leads, contracts, tickets, projects, invoices, and expenses from this clone only. It never rewrites source files or database rows, rejects unsafe/external paths and destination conflicts, and checks SHA-256 after every copy. The verified local run copied 7 files; 13 metadata records still have no source binary and remain unavailable. All six Laravel admin download paths now use private storage rather than the CodeIgniter uploads tree. This does not prove attachment parity for orphaned files, remote storage, or module-specific folders.
- The Laravel customer portal now lists and displays support tickets at `/clients/tickets` and `/clients/ticket/{id}`, with the original support contact permission, customer boundary, `only_show_contact_tickets` contact scope, default active statuses, sanitized conversation HTML, and authorized private attachment downloads. Customer replies use a separate `SUPPORT_CLIENT_TICKET_REPLY_WRITES_ENABLED=false` switch in addition to the global clone-write gate; the transaction rechecks ownership and permission, retains legacy status 2 (in progress), and requires acknowledgement that no email is sent. This switch is off by default. Customer ticket creation, status changes, upload, outbound email/notifications, hook/filter parity, and the other portal modules remain pending; this is not a production customer-support cutover.
- The customer invoice portal now lists customer-scoped invoices at `/clients/invoices` and shows document detail at `/clients/invoice/{id}`. It enforces the legacy invoice contact permission, the invoice's customer ID, and the `exclude_invoice_from_client_area_with_draft_status` option on list, direct detail, PDF, and attachment URLs. The read-only detail shows line items, taxes, payment/credit totals, customer note and terms; staff-only notes and activity are excluded. Customer PDF uses the existing Laravel/Dompdf rendition, with no remote/PHP/JavaScript execution; it is not the legacy TCPDF template. Only files with `visible_to_customer=1` in Laravel private storage may be downloaded. Public hash invoice links, online payment gateways, customer statements, email notifications, view tracking, and extension hooks are not yet migrated. This is not a production financial cutover.
- Visual parity is still incomplete: individual admin modules (including the customer profile editor), dashboard charts/widgets, search, notifications, settings, and legacy interactive behaviors have not yet been ported or visually regression-tested page by page. Do not treat the shared-shell change as production-ready equivalence.
- The Adminator skin is pinned as `adminator-admin-dashboard@4.3.0` in `package.json`; `resources/css/adminator.css` imports its distributed stylesheet and layers it beneath existing Tailwind utilities to avoid the package's twelve-column `.grid` selector breaking migrated forms. Scoped unlayered rules restore the official demo's dashboard component sizing after Tailwind's reset. The official logo paths are in `resources/views/components/admin-logo.blade.php`, and MIT attribution is shown in the admin footer. Demo JavaScript and static menu data were not installed because they would bypass Laravel's authorization-aware navigation. The decorative topbar search field is not yet functional and has no advertised shortcut. Staff sign-in was checked in local headless Chrome at desktop and emulated 375px mobile widths. Dashboard and invoice workspace were rendered from isolated authenticated feature-test fixtures for desktop and mobile visual smoke checks; the latest dashboard smoke test had no horizontal overflow at 375px. These are not substitutes for comparing every authenticated route against the live Adminator demo and legacy Perfex CRM. The desktop drawer releases the content gutter when collapsed, and the mobile drawer locks background scroll while open. All original customer portal assets are intentionally untouched.
- Financial writes and payment callbacks require database transactions, idempotency keys, signature verification, and golden-master tests before cutover.

## Known tooling difference

On the local XAMPP subdirectory URL, `php artisan route:cache` makes the directory-root request return HTTP 405, while other URLs work and the same cached routes serve `/` correctly through `artisan serve` or `/public/index.php`. Leave the local route cache cleared with `php artisan route:clear` until the Apache document root or PHP runtime is adjusted; confirm the root URL after any production route-cache step.

Laravel's `schema:dump` attempted to inspect stored routines and exposed an existing XAMPP MariaDB `mysql.proc` version mismatch. The schema baseline was regenerated successfully with the matching XAMPP `mysqldump` client, routine inspection disabled, and verified to contain all 231 tables, no row inserts, no definers, and no database-name reference. No server repair or `mysql_upgrade` was performed.
