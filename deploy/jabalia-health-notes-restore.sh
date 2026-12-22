#!/usr/bin/env bash
# Restore one Jabalia health notes archive into EMPTY health note tables and volume.
#
#   bash deploy/jabalia-health-notes-restore.sh ARCHIVE --confirm-restore
#
# The archive's SQL ends by locking the notes. Every health note endpoint then
# answers 423 until an operator runs:
#
#   docker exec edubridge-jabalia-api php artisan jabalia:health-notes:reconcile
#
# which reapplies later deletions from the content-free ledger, marks notes edited
# after the capture for director review, and lifts the lock. Refuses to run when
# notes, attachment rows or attachment files already exist: never merge archives.
set -Eeuo pipefail
umask 077

API="${JABALIA_API_CONTAINER:-edubridge-jabalia-api}"
DB="${JABALIA_DB_CONTAINER:-edubridge-jabalia-postgres}"
SOURCE="/app/storage/app/private/jabalia-health-notes"
ARCHIVE="${1:-}"
[[ -n "$ARCHIVE" && "${2:-}" == --confirm-restore ]] || {
  echo "Usage: $0 ARCHIVE --confirm-restore" >&2; exit 2;
}
[[ "$API" != edubridge-api && "$DB" != edubridge-postgres ]] || { echo "ERROR: wrong stack" >&2; exit 3; }
[[ -f "$ARCHIVE" && -f "$ARCHIVE.sha256" ]] || { echo "ERROR: archive or its .sha256 is missing" >&2; exit 3; }
( cd "$(dirname "$ARCHIVE")" && sha256sum -c --quiet "$(basename "$ARCHIVE").sha256" )

stage="$(mktemp -d)"
cleanup() { rm -rf -- "$stage"; }
trap cleanup EXIT
tar -C "$stage" -xzf "$ARCHIVE"
[[ -f "$stage/backup/notes.sql" && -d "$stage/backup/files" ]] || { echo "ERROR: not a health notes archive" >&2; exit 3; }
grep -q "locked_reason = 'restored_backup'" "$stage/backup/notes.sql" || { echo "ERROR: archive has no restore lock" >&2; exit 3; }

psql_db() { docker exec -i "$DB" sh -c 'exec psql -X -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" "$@"' psql "$@"; }
rows="$(psql_db -At -c 'SELECT (SELECT count(*) FROM jabalia_health_notes) + (SELECT count(*) FROM jabalia_health_note_attachments)')"
[[ "$rows" == 0 ]] || { echo "ERROR: health note tables are not empty; refusing to merge a restore." >&2; exit 4; }
existing="$(docker exec "$API" sh -c "find '$SOURCE' -type f | wc -l" | tr -d ' ')"
[[ "$existing" == 0 ]] || { echo "ERROR: the health notes volume already holds files; refusing to merge a restore." >&2; exit 4; }

# Rows and the lock commit together; files follow. If the file copy fails the
# notes stay locked and reconcile later removes rows whose file is missing.
# Move ID sequences past every ID the ledger has seen, so a note or attachment
# created after this restore never reuses the ID of one deleted after capture.
cat "$stage/backup/notes.sql" - > "$stage/restore.sql" <<'SQL'

SELECT setval(pg_get_serial_sequence('public.jabalia_health_notes', 'id'), GREATEST(1,
  (SELECT coalesce(max(id), 0) FROM public.jabalia_health_notes),
  (SELECT coalesce(max(note_id), 0) FROM public.jabalia_health_note_events)));
SELECT setval(pg_get_serial_sequence('public.jabalia_health_note_attachments', 'id'), GREATEST(1,
  (SELECT coalesce(max(id), 0) FROM public.jabalia_health_note_attachments),
  (SELECT coalesce(max(attachment_id), 0) FROM public.jabalia_health_note_events)));
SQL
psql_db --single-transaction -q < "$stage/restore.sql" >/dev/null
docker cp "$stage/backup/files/." "$API:$SOURCE/"
# Copied files keep the operator's owner; the API worker must be able to read them.
docker exec -u 0 "$API" chown -R www-data:www-data "$SOURCE"
locked="$(psql_db -At -c 'SELECT locked FROM jabalia_health_note_guard WHERE id = 1')"
[[ "$locked" == t ]] || { echo "ERROR: restore did not lock the notes; keep the feature disabled and investigate." >&2; exit 5; }
echo "Restored $(basename "$ARCHIVE"). Health notes are locked."
echo "Next: docker exec $API php artisan jabalia:health-notes:reconcile"
