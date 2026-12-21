# cPanel deployment

## CURRENT — repository evidence

Local CLI PHP 8.2.12 supports GD, ZIP, OpenSSL, PDO MySQL/SQLite and mbstring; sodium is absent from the inspected CLI extension list. Installed Laravel is 12.70.0 after P2-005. Local settings use file sessions/cache, synchronous queue and log mail; local debug is enabled. These are development settings, not production facts. The configured MySQL connection failed during read-only audit.

Root README describes Laravel `public/` document root, HTTPS, storage link, asset builds and environment setup. `scripts/https-proxy.mjs` and local certificate script are development aids, not verified cPanel infrastructure. `routes/console.php` has only the default inspire command, with no application scheduler. `public/storage` link is absent in the inspected checkout. No cPanel account/configuration or production credentials were inspected.

## TARGET / PLANNED — deployment checklist

1. Confirm hosting PHP/extension/database versions against the locked dependencies. Confirm OpenSSL/signature support, limits for offline crypto/uploads and maximum request/memory budgets.
2. Put the domain document root at Laravel `public/`; keep `.env`, private storage, database dumps and portable backups outside web access. Enforce real HTTPS and secure session cookies. Configure trusted proxies for actual hosting, not arbitrary forwarded headers.
3. Use production environment/debug settings, strong secrets and restricted DB credentials. Preserve APP_KEY/signing keys needed to decrypt existing data; back them up securely. Never regenerate APP_KEY as a routine upgrade.
4. Deploy locked dependencies and built assets. Verify filesystem permissions and storage link strategy; private scanner files must not be symlinked publicly. Keep guest invitation/QR access policy explicit.
5. Rehearse backup/restore and additive migrations before maintenance rollout. Compare row counts/invariants after migration; do not seed demo accounts/data into production.
6. Verify a dedicated safe SMTP/sendmail/provider mailer and trusted APP_URL reset-link HTTPS host before enabling recovery. The P2-003 recovery contract refuses log transport and composite failover/roundrobin mailers to avoid exposing reset links in framework logs. Log mail is not email delivery. Verify after-response flushing/delivery on actual hosting; deferred execution does not guarantee durable delivery if the process dies.
   Communicate one-time reauthentication for legacy browser sessions without a password marker. Configure reset-token path/query redaction in web-server, proxy and access logs; application logger sanitation and no-referrer headers do not sanitize infrastructure logs. Verify MySQL simultaneous reset behavior on an isolated database.
7. P2-004 requires the personal_access_tokens migration, verified HTTPS/trusted proxies and protected client storage. Tokens expire after24hours; verify bounded cleanup (for example sanctum:prune-expired) on a supported schedule. Device labels are not hardware attestation. P2-005 cleared the dated local dependency audit; rerun the locked audit and real-host platform checks before release.
8. Confirm cron availability and CLI PHP path. If queues are needed, use bounded `queue:work --stop-when-empty` execution with overlap prevention and supported cron, or another verified facility. Do not require a permanent worker on unverified shared hosting.
9. Verify signed Meta callbacks and outbound network access when enabled. Check health, role/tenant isolation, scanner camera, export/download permissions, logs, backups and failure recovery.
10. P4-047 private QR storage (PLANNED release gate): source now reads and writes ordinary guest QR images only through the private `guest_qr` disk at `storage/app/guest-qr-private`, with no public fallback. Before deploying it, follow the gated cutover in the [read/export/media design](LEGACY_READ_EXPORT_MEDIA_DESIGN.md): back up DB plus files, fence writers, create the private root outside every web root, inventory and copy existing public QR files with checksums and collision refusal, deploy the `storage/qr-codes` static denial (the supplied `public/.htaccess` rule covers Apache only; add Nginx/alias/CDN equivalents) and verify old URLs are refused, then reopen.
    - Every component of the root path must be a real directory. The policy compares the resolved path with the configured one, so a release layout that symlinks `storage/` (for example `releases/N/storage -> shared/storage`) must instead point Laravel's storage path at the real shared directory (for example with `LARAVEL_STORAGE_PATH`). Otherwise every QR operation fails closed.
    - The inventory must also report stored keys that the exact-key policy refuses, such as backslashes, dot segments or Windows device names (for example a `con` segment created on a Linux host before this change). QR media, regeneration and deletion for those guests refuse until an operator fixes the keys.
11. P4-047 named indexes (PLANNED release gate): family-3 pages, exports and QR delivery name these indexes so that a locking read cannot scan and hold other Events' rows. Before deploying, confirm each exists on the target database with `SHOW INDEX FROM <table>`: `guests.guests_event_id_index`, `checkins.checkins_event_id_index`, `notification_logs.notification_logs_event_id_channel_status_index` and `qr_codes.qr_codes_guest_id_unique`. The repository migrations create them. A missing index makes those pages fail with a SQL error rather than scan silently. [Engine observations and lock limits](MYSQL_READ_BUNDLE_REHEARSAL.md).
    - Without the root, QR preview/download/ZIP, QR generation/repair, single-guest creation (which always issues a QR), imports with QR generation and deletion of guests that have a QR path fail closed and roll back. Existing public copies are neither served nor deleted by the application. No copy or migration has been run.

## REQUIRES VERIFICATION

Actual domain/root, HTTPS, PHP/web CLI mismatch, MySQL/MariaDB version, disk/quota, symlink support, cron frequency, worker/runtime limits, SMTP delivery, outbound access and backup retention. Deployment commands are plans; none were run on hosting during this audit.

## REQUIRES VERIFICATION — P3-002 expansion rollout

The workspace migration is prepared only in source/isolated tests. Obtain real inventory, restore rehearsal and explicit ownership/platform mapping before rollout. It inserts no owners/memberships/grants; event ownership is nullable, memberships inactive and platform capability false. Existing global admin routes remain legacy role-gated. Keep customer access closed until policy/enforcement gates pass. DDL is non-atomic; review partial failures instead of automatically repairing/dropping schema. A populated expansion refuses down; code rollback should retain its columns/tables. SQLite parent rebuilds require no active transaction; actual MySQL/MariaDB DDL is unverified. New restrictive user memberships need deliberate retention/user-management behavior before those workflows are exposed.

## IMPLEMENTED — P3-004 source/test update (2026-10-18)

P3-004 ledger DDL is repository preparation tested only in isolated SQLite fixtures. Do not infer actual rollout from passing tests; obtain current inventory, legitimate owner/platform approval, verified database/file restore and engine rehearsal before running migrations/backfill. No apply command is available. [Guide](OWNERSHIP_LEDGER.md).

## IMPLEMENTED — P3-006 synthetic MySQL evidence (2026-10-18)

The separate local synthetic MySQL8.4.11 rehearsal passed repository DDL and selected backfill/SQL-restore checks. It does not verify the configured database, cPanel MySQL/MariaDB build, private files, credentials, hosting tasks or maintenance fencing. The first actual migration run failed with MySQL 1553 at 2026_07_23_190000: dropping the last old unique index removed the index supporting os_log_session_fk before its replacement existed. The narrow repair creates the four replacement indexes before dropping their predecessors in both directions; final names/columns/uniqueness are unchanged. Fresh history and empty down/up now pass with FK checks enabled. It does not repair an already partially applied live migration or certify populated rollback after duplicate conflict records exist. [Rehearsal scope and evidence](MYSQL_REHEARSAL.md).

## IMPLEMENTED — P3-015 source safeguard (2026-10-20)

The default seeder refuses outside exact local/testing even with --force and refuses any populated sample target instead of deleting/resetting data. This is not a production bootstrap or credential revocation workflow: verify the intended database and environment independently, review already-installed demo access, and keep the separate recovery --apply writer outside routine deployment. No hosted database was seeded or changed. [Scope and isolated evidence](DEMO_SEEDING.md).

## IMPLEMENTED — P3-017 source-backup exclusion (2026-10-20)

Root portable-backups is now excluded from ordinary Git discovery; no indexed paths were found in this checkout. This is not an archive/deployment exclusion or storage access control. Keep secret-bearing backup bundles outside published artifacts and verify actual hosting packaging/access/restore separately. No backup contents or hosting files were changed. [Scope](BACKUP_AND_ROLLBACK.md).

## IMPLEMENTED — P3-019 recovery source guard (2026-10-21)

The recovery --apply writer now refuses outside exact effective local/testing environments. Do not change an environment label as a deployment/provisioning shortcut; labels do not identify a database or validate owner/restore readiness. Existing account cleanup and real recovery require separate reviewed procedures. No hosted database was changed. [Scope](RECOVERY_SCRIPT_SAFETY.md).

## Workflows 01–04 and scanner release — 2026-12-21

PLANNED. None of these steps has been run on production. Workflows 01–03 are committed locally (`d11e4eb`, `b492e85`, not pushed). Workflow 04 and the scanner fix are not committed. Follow the [fix-list release](#fix-list-release--2026-11-29) steps 1–11, with these differences:

1. **Backup and restore proof** as in step 1. A rehearsal of the backup, the restore and these migrations on a copy is recorded in [PROJECT_STATUS](PROJECT_STATUS.md).
2. **Database:** `php artisan migrate --force` runs two additive migrations:
   - `2026_12_01_000000_add_landing_preferences_to_users` (Workflow 01: three nullable `users` columns: the design chosen on the landing page, the account's uploaded artwork path, and when the terms were accepted);
   - `2026_12_06_000000_create_invitation_design_drafts_table` (Workflow 04: one autosaved draft per event, cascade-deleted with the event).

   Existing saved designs, guest cards and QR credentials are not changed. Rollback: `php artisan migrate:rollback --step=2`. It drops only the drafts table and those three columns; unsaved drafts, landing choices and terms-acceptance times are lost.
3. **Files shipped with the code** (public, no secrets):
   - `public/assets/invitation/templates/<id>/` for the 27 supplied designs (background, photos, `thumb.webp`, `preview.webp`; about 12 MB);
   - `public/assets/invitation/fonts/` (about 8 MB of open-licence card fonts);
   - `resources/invitation-templates/*.json`.

   If the gallery pictures need rebuilding: `php artisan invitation:render-templates --gallery`.
4. **Environment:** the Workflow 01 settings in `.env.example` (`PANGAEVENTS_SUPPORT_EMAIL`, the legal details for the legal pages). `DEVICE_API_ALLOW_LOCAL_HTTP` stays `false` in production; it is honoured only with `APP_ENV=local`.
5. **PHP:** `upload_max_filesize`/`post_max_size` ≥ 12M also covers card photos and own artwork. GD needs WEBP for the gallery pictures.
6. **Android app:** build the release with `-PpangaeventsUrl=https://<real domain>/` and the owner's release signing key (not in the repository). Publish `/.well-known/assetlinks.json` for that key if password-reset links should open in the app.
7. **Smoke test, in addition to step 10:**
   - On the website, open an event → Invitation Card → pick a design → change the names, a photo and a colour → Save Invitation → follow the suggested next step.
   - In the Android app, open the same event and check the saved card appears.
   - Change it in the app, save, and check the website shows the change.
   - At a test gate, do one manual admission (search by code) for an active event, then archive a test event and check manual admission is refused.
8. **Rollback** as in step 11, with `--step=2` for these migrations.

## Fix list release — 2026-11-29

PLANNED — none of these steps has been run on production. They are written for this release (four-step invitation flow, own-design upload, support phone, pass summaries).

1. **Backup first.** Full database dump (`mysqldump --single-transaction --routines`) and a copy of `storage/app` (invitation cards, uploaded designs and photos, private QR images) plus `.env` and any signing keys. Check that the dump restores into a scratch database before continuing. Keep the previous release folder for rollback.
2. **Maintenance window:** `php artisan down` (optional — the migration is additive).
3. **Code:** deploy the commit; `composer install --no-dev --optimize-autoloader`.
4. **Frontend:** `npm ci` (uses `package-lock.json`; adds `pdfjs-dist` 4.10.38, production audit 0 vulnerabilities) then `npm run build`. Upload `public/build` if Node is not available on the host. `public/build` is not in Git.
5. **Database:** `php artisan migrate --force` — runs only `2026_11_27_000000_add_support_phone_to_events` (adds nullable `events.support_phone`, varchar 40). No data is changed; existing events show the owner's phone until a support number is set. Rollback of this step: `php artisan migrate:rollback --step=1` (drops only that column).
6. **Environment (`.env`):** `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<real domain>` (guest links and `wa.me`/SMS messages use it — an IP address may not be tappable on phones), `SESSION_SECURE_COOKIE=true`, real mailer, `WHATSAPP_PROVIDER` as intended (`meta` only with real Meta credentials; phone-based sharing needs none). Never regenerate `APP_KEY`.
7. **Caches:** `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache` (re-run after every `.env` or code change; `php artisan optimize:clear` to undo).
8. **Web server:** document root = `public/`. Use Apache (cPanel/XAMPP) or Nginx/LiteSpeed with PHP-FPM — never `php artisan serve` (single request at a time; it was the main cause of the slowness seen locally). Enable `mod_deflate`, `mod_expires` and `mod_headers` so the rules in `public/.htaccess` apply (gzip for text; one-year immutable caching for hashed `build/` assets; 30 days for images). PHP: `upload_max_filesize`/`post_max_size` ≥ 12M (designs are limited to 10 MB), `memory_limit` ≥ 256M, GD with JPEG/PNG/WEBP and ZipArchive.
9. **HTTPS and domain:** valid certificate on the real domain, HTTP → HTTPS redirect, `APP_URL` matching it; check that `/i/<key>` links open from WhatsApp and SMS on a real phone.
10. **Smoke test:** sign in as a customer → open an event → Continue Invitation → send one test invitation to your own phone → open the link → card, RSVP and "Need help?" box visible; upload a PDF and an image design; download one PNG, one PDF and a ZIP; scan the QR at a gate with a test guest, then cancel that guest.
11. **Rollback:** `php artisan down`; restore the previous release folder and its `public/build`; `php artisan migrate:rollback --step=1` only if the column must go (otherwise leave it — older code ignores it); `php artisan optimize:clear` then re-cache; `php artisan up`. Restore the database dump only if data was damaged — it loses changes made since the backup.

Existing QR codes, admissions and saved designs are not changed by this release. Cards made with an older design are re-rendered the next time they are previewed, downloaded or sent (same QR).
