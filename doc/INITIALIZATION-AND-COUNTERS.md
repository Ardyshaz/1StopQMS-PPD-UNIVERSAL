# Safe initialization and additional counters

Batch 3 — F10, F11, F12. This guide preserves the existing Laravel 13.x, Blade, SQLite and authentication model.

## Fresh installation

1. Install the dependencies required by composer.json/package-lock.json. Copy `.env.example` to `.env` only if `.env` does not exist. Configure the environment and SQLite path.
2. Generate APP_KEY **only for a new installation with an empty key**. Preserve an existing key: QR ciphertext, encrypted submission keys and private status access depend on it.
3. Create the SQLite file only if absent. Run `php artisan migrate`. Never use `migrate:fresh` on operational data.
4. Run `php artisan qms:initialize` in an interactive terminal. Supply the first administrator's name, email and confirmed password. Passwords require at least 12 characters with upper/lowercase letters and a number. Prompts hide input and refuse a visible fallback. No password CLI argument, static credential or automatic account is provided.
5. Build assets with `npm run build`, start the server, and log in at `/login` with the credentials just supplied. Verify `/admin`, A/B counters and sequences before admitting visitors.
6. Provision each staff account explicitly using the procedure below. A display officer name does not itself create a login account.

If initialization fails validation, administrator/counter/sequence writes are rolled back together. A terminal that cannot hide input must be replaced with an interactive terminal that can. Do not type passwords in shell arguments or issue trackers.

## Existing installation and repeated initialization

Back up before applying migrations. Run `php artisan migrate`, then `php artisan qms:initialize`. If any administrator already exists, the command does not ask for or change credentials. It creates only missing default A/B counters and missing sequence rows for **all** existing counters. Existing counter names, staff labels, status, intake, theme, order, passwords, sequences, settings and ticket/event history are retained.

A missing sequence resumes the highest sequence already issued by that counter **today**, including completed tickets. Existing sequence rows are never reset. Batch 2 QueueService still reserves numbers above active carried tickets when issuing a new ticket; the documented carry-forward policy remains in force.

An existing non-admin email cannot be overwritten or promoted to create the first administrator. Supply a different email. A repeated initialization does not add a second administrator or reset a forgotten password.

The repository's older `composer run setup` script unconditionally generates APP_KEY. Use it only for a brand-new installation. For an existing installation, use the explicit steps above to preserve the original key.

## Operational and demo seeding

`php artisan db:seed` invokes DatabaseSeeder and only fills missing counters/sequences. It does not create accounts, passwords or settings and does not overwrite operational values.

For an **empty disposable local/testing database only**:

```powershell
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan qms:initialize
```

DemoSeeder labels the two initial counters with demo officer names. It creates no login credentials. It rejects production and any existing data in users, counters, sequences, tickets, events, check-in tokens, materials or settings. Do not run `migrate:fresh` to satisfy this guard on an operational installation.

## Add Counter C and assign staff

1. Log in as an administrator and open Pengurusan Kaunter.
2. Use **Daftar Kaunter Baharu**. Enter code `C`, name, service category, optional officer label, status, theme and display order. A code is trimmed and uppercased **before** uniqueness validation. Existing database uniqueness also protects a competing request. Counter and sequence creation commit together; a sequence failure rolls back the counter.
3. On the host, run:

```powershell
php artisan qms:staff petugas.c@example.org C --name="Petugas C"
```

Use the actual staff email. Enter/confirm a strong password at the hidden prompts. New provisioning requires interaction; existing provisioning can be repeated with `--no-interaction`. A repeat for the same email/counter keeps all account data unchanged; a conflicting role/counter is rejected rather than reassigned. Missing counters are rejected.

4. Verify the new email in the admin directory. Log in as that staff member: the existing authentication flow redirects to `/counter/C`. Confirm another counter's portal rejects that account.
5. Generate the daily QR, take a visitor ticket for C, call/serve/complete it through `/counter/C`, and generate an emergency ticket for C in admin. Check sequencing, current/waiting statistics and TV data/recall controls.

The shared catalogue supplies ordered counters and the four existing visitor service choices to both visitor and emergency forms. The existing maximum-60-character custom service description remains valid. A counter's category describes that counter; it does not replace the ticket service choices.

## Scope and verification limits

Counter C participates in the existing TV state/call endpoints and safe renderer. This batch does not change TV visibility semantics, audio ordering, polling, availability rules or the business-day policy. Those deferred findings retain their documented status.

Automated Laravel regressions are supplied for installation, login, preservation, safe/demo seed behavior, account provisioning and Counter C lifecycle. They require vendor dependencies. The Batch 3 report records which checks actually ran; do not infer runtime success from source or syntax checks. Complete fresh/repeat setup in a separate environment and browser/LAN/TV checks before pilot approval.
