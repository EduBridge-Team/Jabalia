#!/usr/bin/env bash
# Back up Jabalia director health notes separately from every other backup.
#
#   preflight [MAIN_DUMP]  read-only checks; with MAIN_DUMP, also prove that an
#                          ordinary Jabalia database dump holds no health note rows
#   backup                 capture note rows + attachment files into one archive,
#                          then prune expired archives
#   prune                  delete health archives captured 30 or more days ago
#
# Archives expire 30 days after capture (docs/JABALIA_HEALTH_NOTES.md). Keep the
# destination outside every long-retention path: ordinary Jabalia backups, the
# private file backups, restic/offsite source folders and synced folders.
# Never deletes or writes to live containers or volumes.
set -Eeuo pipefail
umask 077

API="${JABALIA_API_CONTAINER:-edubridge-jabalia-api}"
DB="${JABALIA_DB_CONTAINER:-edubridge-jabalia-postgres}"
SOURCE="/app/storage/app/private/jabalia-health-notes"
DEST="${JABALIA_HEALTH_BACKUP_DIR:-$HOME/jabalia-health-note-backups}"
RETENTION_DAYS=30
TABLES=(jabalia_health_notes jabalia_health_note_attachments)
MODE="${1:-preflight}"
MAIN_DUMP="${2:-}"

usage() { echo "Usage: $0 preflight [MAIN_JABALIA_DUMP] | backup | prune" >&2; exit 2; }
[[ "$MODE" == preflight || "$MODE" == backup || "$MODE" == prune ]] || usage
[[ "$MODE" == preflight || -z "$MAIN_DUMP" ]] || usage

check_destination() {
  local resolved
  resolved="$(realpath -m -- "$DEST")"
  # Long-retention locations must never receive health archives.
  local forbidden
  for forbidden in "$HOME/jabalia-backups" "$HOME/jabalia-private-file-backups" "$HOME/backups" \
    "$HOME/edubridge-backups" /srv/edubridge-backups "${JABALIA_PRIVATE_BACKUP_DIR:-}" "${EDUBRIDGE_BACKUP_DIR:-}"; do
    [[ -n "$forbidden" ]] || continue
    forbidden="$(realpath -m -- "$forbidden")"
    if [[ "$resolved" == "$forbidden" || "$resolved" == "$forbidden"/* ]]; then
      echo "ERROR: $DEST is inside a long-retention backup path ($forbidden)." >&2
      exit 3
    fi
  done
}

# Delete archives whose capture timestamp (in the file name) is 30+ days old.
prune() {
  [[ -d "$DEST" ]] || { echo "No health backup directory; nothing to prune."; return 0; }
  local now cutoff removed=0 file stamp captured
  now="$(date -u +%s)"
  cutoff=$(( now - RETENTION_DAYS * 86400 ))
  shopt -s nullglob
  for file in "$DEST"/jabalia-health-notes-*.tar.gz; do
    stamp="$(basename "$file" .tar.gz)"
    stamp="${stamp#jabalia-health-notes-}"
    if [[ ! "$stamp" =~ ^([0-9]{8})T([0-9]{2})([0-9]{2})([0-9]{2})Z$ ]]; then
      echo "WARNING: skipping unexpected file name: $(basename "$file")" >&2
      continue
    fi
    captured="$(date -u -d "${BASH_REMATCH[1]} ${BASH_REMATCH[2]}:${BASH_REMATCH[3]}:${BASH_REMATCH[4]}" +%s)"
    if (( captured <= cutoff )); then
      rm -f -- "$file" "$file.sha256"
      removed=$((removed + 1))
    fi
  done
  # Abandoned staging folders from an interrupted run also hold private data.
  find "$DEST" -maxdepth 1 -type d -name '.jabalia-health-*' -mmin +120 -exec rm -rf -- {} +
  shopt -u nullglob
  echo "Expired health archives removed: $removed"
}

check_containers() {
  for tool in docker tar sha256sum mktemp date realpath gzip; do
    command -v "$tool" >/dev/null || { echo "ERROR: missing $tool" >&2; exit 2; }
  done
  if [[ "$API" == edubridge-api || "$DB" == edubridge-postgres ]]; then
    echo "ERROR: wrong stack" >&2; exit 3
  fi
  local name
  for name in "$API" "$DB"; do
    [[ "$(docker inspect --format '{{.State.Running}}' "$name")" == true ]] || { echo "ERROR: $name is not running" >&2; exit 3; }
  done
  local mount
  mount="$(docker inspect --format "{{range .Mounts}}{{if eq .Destination \"$SOURCE\"}}{{.Type}}:{{.Name}}{{end}}{{end}}" "$API")"
  if [[ "$mount" != volume:*edubridge-jabalia-health-notes* ]]; then
    echo "ERROR: health note attachments are not on the dedicated edubridge-jabalia-health-notes volume." >&2
    exit 3
  fi
}

# An ordinary dump must carry the table definitions but no rows.
check_main_dump() {
  local listing table
  [[ -s "$MAIN_DUMP" ]] || { echo "ERROR: $MAIN_DUMP is missing or empty" >&2; exit 3; }
  listing="$(docker exec -i "$DB" pg_restore --list < "$MAIN_DUMP")"
  for table in "${TABLES[@]}"; do
    if grep -Eq "TABLE DATA [^ ]+ $table " <<<"$listing"; then
      echo "ERROR: $MAIN_DUMP contains rows of $table. Add --exclude-table-data=$table to the ordinary Jabalia backup." >&2
      exit 4
    fi
  done
  echo "Ordinary dump check OK: no health note rows in $(basename "$MAIN_DUMP")."
}

check_destination
if [[ "$MODE" == prune ]]; then
  prune
  exit 0
fi
check_containers
echo "Preflight OK: Jabalia containers and the dedicated health notes volume verified."
echo "Destination: $DEST (archives expire after $RETENTION_DAYS days)"
if [[ "$MODE" == preflight ]]; then
  [[ -z "$MAIN_DUMP" ]] || check_main_dump
  echo "Read-only preflight finished. No archive created."
  exit 0
fi

mkdir -p -- "$DEST"
chmod 700 -- "$DEST"
[[ -d "$DEST" && ! -L "$DEST" ]] || { echo "ERROR: destination must be a real private directory" >&2; exit 3; }
ts="$(date -u +%Y%m%dT%H%M%SZ)"
captured_at="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
stage="$(mktemp -d "$DEST/.jabalia-health-$ts.XXXXXXXX")"
cleanup() { rm -rf -- "$stage"; }
trap cleanup EXIT
mkdir -m 700 "$stage/backup" "$stage/backup/files"

# Rows first, then files: the reconcile step removes rows whose file is missing
# and files with no row, so this order never restores a dangling reference.
table_args=()
for table in "${TABLES[@]}"; do table_args+=(--table="$table"); done
docker exec "$DB" sh -c 'exec pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --data-only --no-owner --no-acl "$@"' \
  pg_dump "${table_args[@]}" > "$stage/backup/notes.sql"
grep -q 'PostgreSQL database dump complete' "$stage/backup/notes.sql" || { echo "ERROR: incomplete table dump" >&2; exit 4; }
# Any restore of this file, scripted or by hand, locks the notes until reconciled.
cat >> "$stage/backup/notes.sql" <<SQL

UPDATE public.jabalia_health_note_guard
   SET locked = true, locked_reason = 'restored_backup', locked_at = now(), captured_at = '$captured_at'
 WHERE id = 1;
SQL
docker cp "$API:$SOURCE/." "$stage/backup/files/"
printf 'captured_at=%s\nretention_days=%s\n' "$captured_at" "$RETENTION_DAYS" > "$stage/backup/metadata.txt"

archive="$DEST/jabalia-health-notes-$ts.tar.gz"
tar -C "$stage" -czf "$stage/archive.tar.gz" backup
mkdir -m 700 "$stage/check"
tar -C "$stage/check" -xzf "$stage/archive.tar.gz"
diff -qr "$stage/backup" "$stage/check/backup" >/dev/null || { echo "ERROR: archive does not match the captured snapshot" >&2; exit 4; }
files="$(find "$stage/backup/files" -type f | wc -l | tr -d ' ')"
mv -- "$stage/archive.tar.gz" "$archive"
( cd "$DEST" && sha256sum "$(basename "$archive")" > "$(basename "$archive").sha256" )
chmod 600 "$archive" "$archive.sha256"
( cd "$DEST" && sha256sum -c --quiet "$(basename "$archive").sha256" )
# Counts only: never print note text, student names or file names.
printf 'Verified health archive: %s\nAttachment files captured: %s\n' "$archive" "$files"
prune
echo "Do not copy this archive into offsite, restic or other long-retention storage."
