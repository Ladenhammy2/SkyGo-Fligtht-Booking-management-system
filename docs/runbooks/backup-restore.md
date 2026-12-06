# Runbook — backups & restore

## Backup

`ops/scripts/backup.sh [output_dir]` — `mysqldump --single-transaction`
(non-blocking for InnoDB) + routines/events/triggers, gzipped, rotated to
`BACKUP_KEEP` (default 14) newest files.

Cron (prod): `15 3 * * * /app/ops/scripts/backup.sh /backups` + ship offsite
(S3/rclone — out of scope for the local script).

## Restore drill — monthly, timed

```
ops/scripts/restore.sh backups/flight_YYYYMMDD_HHMMSS.sql.gz
```

Restores into `flight_restore_check` — the live DB is untouched. Reports
elapsed seconds + table/row counts. Last drill: **6 s, 89 tables,
bookings=299** (dev volume ~280 KB gzipped).

Cleanup: `mysql -e 'DROP DATABASE flight_restore_check'`.

A real restore (`--force`) drops + recreates the target DB — it is
deliberately guarded by a 5-second abort window and never runs unattended.

## What a restore must bring back

`bookings*` (financial history), `ledger_entries`/`journals` (money trail —
**never** lose), `payments`/`payment_events`/`refunds`, `tickets`/`emds`,
`pax_checkins`/`boarding_*` (regulatory manifests), `audit_logs`,
`cms_contents`/`settings`, `users`/`staff`/`roles`. Media binaries live on
the `public` disk — back up `storage/app/media/` alongside the DB dump
(the script does DB only; add `tar czf` for media in the prod wrapper).

## Failure notes

- A dump that takes > the `single-transaction` window still produces a
  consistent snapshot — InnoDB MVCC keeps the read view open; long dumps
  are space-heavy (undo growth) not inconsistent.
- `--hex-blob` is required for binary-safe restores (uuid/binary columns).
