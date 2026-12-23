# IEMS — Backup and Recovery Guide

## 1. Honest status

**Database backups and files/environment archives are automated and encrypted at rest by
default with authenticated AES-256-GCM frames (`IEMSENC2`); legacy `IEMSENC1` archives stay
readable. Optional off-site upload covers both database dumps and files archives when
`BACKUP_OFFSITE_DISK` is configured (tested with a faked disk; a real remote bucket remains
unverified, K-43). Application code and production-grade off-site storage/restore
verification remain operator responsibilities.**

`php artisan db:backup` (daily 01:30) creates an encrypted, checksummed database backup:

- MySQL/MariaDB: runs `mysqldump --single-transaction --routines --triggers --result-file=...`
  to a temporary plaintext dump (set `DB_DUMP_BINARY` if `mysqldump` is not on PATH, e.g.
  `C:\xampp\mysql\bin\mysqldump.exe` on Windows/XAMPP).
- SQLite: uses `VACUUM INTO` to write a consistent compact temporary copy.
- By default (`BACKUP_DB_ENCRYPT=true`) the temporary dump is encrypted into the
  authenticated `IEMSENC2` format: AES-256-GCM over 1 MiB plaintext frames with a random
  12-byte base nonce, per-frame nonces derived from that base nonce and the frame index, and
  additional authenticated data covering the magic, base nonce, frame index, final flag and
  frame length. The key is derived via SHA-256 from `BACKUP_ENCRYPTION_KEY` (falling back to
  `APP_KEY`). Legacy `IEMSENC1` AES-256-CBC archives remain readable for decryption, but new
  files are always written as `IEMSENC2`. Output is
  `iems-YYYYMMDD_HHMMSS.sql.enc` (MySQL/MariaDB) or `.sqlite.enc` (SQLite) in
  `storage/app/backups` (`BACKUP_PATH` override), outside `public/`.
  `--no-encrypt` or `BACKUP_DB_ENCRYPT=false` writes a plain `.sql`/`.sqlite` dump instead.
- The temporary plaintext `.iems-db-*.tmp.sql|sqlite` file is removed in a `finally` block
  whether the run succeeds or fails; a partial destination is also deleted on failure. If no
  encryption key is configured, encryption fails before any backup or audit row is written.
- A `.sha256` sidecar (checksum + filename) is written next to every database backup
  (encrypted or plain). Retention defaults to keeping the newest 7 backups (`BACKUP_KEEP`;
  override per run with `--keep=N`); older `iems-*` database backups (both `.enc` and plain)
  and their sidecars in the directory are pruned. `--keep` must be at least 1.
- Each successful run writes an audit row (`system.backup_created`) with the file name, size,
  SHA-256 checksum and `encrypted` flag. If the dump or encryption fails, partial files are
  deleted and the command exits non-zero with the error.
- `--connection=` and `--path=` allow backing up a specific connection/directory.
- When `BACKUP_OFFSITE_DISK` names a configured disk, pass 33 uploads the database dump and
  its `.sha256` sidecar through the shared `BackupOffsiteUploader` under
  `BACKUP_OFFSITE_DATABASE_PATH` (default `backups/database`); `--no-offsite` skips the
  upload. Success audits `system.backup_uploaded` (`file`, `disk`, `remote`); failure audits
  `system.backup_offsite_failed`, exits non-zero, keeps the local backup and attempts to
  clean up any partial remote archive/sidecar pair.

`php artisan backup:files` (daily 01:45) archives `storage/app/private`,
`storage/app/public` and `.env`:

- Default encryption uses the same `IEMSENC2` authenticated AES-256-GCM streamed format
  (up to 1 MiB frames, random 12-byte base nonce) with a key derived via SHA-256 from
  `BACKUP_ENCRYPTION_KEY` (falls back to `APP_KEY`); legacy `IEMSENC1` archives remain
  readable. Output is `iems-files-YYYYMMDD_HHMMSS.zip.enc`; `--no-encrypt` /
  `BACKUP_FILES_ENCRYPT=false` writes a plain `.zip`. Files land in
  `storage/app/backups/files` (`BACKUP_FILES_PATH` override), outside `public/`.
- A `.sha256` sidecar (checksum + filename) is written for every archive. Retention defaults
  to keeping the newest 7 archives (`BACKUP_FILES_KEEP` / `--keep=N`, minimum 1); pruned
  archives have their sidecars removed too.
- When `BACKUP_OFFSITE_DISK` names a configured filesystem disk, the archive and sidecar are
  uploaded through the shared `BackupOffsiteUploader` under `BACKUP_OFFSITE_PATH` (default
  `backups/files`); `--no-offsite` skips it.
  Upload failures audit `system.backup_offsite_failed` and exit non-zero. Successful runs
  audit `system.files_backup_created` (and `system.files_backup_uploaded` when uploaded).
- `--include=PATH` (repeatable) overrides the configured path list; paths inside the output
  directory and the backup root are skipped to avoid recursion.

Verification and restore helpers:

- `php artisan backup:verify FILE [--checksum]` validates the `.sha256` sidecar (required
  with `--checksum`), rejects empty files, decrypts `.sql.enc`/`.sqlite.enc` database backups
  (authenticating every `IEMSENC2` frame, so tampering, truncation, reordering or trailing
  data fails) and confirms the plaintext is non-empty (and that decrypted SQLite starts with
  the `SQLite format 3` header), confirms `.zip`/`.zip.enc` archives decrypt and open as
  readable ZIPs, and passes plain `.sql`/`.sqlite` files when non-empty. Non-zero exit on
  any failure.
- `php artisan backup:decrypt FILE --output=FILE [--force]` verifies the `IEMSENC1` or
  `IEMSENC2` header and sidecar checksum (when present), refuses to write over an existing
  output unless `--force` is supplied, refuses an output path equal to the encrypted input,
  decrypts to the chosen file for restore drills/recovery and audits
  `system.backup_decrypted`. Every `IEMSENC2` frame is authenticated before output is kept;
  tampered, truncated, wrong-key or malformed archives leave no partial output. It never
  chooses an output path automatically and supports both database dumps and files archives.
- `php artisan backup:restore-files ARCHIVE --target=DIR [--force]` verifies the checksum
  first, validates every archive entry before writing (rejecting absolute paths, drive
  letters, `..` traversal), requires `--target` (it never restores over the application
  root automatically), refuses to overwrite existing files unless `--force` is supplied, and
  audits `system.files_backup_restored`. Restore into a scratch directory for drills, then
  copy files into place using §5.
- Platform → Backups (`/platform/backups`) lists database dumps (including `.sql.enc` and
  `.sqlite.enc`) and files archives with category, size, modification time, encryption flag
  and checksum sidecar preview, and allows safe downloads
  (`GET /platform/backups/{filename}`). It also shows database and files encryption settings
  plus the `backup:decrypt` recovery hint. Access requires platform access plus
  `backups.manage` (effectively `super_admin`; school roles and `multi_school_admin` get 403).
  Each download audits `system.backup_downloaded`; unsafe or missing names return 404. The
  screen does not trigger backups or restores.

The scheduler only runs if invoked (`php artisan schedule:work` in development, or a cron
entry / Windows Task Scheduler job running `php artisan schedule:run` every minute).

**Still operator-managed:** application code/release archives, database restore execution
(the CLI decrypts and verifies dumps, but loading SQL into MariaDB remains manual — see §5),
monthly restore drills, monitoring/alerting on backup failures, verifying real remote
off-site copies (pass 33 uploads both database dumps and files archives when
`BACKUP_OFFSITE_DISK` is configured, tested only with a faked disk, K-43), scheduled report
snapshot off-site uploads when `REPORT_OFFSITE_DISK` is configured (pass 50, also tested
with a faked disk), and configuring a real remote disk/SMTP. The local MariaDB `mysqldump` path was verified manually
against MariaDB 10.11 on 2026-12-19 with pass-20 encryption enabled (`IEMSENC1`): `db:backup`
produced a 254,696-byte `iems-*.sql.enc`, `backup:verify --checksum` decrypted it and
`backup:decrypt` wrote a 254,667-byte plaintext MariaDB dump starting with `-- MariaDB dump`;
an earlier plain manual path produced a 232,171-byte dump. Pass 21 writes `IEMSENC2` through
the same flow, covered by automated tests (including tamper/truncation/trailing-data
rejection). Off-site upload for both database dumps and files archives is covered by tests
with a faked disk, not a real bucket. Manual
procedures for files/environment/restore remain below for code archives and recovery.

## 2. What must be backed up

| Asset | Location | Why it matters | Changes |
| --- | --- | --- | --- |
| Database | MariaDB/MySQL database `iems` | All schools, users, students, marks, finance, outbox, audit | Continuously |
| Private uploads | `storage/app/private/` (`local` disk) | LMS lessons, assignments, submissions, library files | Whenever files are uploaded |
| Public uploads | `storage/app/public/` (`public` disk) | School logos, student photos | On profile/photo changes |
| Environment file | `.env` | `APP_KEY`, database credentials, URL, queue/session drivers | On configuration changes |
| Application code | Project directory (or git tag / release archive) | Reproducible deployment | Every release |

### Critical dependency: `APP_KEY`

`integrations.config` (SMS/payment provider credentials) is encrypted with `APP_KEY`. A
database backup **without** the matching `.env`/`APP_KEY` restores the rows but the encrypted
credentials become unreadable. Store the `.env` separately and securely (password manager /
secrets vault), and never commit it to source control.

**Backup encryption key:** database dumps and files archives use the key derived from
`BACKUP_ENCRYPTION_KEY` (falling back to `APP_KEY` when unset). Losing that key makes every
encrypted `.sql.enc`, `.sqlite.enc` and `.zip.enc` backup unrecoverable — there is no
recovery path or back door. Keep at least one copy of the key outside the backup storage
location and test that the recovery copy works during drills. Rotating/changing the key does
not re-encrypt old backups; keep the old key until old backups expire.

Sessions and cache live in the database (`SESSION_DRIVER=database`,
`CACHE_STORE=database`). Restoring the database restores sessions and cached data; users may
simply need to sign in again. Queued SMS jobs live in `jobs` and failures in `failed_jobs`,
so they are covered by the database backup too. Files referenced by queued jobs (none for
current SMS) are not. Passes 40-44 analytics dashboard/API overview/reports index aggregates
and the per-school cache generation markers (`AnalyticsCacheInvalidator`, 18 models
including `Course`) live in the same configured cache store and are derived, ephemeral data
only: they add no schema change, and restoring an old dump that includes analytics cache
rows cannot lose source records (the `/analytics` page, `/api/v1/analytics/overview` and
reports index recompute on a miss or generation change; use **Refresh now**/`?refresh=1` or
`php artisan cache:clear` after a restore if you want an immediate fresh summary; reports
CSV exports always stream live). Pass 44 changes no backup/restore behaviour. Pass 45
(CSS palette contrast hardening and contrast tests) changes no backup/restore behaviour
either. Pass 46 (MariaDB 10.11 CI `database` job and portable backup test) changes no
backup/restore behaviour either; `DatabaseBackupTest` only temporarily selects `sqlite`
`:memory:` for its in-memory refusal test and restores the default. Pass 47 (exam marks CSV
import wizard) also changes no backup/restore behaviour; its temporary upload state lives in
the local disk `imports/{schoolId}/exam-marks/` area and is not part of database/files
backups. Pass 48 (guardians CSV import wizard) also changes no backup/restore behaviour; its
temporary upload state lives in the local disk `imports/{schoolId}/guardians/` area and is
not part of database/files backups. Pass 49 (custom report builder) changes no
backup/restore behaviour; its CSV report snapshots live on the local disk under
`reports/{schoolId}/definition-{id}.csv` and are not part of the database or files backup
sets, so they can be regenerated from saved definitions (the `report_definitions` rows are
covered by database backups). Pass 50 (scheduled report snapshot delivery) changes no
backup/restore behaviour; when a definition opts in, `reports:run-scheduled` emails the local
snapshot CSV or uploads it with a `.sha256` sidecar to `REPORT_OFFSITE_DISK` under
`REPORT_OFFSITE_PATH` (default `reports`), and the local snapshot remains regenerable from
the saved definition; off-site upload is tested with `Storage::fake` and a real remote bucket
remains K-43. Pass 51 (explicit finance adjustment ledger records) changes no backup/restore
behaviour; `finance_adjustments` rows are covered by database backups and no files or
snapshot storage is added.

## 3. Manual backup procedure (Windows / XAMPP)

Create a timestamped folder, for example `D:\iems-backups\2026-12-15_1800\`.

### 3.1 Database

```powershell
$stamp = Get-Date -Format 'yyyy-MM-dd_HHmm'
$dir   = "D:\iems-backups\$stamp"
New-Item -ItemType Directory -Force -Path $dir | Out-Null

C:\xampp\mysql\bin\mysqldump.exe -u root `
  --single-transaction --routines --triggers --default-character-set=utf8mb4 `
  --result-file="$dir\iems.sql" iems

# Verify the dump is non-trivial and ends with the completion marker
Get-Item "$dir\iems.sql" | Select-Object Length
Get-Content "$dir\iems.sql" -Tail 3
```

`--result-file` avoids PowerShell redirection encoding problems. The final lines should
include `-- Dump completed on ...`. If `root` has a password, add `-p` and enter it
interactively (never embed passwords in scripts committed to the repo).

This ad-hoc command writes a plaintext SQL file. For routine backups prefer
`php artisan db:backup --path="D:\iems-backups\$stamp"` (encrypted `.sql.enc` + `.sha256`
sidecar, automatic cleanup); if you keep manual dumps, encrypt them before storing them
off-site (for example with `gpg --symmetric --cipher-algo AES256`).

### 3.2 Files

```powershell
# Private uploads (LMS materials) and public uploads (logos, photos)
Copy-Item -Recurse "C:\xampp\htdocs\iems\storage\app\private" "$dir\storage-private"
Copy-Item -Recurse "C:\xampp\htdocs\iems\storage\app\public"  "$dir\storage-public"

# Environment (contains APP_KEY — store securely!)
Copy-Item "C:\xampp\htdocs\iems\.env" "$dir\.env"
```

### 3.3 Code

If the project is under version control, record the deployed commit/tag. If not (as in this
environment), archive the application excluding `vendor/`, `node_modules/` and
`storage/logs/`:

```powershell
robocopy "C:\xampp\htdocs\iems" "$dir\code" /E `
  /XD vendor node_modules storage\logs storage\framework\cache storage\framework\sessions storage\framework\views
```

Restore dependencies with `composer install --no-dev --optimize-autoloader` afterwards.

### 3.4 Verify the backup

- Database dump size is stable across days (a sudden drop suggests truncation).
- Check tail for `Dump completed` in a decrypted scratch copy; on the server run
  `php artisan backup:verify FILE --checksum` (for `.sql.enc`/`.sqlite.enc` this decrypts to
  a temp file and validates the plaintext) and run a decrypt drill with
  `php artisan backup:decrypt FILE --output=<scratch-file>` before importing.
- For `backup:files` output run `php artisan backup:verify <archive> --checksum` and perform
  a restore drill with `php artisan backup:restore-files <archive> --target=<scratch-dir>`
  at least monthly.
- Test-restore into a scratch database at least monthly (section 5).

## 4. Manual backup procedure (Linux / production)

```bash
#!/usr/bin/env bash
set -euo pipefail
STAMP=$(date +%F_%H%M)
DIR="/var/backups/iems/$STAMP"
mkdir -p "$DIR"

mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
  iems | gzip > "$DIR/iems.sql.gz"

tar -czf "$DIR/storage-private.tar.gz" -C /var/www/iems/storage/app private
tar -czf "$DIR/storage-public.tar.gz"  -C /var/www/iems/storage/app public

# .env holds APP_KEY; keep it encrypted / access-controlled
install -m 600 /var/www/iems/.env "$DIR/env"
gpg --symmetric --cipher-algo AES256 "$DIR/env" && shred -u "$DIR/env"

# Optional: off-site copy (adjust to your storage)
# aws s3 sync "$DIR" "s3://your-bucket/iems-backups/$STAMP/" --sse AES256
```

Run from cron, e.g. daily at 01:30, and prune old backups after N days. Keep at least one
off-site copy so a server loss does not take the backups with it. These ad-hoc shell commands
produce unencrypted SQL/archives unless piped through gpg/age or another encryption tool;
`php artisan db:backup` and `php artisan backup:files` already encrypt by default and can be
scheduled instead when PHP/composer dependencies are available on the server.

## 5. Restore procedure

### 5.1 Prepare

1. Announce a maintenance window. Stop the queue worker so no SMS job runs against a
   half-restored database.
2. Put the app in maintenance mode:
   ```powershell
   php artisan down --retry=60
   ```
3. Confirm the backup files exist, are readable, and the `.env`/`APP_KEY` matches the one
   used when the dump was taken.

### 5.2 Restore database

```powershell
# Drop and recreate the target database (destructive — double-check the name!)
C:\xampp\mysql\bin\mysql.exe -u root -e "DROP DATABASE IF EXISTS iems; CREATE DATABASE iems CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# For an encrypted automated backup, verify and decrypt to a scratch plaintext file first
php artisan backup:verify "C:\xampp\htdocs\iems\storage\app\backups\iems-<stamp>.sql.enc" --checksum
php artisan backup:decrypt "C:\xampp\htdocs\iems\storage\app\backups\iems-<stamp>.sql.enc" --output="D:\restore\iems-<stamp>.sql"
C:\xampp\mysql\bin\mysql.exe -u root iems < "D:\restore\iems-<stamp>.sql"

# Or for a plain .sql backup (e.g. --no-encrypt / BACKUP_DB_ENCRYPT=false / manual dump)
C:\xampp\mysql\bin\mysql.exe -u root iems < "D:\iems-backups\<stamp>\iems.sql"
```

Delete the decrypted scratch SQL file after the restore/verification is complete; keep the
encrypted `.enc` backup as the retained copy. If the target is a SQLite `.sqlite.enc`
backup, decrypt it with `backup:decrypt` (or verify it with `backup:verify --checksum`) and
confirm the plaintext starts with `SQLite format 3` before replacing the database file.

On Linux:

```bash
php artisan backup:verify /var/backups/iems/<stamp>/iems-<stamp>.sql.enc --checksum
php artisan backup:decrypt /var/backups/iems/<stamp>/iems-<stamp>.sql.enc --output=/var/backups/iems/<stamp>/iems.sql
mysql iems < /var/backups/iems/<stamp>/iems.sql
# For a manual gzip dump instead:
# zcat /var/backups/iems/<stamp>/iems.sql.gz | mysql iems
```

If you are restoring the dump into a *different* database name for testing, that is fine for
verification; just do not point production `.env` at the test database.

### 5.3 Restore files and environment

For an automated archive, extract to a scratch directory first and review before copying:

```powershell
# Stop any running php artisan serve / worker first
php artisan backup:verify "C:\xampp\htdocs\iems\storage\app\backups\files\iems-files-<stamp>.zip.enc" --checksum
php artisan backup:restore-files "C:\xampp\htdocs\iems\storage\app\backups\files\iems-files-<stamp>.zip.enc" --target="D:\restore\iems-files-<stamp>"

# Then copy the reviewed files into place
Copy-Item -Recurse -Force "D:\restore\iems-files-<stamp>\storage\app\private\*" "C:\xampp\htdocs\iems\storage\app\private\"
Copy-Item -Recurse -Force "D:\restore\iems-files-<stamp>\storage\app\public\*"  "C:\xampp\htdocs\iems\storage\app\public\"
Copy-Item -Force "D:\restore\iems-files-<stamp>\.env" "C:\xampp\htdocs\iems\.env"
```

For a manual backup folder without an archive:

```powershell
Copy-Item -Recurse -Force "D:\iems-backups\<stamp>\storage-private\*" "C:\xampp\htdocs\iems\storage\app\private\"
Copy-Item -Recurse -Force "D:\iems-backups\<stamp>\storage-public\*"  "C:\xampp\htdocs\iems\storage\app\public\"
Copy-Item -Force "D:\iems-backups\<stamp>\.env" "C:\xampp\htdocs\iems\.env"
```

Database dumps and files archives are encrypted with the key derived from
`BACKUP_ENCRYPTION_KEY` (or `APP_KEY` when unset); restoring
on another machine requires the same key that was active when the backup was created. Keep
that key separately from the backups. `backup:decrypt` also works on `.zip.enc` archives if
you need to inspect a files archive as plain ZIP; otherwise use `backup:restore-files`.

Ensure `public/storage` still links to `storage/app/public`:

```powershell
php artisan storage:link
```

### 5.4 Clear caches and verify

```powershell
php artisan optimize:clear
php artisan config:clear
php artisan view:clear
php artisan cache:clear
php artisan route:clear
```

(Sessions are in the database; if you restored an old session table, users will be logged
out or restored to an old session state — acceptable. `php artisan session:database` is not
needed unless the sessions table is missing, which a full restore replaces.)

Check:

1. `GET /up` returns HTTP 200.
2. Public home lists the expected schools.
3. Sign in as a school administrator; verify students, attendance, invoices and the audit log.
4. Check Settings → Integrations opens without error (confirms `APP_KEY` matches the dump).
5. Start the queue worker again and run `php artisan queue:work --once` to confirm it boots.
6. Bring the app up:
   ```powershell
   php artisan up
   ```

If you restored into a *scratch* database for verification, run the test suite
(`php artisan test --compact`) against the normal test configuration (SQLite) and spot-check
record counts in the scratch database instead of pointing production at it.

## 6. Scenario runbooks

### 6.1 Accidental data deletion (student, invoice, marks)

1. Identify the time of the incident (`audit_logs` and `storage/logs/laravel.log`).
2. Restore the latest backup **into a scratch database** (do not overwrite production yet).
3. Extract the missing rows from the scratch database and insert/merge into production with
   an explicit, reviewed SQL script; audit the manual fix.
4. If the damage is widespread or a bad migration altered data, perform the full restore
   (§5) and re-enter any records created after the backup time if they can be recovered from
   audit logs/source documents.

### 6.2 Bad deployment or failed migration

- Code issue: redeploy the previous release; keep the database if migrations are additive.
- Migration that must be rolled back within the same release: `php artisan migrate:rollback
  --step=1` only when the migration's `down()` is safe and no new data depends on it.
- Do **not** run `migrate:fresh` or `migrate:reset` on production — it destroys all data.
- If schema/data is corrupted, restore from the pre-deployment backup (§5).

### 6.3 Lost or rotated `APP_KEY` / backup encryption key

- Restoring the matching `.env` from backup recovers encrypted integration configs.
- If `APP_KEY` is gone forever, integrations must be re-entered through Settings →
  Integrations. Other data is unaffected because only `integrations.config` (and 2FA
  secrets/recovery codes) is encrypted with `APP_KEY`. Do not generate a new key and assume
  old rows decrypt; they will not.
- Backups encrypted with `BACKUP_ENCRYPTION_KEY` or `APP_KEY` cannot be decrypted without
  that exact key; a lost key means encrypted database dumps and files archives are
  unrecoverable. Keep the key in a separate secrets vault/offline copy. If the old key is
  still known, old backups remain readable after rotation; only future backups use the new
  key.

### 6.4 Lost upload files only

Restore `storage-private` / `storage-public` from the latest backup. Database rows that
reference files uploaded after the backup will point to missing files; LMS download routes
return 404 for those until re-uploaded. Logos can be re-uploaded via Settings.

### 6.5 SMS queue stuck or poisoned after restore

- Check `jobs` and `failed_jobs` (`php artisan queue:failed`), or Platform → Queue health
  (`platform.queue.manage`, granted to `super_admin`/`multi_school_admin` only) for
  database queue pending/reserved/delayed counts, failed count and the 50 most recent failed
  jobs with a sanitised first exception line (no payloads/traces). Failed-job **Retry**
  requeues the stored payload on its configured connection/queue (attempts reset to 0,
  expired `retryUntil` cleared) and requires a running worker; **Forget** deletes only the
  failed record; both are audited. The scheduled read-only `php artisan queue:health`
  (every 15 minutes) logs warnings for stale pending jobs, reserved jobs older than
  `retry_after`, failed jobs and unmonitorable drivers and exits failure only with
  `--fail-on-warning`; run `php artisan queue:health --json --fail-on-warning` after a
  restore to check the queue without changing any job row.
- Rows in `notification_outbox` with status `processing` from an interrupted worker are not
  automatically re-queued by the current job (the job skips non-queued rows only via
  status check; `processing` is processed again on manual Retry). Use the SMS screen's
  **Retry** action or:
  ```sql
  UPDATE notification_outbox SET status = 'queued', available_at = NOW()
  WHERE status = 'processing';
  ```
  then re-dispatch via the UI action per row (no bulk command exists yet).

## 7. Backup policy recommendations

| Item | Recommendation |
| --- | --- |
| Database frequency | Daily minimum; hourly binary-log backups if the school depends on it |
| Storage frequency | Daily, or continuously via file sync |
| Retention | 7 daily, 4 weekly, 12 monthly (adjust to policy) |
| Off-site | At least one encrypted off-site copy |
| Access | Backups contain PII and financial records; restrict to authorised staff |
| Encryption | Encrypt backups at rest and in transit; `db:backup` and `backup:files` encrypt by default (`IEMSENC2` authenticated AES-256-GCM frames) with `.sha256` sidecars; keep the key separately and consider storage-layer encryption as defence in depth |
| Testing | Restore drill monthly; record the result and time taken |
| Monitoring | Alert if a scheduled dump fails or is unexpectedly small |

## 8. What is not protected

- **Live data between backups**: anything after the last snapshot is lost in a disaster.
  Mitigate with more frequent backups/binlogs.
- **Provider-side state**: SMS delivery records at the gateway and payment transactions at
  the bank/aggregator are outside IEMS; keep provider statements.
- **User browser data**: nothing important is stored client-side beyond the session cookie.
- **Malicious tampering with backups**: protect backup storage credentials separately from
  the application server. New `IEMSENC2` backups are authenticated: AES-256-GCM tags and
  authenticated frame headers (index, final flag, length and base nonce) make ciphertext
  modification, frame reordering, truncation and trailing data fail decryption with no
  output written. The `.sha256` sidecar is an additional independent corruption/tamper check.
  Legacy `IEMSENC1` files use AES-256-CBC without an authenticated MAC, so their integrity
  relies on the sidecar; re-encrypt legacy backups into `IEMSENC2` when convenient (K-60).
  Still store sidecar hashes or backup copies separately where tampering is in scope.
- **Lost backup encryption key**: losing `BACKUP_ENCRYPTION_KEY`/`APP_KEY` permanently makes
  encrypted `.sql.enc`, `.sqlite.enc` and `.zip.enc` backups unreadable; keep an offline
  recovery copy of the key.

## 9. Automation status and remaining work

Implemented and tested:

- `db:backup` — MySQL/MariaDB `mysqldump` and SQLite `VACUUM INTO` to a temporary dump,
  encrypted by default into `.sql.enc`/`.sqlite.enc` (`IEMSENC2` authenticated AES-256-GCM
  frames, streamed key derivation from `BACKUP_ENCRYPTION_KEY`/`APP_KEY`; legacy `IEMSENC1`
  readable), plain `.sql`/`.sqlite` via `--no-encrypt`/`BACKUP_DB_ENCRYPT=false`, `.sha256`
  sidecars, temporary plaintext cleanup on success/failure, daily 01:30 schedule in
  `routes/console.php`, retention pruning (`BACKUP_KEEP` / `--keep`, both encrypted and plain
  forms plus sidecars), missing-key refusal with no artifacts, `system.backup_created`
  audit including `sha256`/`encrypted`, and optional off-site upload of the dump and
  `.sha256` sidecar via `BackupOffsiteUploader` under `BACKUP_OFFSITE_DATABASE_PATH` with
  `--no-offsite` and `system.backup_uploaded`/`system.backup_offsite_failed` audits. Tested
  by `DatabaseBackupTest` (12 tests / 133 assertions, including pass 33 off-site upload,
  skip and missing-disk failure preserving the local backup, streaming large files,
  tamper/truncation/trailing-data/wrong-key rejection, empty-file authenticated frame, and
  legacy `IEMSENC1` readability); the pass-20
  local MariaDB 10.11 `mysqldump` drill exercised the prior `IEMSENC1` format and passed
  `backup:verify --checksum` and `backup:decrypt` (plaintext dump readable). `IEMSENC2` uses
  the same dump/verify/decrypt flow and is covered by automated tests.
- `backup:decrypt` — verifies `IEMSENC1`/`IEMSENC2` header and sidecar, requires explicit
  `--output`, overwrite guard/`--force`, rejects output equal to input and audits
  `system.backup_decrypted`; tested for database dumps including decrypted SQLite integrity,
  wrong-key/tamper/truncation/trailing-data failures, cleanup with no partial output and
  malformed input.
- `backup:files` — encrypted/plain archives of `storage/app/private`,
  `storage/app/public` and `.env`, `IEMSENC2` authenticated AES-256-GCM encryption, `.sha256`
  sidecars, retention pruning, optional off-site upload via shared `BackupOffsiteUploader`
  (`BACKUP_OFFSITE_DISK`/`BACKUP_OFFSITE_PATH`), daily 01:45 schedule, audit rows. Tested by
  `FilesBackupTest` including off-site upload via
  `Storage::fake`.
- `backup:verify` — checksum and archive readability verification for plain/encrypted
  database dumps and files archives (decrypts and authenticates `.sql.enc`/`.sqlite.enc`,
  checks non-empty plaintext/SQLite header; tamper, truncation and trailing-data failures
  tested).
- `backup:restore-files` — checksum verification, zip-slip rejection, required `--target`,
  overwrite guard/`--force` and restore audit (tested).
- Platform → Backups screen guarded by platform access + `backups.manage` with safe
  download, path-containment checks and download audit (tested; school roles forbidden); shows
  database/files encryption state and lists encrypted database dumps with checksum sidecars.
- `backup:verify` checksums and decrypt/restore drills can be run in CI/staging (the current
  `.github/workflows/ci.yml` runs the PHPUnit suite, Pint lint and static checks; backup
  drills are not automated in CI).

Remaining operator hardening (see `KNOWN_ISSUES.md` K-43 and K-60):

- Configure and verify a real remote off-site disk (`BACKUP_OFFSITE_DISK`) for both database
  dumps (`BACKUP_OFFSITE_DATABASE_PATH`) and files archives (`BACKUP_OFFSITE_PATH`), and
  optionally `REPORT_OFFSITE_DISK`/`REPORT_OFFSITE_PATH` for scheduled report snapshots
  (pass 50), plus alerts for failed scheduled backups and report deliveries.
- Database restore remains manual (there is no `backup:restore-db` command or web restore
  UI); verify decrypted dumps by importing into a scratch database during monthly drills.
- Key loss makes encrypted backups unrecoverable (new `IEMSENC2` and legacy `IEMSENC1`
  alike), and loading a decrypted dump into MariaDB/SQLite remains manual (K-60). Legacy
  `IEMSENC1` archives are read-only for compatibility and still lack an authenticated MAC;
  rewrite them as `IEMSENC2` during drills. Keep `BACKUP_ENCRYPTION_KEY`/`.env`/`APP_KEY`
  copies outside the backup location; never store backup files under `public/`.

Related retention note: scheduled `audit:prune` deletes audit rows older than the configured
`AUDIT_RETENTION_DAYS` window in chunks and records `system.audit_pruned`; pruned audit rows
are only recoverable from database backups, so keep backups consistent with any shortened
retention window.
