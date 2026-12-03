# LAN opening, closing, backup and recovery

Applies to Laravel 13 / PHP 8.3 / SQLite. Keep the installed APP_KEY, database and private files. Use the same application version for a recovery drill. Never run `migrate:fresh`, destructive/demo seeding, `key:generate` or `composer setup` on operational or restored data.

## Opening

1. Check the host clock/timezone (`Asia/Kuala_Lumpur`), available disk space, database integrity, and writable private storage/log directories. Confirm the previous backup succeeded and the recovery passphrase is available to the designated operator.
2. Build assets with `npm run build` when source assets change. Serve only the application's `public/` directory. Set `APP_DEBUG=false`; use private LAN firewall rules. Laragon's `.test` name is local unless office DNS supports it.
3. Set `APP_URL` and `VISITOR_BASE_URL` to the actual LAN HTTP/HTTPS origin, for example `http://192.168.1.50:8000`. Run `php artisan config:clear` after configuration changes. Do not use localhost, 127.x, ::1 or a request host as the printed QR origin. The underscore in `ppdku_cloudqms.test` is rejected by the origin validator; use a valid LAN IP/name for visitor QR links.
4. Open that URL from a real phone on office Wi-Fi, then scan today's QR. Check DNS, port, subnet and the private firewall rule if it fails. QR possession does not prove physical presence: avoid sharing QR images outside the office and rotate an exposed token.
5. Check counter assignment and staff login with real accounts. Each counter has independent **operating status**, **Terima Tiket Baharu**, and **Paparkan pada TV** controls. OPEN plus active plus intake enabled admits tickets. OPEN plus active allows calls even with intake disabled. PAUSED/CLOSED/inactive reject new calls; existing SERVING work can be completed. Hidden TV counters are omitted from the screen and announcement feed.
6. Open the real TV, activate audio explicitly, confirm one chime finishes before speech and the next call, and check Malay voice/pronunciation and volume from the seating area. The admin preview must remain silent. Check connection indicators and refresh/back navigation.
7. Check the waiting list and carried tickets before opening intake. Staff displays show the first 50 waiting tickets and an accurate total; TV shows the first three per visible counter. If too many counters are configured for the TV, select an appropriate visible subset and verify readability.

## Closing

1. Disable **Terima Tiket Baharu** while keeping counters OPEN to finish the remaining queue. Do not disable operations to drain it. Account for WAITING, CALLED and SERVING tickets explicitly; finish services or use permitted audited skip/cancel actions.
2. Unfinished work follows [the carry-forward policy](BUSINESS-DAY-POLICY.md). `php artisan queue:roll-business-day` audits carry-forward; requests also roll unfinished tickets at the next business day. Original issue date, number and service timestamps remain. Do not silently erase unfinished work or reset sequences.
3. When staff stop submitting and outstanding uploads/queue workers finish, enter maintenance and run the backup below. Keep the system in maintenance if backup fails; inspect storage and retry with a fresh output folder.
4. Check database/media/log volume and free space. Run `php artisan tts:prune` for the seven-day audio cache. Use the existing daily log channel/retention if enabled. Keep ticket/audit history and operational media until an office retention policy authorizes disposal; this repair adds no automatic history deletion.

## Backup

The bundle contains a consistent SQLite snapshot, all files under `storage/app/private`, and encrypted `.env`/APP_KEY/provider configuration plus the configured Google service-account JSON. Credentials such as `storage/keys/gcp-tts.json` are excluded from Git. Custom public assets/code/build files must be retained separately as a release package.

SQLite uses PHP's [native backup API](https://www.php.net/manual/en/sqlite3.backup.php), followed by `PRAGMA integrity_check`. Do not copy only the live `.sqlite` file while WAL/writes are active. Maintenance and stopped writers are required to keep database and media consistent together.

Configuration is encrypted with AES-256-GCM and a PBKDF2-SHA256 key (600,000 iterations, random salt/IV). The authenticated encrypted payload contains file hashes; restore verifies those hashes before writing. See [PHP's authenticated encryption API](https://www.php.net/manual/en/function.openssl-encrypt.php). Use a unique strong recovery passphrase of at least 16 characters, entered in hidden prompts. Store it separately from the bundle.

**Database/media files in the bundle are not encrypted.** Store the entire bundle outside `public/`, with restricted Windows ACLs and encrypted/offline backup media according to office policy. Unix mode 0700 does not establish Windows ACLs. Keep at least one copy on a separate device, verify checksums after copying, and retain multiple dated generations; do not overwrite the only good backup.

From the repository root, after staff and media uploads have stopped:

```powershell
php artisan down
php artisan config:clear
# Create the parent folder once if absent; choose a new dated output folder each time.
if (!(Test-Path -LiteralPath storage\backups)) { New-Item -ItemType Directory -Path storage\backups | Out-Null }
php artisan qms:backup "C:\laragon\www\PPDKU_CloudQMS\storage\backups\2026-10-09-closing"
# Enter and confirm the hidden recovery passphrase. Inspect the exit status/output.
php artisan up
```

Run `up` only after backup success and when service may resume. The command rejects unattended prompts, cached configuration, missing credentials, invalid storage, existing output folders and runtime key/provider secrets that differ from `.env`. Keep environment configuration sufficient to recover the actual running system. Any additional external integrations/files require a separate protected backup; none are silently inferred.

## Recovery into a separate environment

1. Choose a **new, nonexistent folder** outside the operational workspace and backup bundle, with an existing parent. Do not point restore at the live installation, an existing checkout, or a folder containing data.
2. Run the restore command from the installed application; it does not start the recovery app or change the operational database:

   ```powershell
   php artisan qms:restore "D:\QMS-Backups\2026-10-09-closing" "D:\QMS-Recovery-2026-10-09"
   ```

3. Enter the backup passphrase. Wrong passphrases, corrupted files and unsafe/existing targets are rejected. The original APP_KEY and account password hashes are preserved. The restored `.env` points DB_DATABASE to the new SQLite path, clears DB_URL, uses SQLite/local mode and disables debug. The backed-up Google credential is restored under `storage/keys/recovery-0.json` with an updated path.
4. Copy **only matching version code/assets** from a trusted release into that recovery folder. Preserve restored `.env`, database and private files. Exclude source operational databases, credentials, cached bootstrap configuration, and source private media. Install locked dependencies (`composer install`, `npm ci`, `npm run build`) there; create missing runtime directories. Do not use `composer setup`, seeding or key generation.
5. Set recovery APP_URL/VISITOR_BASE_URL to a separate origin/port, e.g. `http://127.0.0.1:8001`, and run `php artisan config:clear`. Start recovery with `php artisan serve --host=127.0.0.1 --port=8001`. Local loopback warnings are expected in an isolated drill. Do not enable paid cloud requests during an isolated drill unless specifically verifying that provider.
6. Verify `PRAGMA integrity_check`, ticket IDs/numbers/original dates/current states, sequence rows, audit history, counter flags, settings, private files, account login, visitor status access and QR token decryption. Issuing a recovery-only test ticket must advance numbering from the restored value. Record evidence before altering the restored test copy.
7. Leave the operational environment untouched during the drill. Cutover to a restored environment is an explicit operational decision after successful verification; prevent two live systems issuing numbers independently.

## Demonstrated automated drill

`php artisan test --filter=BackupRecoveryTest` creates a fresh file-backed SQLite environment, initializes an administrator, issues `A-001`, stores sequence B=75, counter flags, a setting, a private media fixture and an encrypted QR. It backs up and restores into a separate directory, verifies original key/credentials/hash integrity and login, then issues **A-002** in the restored environment. The source database still has A=1 and its environment file is unchanged. Wrong passwords, tampering, existing targets and operational targets are rejected. Fixtures and temporary directories are isolated from operational data.

This proves the implemented restore path with fixtures. A real office release/device recovery drill, protected backup media/ACLs and operator passphrase handling remain manual acceptance requirements.
