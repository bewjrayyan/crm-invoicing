# Legacy Hook Boundary Plan

## Decision

The first seam to extract is a **Legacy Hook Bridge**, followed by the action-only consumers of `after_cron_run`. Authentication, mail mutation, invoices, and payments must not be the first cut.

This decision is based on verified source behavior:

- `hooks()` returns one global `Hooks` registry (`application/config/hooks.php`).
- `add_action()` is implemented through the same filter registry as `add_filter()`.
- Filters run synchronously by priority and replace the current value with each listener result.
- Actions run synchronously by priority and may perform arbitrary side effects.
- The legacy graph places `hooks()` within two hops of authentication, mail, cron, invoices, payments, and modules.

The graph paths are mostly inferred. The boundary below is based on direct source verification, not graph inference alone.

## Verified coupling

### Authentication

Authentication dispatches synchronous lifecycle actions for:

- failed, non-existent, and inactive login attempts
- before/after staff login
- before/after client login
- before logout
- password reset and password-email events
- registration events

These flows alter session and security state. Keep them under CodeIgniter ownership until Laravel Identity supports both staff and client guards, two-factor authentication, permissions, password resets, and signed session handoff.

### Mail

Mail templates expose synchronous filters before parsing and before sending, plus actions after success/failure. Email tracking actively mutates the HTML body and writes tracking rows after send.

Mail filters are not asynchronous domain events. They must become a typed synchronous pipeline, while post-send tracking can become an after-commit listener or job.

### Cron and modules

`Cron_model::run()` performs many unrelated operations sequentially and fires `after_cron_run` only after the core workload. The following modules register direct consumers:

- Backup: `backup_perform`
- Goals: `goals_notification`
- Surveys: `surveys_send`
- Any module using `register_cron_task()`

This is the safest first executable seam because these consumers are already extension modules and do not transform the core cron payload.

### Invoices and payments

`before_invoice_added` actively normalizes dates, notes, discounts, adjustments, and form-only fields. It is part of the write contract, not an optional event.

Invoice creation updates invoices, merged documents, expenses, estimates/proposals, tasks, items, taxes, tags, custom fields, numbering, activities, and optional mail. Payment recording updates payment records, invoice status, PDFs, customer/staff mail, notifications, activity logs, and Pusher notifications.

These workflows require explicit database transactions, immutable money values, idempotency, and golden-master tests before hook replacement.

## Hook classification for Laravel

| Legacy behavior | Laravel mechanism | Execution rule |
|---|---|---|
| Payload-transforming filter | Typed pipeline / domain service | Synchronous and ordered |
| Validation filter | Validator / specification / policy | Synchronous; fail before write |
| Pre-write action | Application service callback | Inside the same transaction only when required |
| Post-write internal action | Typed domain event | Dispatch after successful commit |
| External side effect | Queued listener/job | After commit, retryable, idempotent |
| Cron extension | Scheduled command or queued job | Named lock, no overlap, single owner |
| UI/menu hook | Navigation registry / Blade component slot | Request-time, no domain writes |
| Module bootstrap | Laravel service provider | Explicit registration |

Do not introduce a new generic string-based hook bus in Laravel. Each migrated event or pipeline stage must have a named class and typed payload.

## Implementation order

### Step 1 — Observe without changing behavior

1. Produce a hook catalog containing hook name, action/filter type, priority, accepted arguments, registration source, dispatch source, and owning domain.
2. Add characterization tests for priority order, payload mutation, exception behavior, and no-listener behavior.
3. Record execution duration and failures without logging credentials or payload bodies.
4. Assign every hook one classification from the table above.

No hook should be dual-run during this step.

### Step 2 — Build Laravel contracts

Create three explicit mechanisms:

1. `LegacyHookBridge` for temporary calls into the old runtime.
2. Typed synchronous pipelines for payload mutation.
3. Typed events/listeners for notifications and other post-commit side effects.

The bridge must be one-way per use case. A request may be owned by CodeIgniter or Laravel, never both.

### Step 3 — First cut: module cron consumers

Move these jobs one at a time:

1. Goals notification
2. Survey email batches
3. Backup execution

For every job:

- add an ownership feature flag so only one runtime executes it
- use a stable idempotency key
- use `withoutOverlapping()` and `onOneServer()` where appropriate
- dispatch database-dependent work after commit
- define retry/backoff/timeout and failed-job handling
- reconcile row counts and side effects before enabling the next job

The legacy core `Cron_model` remains active during this cut. Only the migrated module consumer is disabled on the legacy side.

### Step 4 — UI/module registration

Move `admin_init`, navigation, permissions, assets, and Blade extension points into service providers and explicit registries. This step contains no financial writes.

### Step 5 — Identity lifecycle

Migrate staff/client authentication only after guard, policy, two-factor, password reset, session handoff, and audit tests pass. Login events that trigger side effects must dispatch after authentication state is committed.

### Step 6 — Communications

Replace template filters with a typed mail composition pipeline. Move email tracking into an idempotent after-send listener. Remove reliance on `$GLOBALS['SENDING_EMAIL_TEMPLATE_CLASS']`.

### Step 7 — Financial lifecycle

Migrate invoice and payment hooks last:

- request DTO normalization replaces `before_*` mutation hooks
- application services own transactions
- domain events are raised from committed state
- external mail/SMS/Pusher work runs after commit
- payment callbacks use provider event IDs for idempotency
- an outbox is used when reliable event publication is required

## Cutover gates

A hook or listener may be cut over only when:

- legacy and Laravel input/output fixtures match
- listener order and accepted arguments are documented
- synchronous mutations have typed tests
- jobs are idempotent and retry-safe
- rollback does not emit external side effects
- only one runtime owns execution
- logs and metrics identify the runtime and correlation ID
- a tested feature flag can restore legacy ownership

## First implementation slice

The Goals notification slice now has a read-only candidate report and an opt-in Laravel delivery command. Delivery writes legacy-compatible inbox rows and the goal's `notified` flag in one locked transaction; the CodeIgniter `after_cron_run` consumer yields only when the shared `goals_notification_owner` option is explicitly set to `laravel`. Laravel scheduling is disabled by default and requires the delivery switch plus global clone write gates. Notification hooks, Pusher delivery, custom module goal types, real-MySQL concurrency evidence, and a deliberate clone-only ownership transfer remain before cutover.

Do not enable real delivery during shadow mode.

