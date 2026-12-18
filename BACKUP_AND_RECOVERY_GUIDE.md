# IEMS — Backup and Recovery Guide

## 1. Honest status

**Database backups and files/environment archives are automated; application code and
production-grade off-site storage/restore verification remain operator responsibilities.**

`php artisan db:backup` (daily 01:30) creates a database backup:

- MySQL/MariaDB: runs `mysqldump --single-transaction --routines --triggers --result-file=...`
  (set `DB_DUMP_BINARY` if `mysqldump` is not on PATH, e.g.
  `C:\xampp\mysql\bin\mysqldump.exe` on Windows/XAMPP).
- SQLite: uses `VACUUM INTO` to write a consistent compact copy.
- Written to `storage/app/backups` (`BACKUP_PATH` override) as `iems-YYYYMMDD_HHMMSS.sql`
  (MySQL) or `.sqlite` (SQLite). The directory is outside `public/`.
- Retention defaults to keeping the newest 7 backups (`BACKUP_KEEP`; override per run with
  `--keep=N`); older `iems-*` files in the directory are pruned. `--keep` must be at least 1.
- Each successful run writes an audit row (`system.backup_created`). If the dump fails, the
  partial file is deleted and the command exits non-zero with the error.
- `--connection=` and `--path=` allow backing up a specific connection/directory.

`php artisan backup:files` (daily 01:45) archives `storage/app/private`,
`storage/app/public` and `.env`:

- Default encryption is AES-256-CBC with a random 16-byte IV, an `IEMSENC1` magic prefix and
  a key derived via SHA-256 from `BACKUP_ENCRYPTION_KEY` (falls back to `APP_KEY`). Output is
  `iems-files-YYYYMMDD_HHMMSS.zip.enc`; `--no-encrypt` / `BACKUP_FILES_ENCRYPT=false` writes
  a plain `.zip`. Files land in `storage/app/backups/files` (`BACKUP_FILES_PATH` override),
  outside `public/`.
- A `.sha256` sidecar (checksum + filename) is written for every archive. Retention defaults
  to keeping the newest 7 archives (`BACKUP_FILES_KEEP` / `--keep=N`, minimum 1); pruned
  archives have their sidecars removed too.
- When `BACKUP_OFFSITE_DISK` names a configured filesystem disk, the archive and sidecar are
  uploaded under `BACKUP_OFFSITE_PATH` (default `backups/files`); `--no-offsite` skips it.
  Upload failures audit `system.backup_offsite_failed` and exit non-zero. Successful runs
  audit `system.files_backup_created` (and `system.files_backup_uploaded` when uploaded).
- `--include=PATH` (repeatable) overrides the configured path list; paths inside the output
  directory and the backup root are skipped to avoid recursion.

Verification and restore helpers:

- `php artisan backup:verify FILE [--checksum]` validates the `.sha256` sidecar (required
  with `--checksum`), rejects empty files, and confirms `.zip`/`.zip.enc` archives decrypt and
  open as readable ZIPs; `.sql`/`.sqlite` files pass when non-empty. Non-zero exit on any
  failure.
- `php artisan backup:restore-files ARCHIVE --target=DIR [--force]` verifies the checksum
  first, validates every archive entry before writing (rejecting absolute paths, drive
  letters, `..` traversal), requires `--target` (it never restores over the application
  root automatically), refuses to overwrite existing files unless `--force` is supplied, and
  audits `system.files_backup_restored`. Restore into a scratch directory for drills, then
  copy files into place using §5.
- Platform → Backups (`/platform/backups`) lists database dumps and files archives with
  category, size, modification time, encryption flag and checksum sidecar preview, and allows
  safe downloads (`GET /platform/backups/{filename}`). Access requires platform access plus
  `backups.manage` (effectively `super_admin`; school roles and `multi_school_admin` get 403).
  Each download audits `system.backup_downloaded`; unsafe or missing names return 404. The
  screen does not trigger backups.

The scheduler only runs if invoked (`php artisan schedule:work` in development, or a cron
entry / Windows Task Scheduler job running `php artisan schedule:run` every minute).

**Still operator-managed:** application code/release archives, database dump encryption at
rest (files archives are encrypted; `.sql` dumps are not unless you wrap the backup
directory/off-site storage with encryption), monthly restore drills, monitoring/alerting on
backup failures, and configuring a real remote disk/SMTP. The local MariaDB `mysqldump` path
was verified manually against MariaDB 10.11 (232,171-byte dump verified with
`backup:verify`); off-site upload is covered by tests with a faked disk, not a real bucket.
Manual procedures for files/environment/restore remain below for code archives and recovery.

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

Sessions and cache live in the database (`SESSION_DRIVER=database`,
`CACHE_STORE=database`). Restoring the database restores sessions and cached data; users may
simply need to sign in again. Queued SMS jobs live in `jobs` and failures in `failed_jobs`,
so they are covered by the database backup too. Files referenced by queued jobs (none for
current SMS) are not.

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
- Check tail for `Dump completed`; on the server run `php artisan backup:verify FILE`.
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
off-site copy so a server loss does not take the backups with it.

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

C:\xampp\mysql\bin\mysql.exe -u root iems < "D:\iems-backups\<stamp>\iems.sql"
```

On Linux:

```bash
zcat /var/backups/iems/<stamp>/iems.sql.gz | mysql iems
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

The files archive is encrypted with `BACKUP_ENCRYPTION_KEY` (or `APP_KEY` when unset);
restoring on another machine requires the same key that was active when the archive was
created. Keep that key separately from the backups.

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

### 6.3 Lost or rotated `APP_KEY`

- Restoring the matching `.env` from backup recovers encrypted integration configs.
- If the key is gone forever, integrations must be re-entered through Settings →
  Integrations. Other data is unaffected because only `integrations.config` is encrypted.
- Do not generate a new key and assume old rows decrypt; they will not.

### 6.4 Lost upload files only

Restore `storage-private` / `storage-public` from the latest backup. Database rows that
reference files uploaded after the backup will point to missing files; LMS download routes
return 404 for those until re-uploaded. Logos can be re-uploaded via Settings.

### 6.5 SMS queue stuck or poisoned after restore

- Check `jobs` and `failed_jobs` (`php artisan queue:failed`).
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
| Encryption | Encrypt backups at rest and in transit |
| Testing | Restore drill monthly; record the result and time taken |
| Monitoring | Alert if a scheduled dump fails or is unexpectedly small |

## 8. What is not protected

- **Live data between backups**: anything after the last snapshot is lost in a disaster.
  Mitigate with more frequent backups/binlogs.
- **Provider-side state**: SMS delivery records at the gateway and payment transactions at
  the bank/aggregator are outside IEMS; keep provider statements.
- **User browser data**: nothing important is stored client-side beyond the session cookie.
- **Malicious tampering with backups**: protect backup storage credentials separately from
  the application server.

## 9. Automation status and remaining work

Implemented and tested:

- `db:backup` — MySQL/MariaDB `mysqldump` and SQLite `VACUUM INTO`, daily 01:30 schedule in
  `routes/console.php`, retention pruning (`BACKUP_KEEP` / `--keep`), partial-file cleanup,
  `system.backup_created` audit. Tested by `DatabaseBackupTest`; the MariaDB dump was also
  exercised manually against local MariaDB and passed `backup:verify`.
- `backup:files` — encrypted/plain archives of `storage/app/private`,
  `storage/app/public` and `.env`, `.sha256` sidecars, retention pruning, optional off-site
  upload (`BACKUP_OFFSITE_DISK`), daily 01:45 schedule, audit rows. Tested by
  `FilesBackupTest` including off-site upload via `Storage::fake`.
- `backup:verify` — checksum and archive readability verification (tamper detection tested).
- `backup:restore-files` — checksum verification, zip-slip rejection, required `--target`,
  overwrite guard/`--force` and restore audit (tested).
- Platform → Backups screen guarded by platform access + `backups.manage` with safe
  download, path-containment checks and download audit (tested; school roles forbidden).
- `backup:files` checksums and restore drill can be run in CI/staging with
  `backup:verify`/`backup:restore-files` (the current `.github/workflows/ci.yml` runs the
  PHPUnit suite, Pint lint and static checks; backup drills are not automated in CI).

Remaining operator hardening (see `KNOWN_ISSUES.md` K-43):

- Configure and verify a real remote off-site disk (`BACKUP_OFFSITE_DISK`) and real
  monitoring/alerts for failed scheduled backups.
- Decide whether database `.sql` dumps need encryption at rest at the storage layer.
- Keep one copy of `BACKUP_ENCRYPTION_KEY`/`.env`/`APP_KEY` outside the backup location;
  losing it makes encrypted files archives unrecoverable.
- Never store backup files under `public/`.

Related retention note: scheduled `audit:prune` deletes audit rows older than the configured
`AUDIT_RETENTION_DAYS` window in chunks and records `system.audit_pruned`; pruned audit rows
are only recoverable from database backups, so keep backups consistent with any shortened
retention window.
