# Queue operation and business-day policy

Applies to Batch 2 findings F03–F07. The application retains Laravel, Blade, SQLite and QueueService.

## Day boundary: carry unfinished work forward

The business day changes at midnight in the configured application timezone (`APP_TIMEZONE`, default `Asia/Kuala_Lumpur`). The chosen policy is **carry forward**, for all WAITING, CALLED and SERVING tickets. Closing a counter does not cancel its queue.

- `business_date` remains the original issue date. Ticket number, visitor status token, original creation time and service timestamps are preserved during carry forward.
- `queue_date` identifies the day whose operational queue contains the ticket. At a boundary it advances to today for outstanding tickets only.
- Each carried ticket receives a `ticket_carried_forward` event with the old/new queue dates, preserved status and reason `unfinished_at_business_day_boundary`.
- The ticket version increases. A pre-midnight staff form must refresh before acting; it cannot silently complete or skip changed work.
- Completed, skipped and cancelled tickets retain their final queue date and remain in history. They do not become today's workload merely because the calendar changed.
- WAITING order is original issue date, sequence number, then database ID. Carrying forward does not put yesterday's visitors behind new arrivals.
- Existing CALLED/SERVING work remains current and blocks a new call. Active services are retained until staff finish or explicitly skip them; no boundary operation silently cancels service.

Rollover runs on the first relevant queue read/write after midnight, including staff, visitor status, admin and TV endpoints. It also runs inside mutation transactions where required. There is no requirement for a scheduler to make queue operations safe. Operators can reconcile explicitly:

```powershell
php artisan queue:roll-business-day
```

The command is repeatable and only carries outstanding work forward with audit events. It does not reset records or numbering. A failed/stale mutation rolls back its transaction, including any carry-forward work in that transaction; the subsequent refreshed screen or explicit command reconciles it successfully.

## Numbering and statistics

Daily issue numbering remains based on the original `business_date`. When a new day starts, numbering advances beyond any sequence number still held by an outstanding carried ticket at that counter. For example, yesterday's active A-001 is preserved and the next newly issued number is A-002. This avoids simultaneous active tickets with the same displayed number. If no work carries forward, the normal daily restart remains A-001. Skipped numbers are intentional when a high carried number remains active.

Staff waiting/current queries, visitor position, TV state and admin workload statistics use today's `queue_date`. Today's admin total means today's workload, including carried tickets and tickets resolved from that workload. It is not a count of newly issued tickets alone. Original issue dates remain visible for carried records. Historical issue dates and existing per-day sequence uniqueness are preserved.

TV call polling returns today's call/recall events associated with today's queue. Carrying an old call forward does not turn yesterday's event into a fresh announcement. Staff may recall a carried CALLED ticket while the counter is open. Public voice generation keeps Batch 1 event/ticket/counter validation and recognizes active tickets carried into today's queue.

## Availability rules

| Operation | Active OPEN | PAUSED | CLOSED or inactive |
| --- | --- | --- | --- |
| Create a new visitor/emergency ticket | Allowed | Rejected | Rejected |
| Call next / recall / start serving | Allowed with a valid snapshot | Rejected | Rejected |
| Finish existing SERVING work | Allowed | Allowed | Allowed |
| Skip existing work | Allowed within existing permissions | Allowed | Allowed |
| Admin cancellation of WAITING/CALLED work | Allowed | Allowed | Allowed |

Pausing retains waiting order and existing state. Reopen to admit tickets or calls. Closed/inactive counters retain their outstanding work, so assigned staff can finish SERVING work or explicitly resolve it. They cannot call another ticket or start service from CALLED until reopened. Unknown status values are treated as unavailable. Existing admin-only cancellation and cross-counter permissions remain enforced.

## Staff request contract

Counter next/action forms and admin recall/skip/cancel forms submit:

```text
ticket_id
expected_status
expected_version
```

For next, the ticket is the displayed head of the waiting list. For other actions it is the displayed target. QueueService reloads and validates the ticket inside its transaction, verifies counter ownership and current/head identity where appropriate, and rejects changed state/version. Recalls increment the version even though status stays CALLED, preventing a same-status stale action from succeeding.

Cancellation reloads the ticket, checks the snapshot and allowed state, updates it and writes its audit event in one transaction. If serving or completion wins first, cancellation is rejected. If cancellation wins first, the stale serving transition is rejected. An audit-write failure rolls back the ticket update.

SQLite retains the existing `transaction_mode = IMMEDIATE` and busy timeout. Laravel's [SQLite connection implementation](https://raw.githubusercontent.com/laravel/framework/13.x/src/Illuminate/Database/SQLiteConnection.php) applies that mode only on PHP 8.4+. To cover this workspace's PHP 8.3, QueueService first performs a no-op counter-code update inside each mutation/rollover transaction. This acquires the SQLite writer lock before reading state and does not alter counter values or timestamps. Row locks are requested on engines that support them. Independent writers which bypass QueueService can violate application-level state rules.

## Visitor submission contract

Each form includes a server-encrypted `submission_key`, bound to the QR check-in record and a random visitor status secret. Refreshing an unsubmitted form keeps the same key. The existing unique `visitor_token_hash` constraint supplies database protection; no extra idempotency table is added.

Successful POSTs redirect with HTTP 303 to the original private status URL. Repeating the same posted key and payload returns the original ticket without changing sequence, QR use count or creation events. This also works after a response is lost, a counter closes or that QR expires. A changed payload with an already-used key is rejected. Unused keys still require an active QR and an available counter. Tampered keys and keys from a different QR are rejected.

The submit button disables while submission is pending; a second submit is prevented. Browser back restores controls, while the server key protects replay. After a successful submission the form allocation is retired, so deliberately opening the check-in form again can begin a new visit; retrying the original posted body still returns its original ticket. Existing QR expiry, private status access and creation throttling remain in force.

## Applying and verifying the change

The additive migration introduces `queue_date`, a monotonic ticket `version`, and nullable event metadata. It backfills queue dates from original issue dates and preserves all existing tickets, timestamps and sequence rows. Back up the SQLite file before applying it to an operational installation, then use ordinary `php artisan migrate` with dependencies/configuration installed. Do not use `migrate:fresh` or destructive demo seeding.

Run the Batch 2 feature/concurrency tests against a separate test environment. The process tests create their own temporary SQLite database; their worker refuses operational database paths. Verify stale screens, a slow-network retry and midnight behavior on real staff/visitor/TV devices before pilot use. Framework execution and browser acceptance were unavailable in the repair workspace; see [the Batch 2 report](BATCH-2-QUEUE-CORRECTNESS-2026-10-08.md) for actual results.

## Batch 5 intake, estimates and history

The availability table above remains authoritative for operating status. Additionally, `accepting_tickets=false` rejects new visitor/emergency tickets while OPEN/active counters continue calling and completing their existing queue. `tv_visible=false` only hides TV cards and announcement events; it does not change intake or operation. The migration copies prior `is_active` into the new flags and preserves operational enablement.

Recall keeps the original `called_at`; its separate recall event carries the new call time. Visitor estimates count preceding WAITING tickets using original issue date, sequence and ID; recent service samples use SERVING-to-COMPLETED duration and account for active service progress. PAUSED/CLOSED/inactive counters show no numeric wait estimate.

Admin statistics use the current `queue_date`, including carried work. History defaults to that operational day but may be filtered by original `business_date`, date, counter, status and service. Pagination/filtering does not alter today's aggregate statistics.
