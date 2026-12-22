#!/usr/bin/env bash
# Release drill for Jabalia health notes, with synthetic records only.
#
#   bash deploy/jabalia-health-notes-drill.sh run [--keep]
#   bash deploy/jabalia-health-notes-drill.sh cleanup
#
# Starts a throwaway PostgreSQL and API container from the deployed API image on
# an internal Docker network, with its own volumes and generated secrets. It
# never reads the production .env.jabalia, never publishes a port and never
# touches production containers, volumes or databases.
#
# Checks (docs/JABALIA_HEALTH_NOTES.md, release checks 3-6):
#   access: anonymous 401, teacher 403, unappointed institution member 404;
#   uploads: PDF and PNG accepted; active PDF, renamed HTML and truncated PNG rejected;
#   downloads: attachment disposition, nosniff, sandbox CSP;
#   stale edits: 409;
#   backup -> later delete/edit/create -> loss -> restore: locked (423);
#   reconcile: later deletion reapplied, later edit flagged, lock lifted.
# Everything is removed at the end unless --keep is given.
set -Eeuo pipefail
umask 077

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
IMAGE="${JABALIA_DRILL_IMAGE:-edubridge-jabalia-api:latest}"
PG_IMAGE="${JABALIA_DRILL_PG_IMAGE:-postgres:17}"
P=jabalia-health-drill
NET="$P-net"
PG="$P-pg"
API="$P-api"
PG_VOLUME="$P-pg-data"
FILES_VOLUME="$P-edubridge-jabalia-health-notes"
WORK="${HOME:?}/$P"
NOTES_DIR=/app/storage/app/private/jabalia-health-notes
MODE="${1:-}"
KEEP="${2:-}"

cleanup() {
  docker rm -f "$API" "$PG" >/dev/null 2>&1 || true
  docker volume rm "$PG_VOLUME" "$FILES_VOLUME" >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
  [[ -d "$WORK" ]] && rm -rf -- "$WORK"
  echo "Drill resources removed."
}

case "$MODE" in
  cleanup) cleanup; exit 0 ;;
  run) [[ -z "$KEEP" || "$KEEP" == --keep ]] || { echo "Usage: $0 run [--keep] | cleanup" >&2; exit 2; } ;;
  *) echo "Usage: $0 run [--keep] | cleanup" >&2; exit 2 ;;
esac

for tool in docker base64 head; do command -v "$tool" >/dev/null || { echo "ERROR: missing $tool" >&2; exit 2; }; done
docker image inspect "$IMAGE" >/dev/null || { echo "ERROR: image $IMAGE not found" >&2; exit 2; }
for name in "$API" "$PG"; do
  if docker container inspect "$name" >/dev/null 2>&1; then
    echo "ERROR: $name already exists. Run: bash $0 cleanup" >&2; exit 3
  fi
done
for name in "$PG_VOLUME" "$FILES_VOLUME"; do
  if docker volume inspect "$name" >/dev/null 2>&1; then
    echo "ERROR: volume $name already exists. Run: bash $0 cleanup" >&2; exit 3
  fi
done
[[ ! -e "$WORK" ]] || { echo "ERROR: $WORK already exists. Run: bash $0 cleanup" >&2; exit 3; }

trap 'echo "ERROR: drill stopped at line $LINENO" >&2' ERR
if [[ "$KEEP" != --keep ]]; then
  trap cleanup EXIT
fi

secret() { head -c 32 /dev/urandom | base64 | tr -d '\n'; }
DB_PASSWORD="$(secret | tr -dc 'A-Za-z0-9')"
JWT_SECRET="$(secret)"
APP_KEY="base64:$(secret)"
mkdir -m 700 "$WORK"

echo "==> Starting isolated drill database and API from $IMAGE"
docker network create --internal "$NET" >/dev/null
docker volume create "$PG_VOLUME" >/dev/null
docker volume create "$FILES_VOLUME" >/dev/null
docker run -d --name "$PG" --network "$NET" -v "$PG_VOLUME:/var/lib/postgresql/data" \
  -e POSTGRES_DB=jabalia_health_drill -e POSTGRES_USER=drill -e POSTGRES_PASSWORD="$DB_PASSWORD" \
  "$PG_IMAGE" >/dev/null
# TCP check: during first start the image runs a socket-only init server, then restarts.
for _ in {1..90}; do docker exec "$PG" pg_isready -h 127.0.0.1 -U drill -d jabalia_health_drill >/dev/null 2>&1 && break; sleep 1; done
docker exec "$PG" pg_isready -h 127.0.0.1 -U drill -d jabalia_health_drill >/dev/null

docker run -d --name "$API" --network "$NET" -v "$FILES_VOLUME:$NOTES_DIR" \
  -e APP_ENV=production -e APP_DEBUG=false -e APP_KEY="$APP_KEY" -e APP_URL=http://127.0.0.1:8081 \
  -e JWT_SECRET="$JWT_SECRET" -e DB_CONNECTION=pgsql -e DB_HOST="$PG" -e DB_PORT=5432 \
  -e DB_DATABASE=jabalia_health_drill -e DB_USERNAME=drill -e DB_PASSWORD="$DB_PASSWORD" \
  -e SESSION_DRIVER=file -e CACHE_STORE=file -e QUEUE_CONNECTION=sync -e MAIL_MAILER=log \
  -e LOG_CHANNEL=stderr -e JABALIA_HEALTH_NOTES_ENABLED=true -e GIT_SHA=health-notes-drill \
  "$IMAGE" >/dev/null
docker exec -u 0 "$API" chown www-data:www-data "$NOTES_DIR"
for _ in {1..60}; do docker exec "$API" curl -fsS http://127.0.0.1:8081/api/health >/dev/null 2>&1 && break; sleep 1; done
docker exec "$API" curl -fsS http://127.0.0.1:8081/api/health >/dev/null
if ! out="$(docker exec "$API" php artisan migrate --force 2>&1)"; then echo "$out" >&2; exit 4; fi

echo "==> Seeding synthetic records"
SEED="$(docker exec -i "$API" php <<'PHP'
<?php
use App\Support\AuthCredentials;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'jabalia_health_drill' || DB::table('users')->exists()) {
    fwrite(STDERR, "REFUSED: not an empty drill database\n");
    exit(2);
}
$now = now();
$org = DB::table('organizations')->insertGetId(['name' => 'Synthetic Jabalia', 'slug' => 'jabalia', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
$school = DB::table('schools')->insertGetId(['organization_id' => $org, 'name' => 'Synthetic school', 'slug' => 'synthetic-school', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
$users = [];
foreach (['director' => 'institution', 'unappointed' => 'institution', 'teacher' => 'teacher'] as $key => $role) {
    $users[$key] = DB::table('users')->insertGetId(['name' => "Synthetic $key", 'email' => "$key@drill.example.test",
        'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT), 'role' => $role,
        'verification_status' => 'verified', 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('organization_user')->insert(['organization_id' => $org, 'user_id' => $users[$key],
        'role' => $role === 'teacher' ? 'teacher' : 'owner', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
}
DB::table('school_management_assignments')->insert(['school_id' => $school, 'user_id' => $users['director'], 'role' => 'director', 'starts_at' => $now->copy()->subDay()]);
$year = DB::table('academic_years')->insertGetId(['school_id' => $school, 'name' => 'Synthetic year', 'starts_on' => $now->copy()->subMonths(3)->toDateString(), 'ends_on' => $now->copy()->addMonths(6)->toDateString(), 'is_current' => true]);
$grade = DB::table('grades')->insertGetId(['school_id' => $school, 'name' => 'Synthetic grade']);
$section = DB::table('sections')->insertGetId(['grade_id' => $grade, 'academic_year_id' => $year, 'name' => 'A']);
$students = [];
foreach ([1, 2] as $n) {
    $students[] = $child = DB::table('children')->insertGetId(['organization_id' => $org, 'name' => "Synthetic student $n"]);
    DB::table('student_enrollments')->insert(['child_id' => $child, 'section_id' => $section, 'status' => 'active', 'enrolled_on' => $now->copy()->subMonth()->toDateString()]);
}
$secret = (string) config('services.jwt.secret');
$token = fn (int $id) => AuthCredentials::issue(DB::table('users')->find($id), $secret);
echo implode(' ', [$token($users['director']), $token($users['teacher']), $token($users['unappointed']), $students[0], $students[1]]);
PHP
)"
read -r DIRECTOR TEACHER UNAPPOINTED S1 S2 <<<"$SEED"
[[ -n "${S2:-}" ]] || { echo "ERROR: seeding failed" >&2; exit 4; }

# Synthetic attachments, created inside the drill container only.
docker exec "$API" sh -c '
  cd /tmp
  printf "%s" "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==" | base64 -d > ok.png
  printf "%%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%%%EOF\n" > ok.pdf
  printf "%%PDF-1.4\n1 0 obj\n<< /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%%%EOF\n" > active.pdf
  printf "<html><script>alert(1)</script></html>" > page.pdf
  head -c 12 ok.png > broken.png'

FAILED=0
PASSED=0
check() { # check NAME EXPECTED ACTUAL
  if [[ "$2" == "$3" ]]; then PASSED=$((PASSED + 1)); echo "PASS  $1"; else FAILED=$((FAILED + 1)); echo "FAIL  $1 (expected $2, got $3)"; fi
}
# call TOKEN METHOD PATH [curl args...] -> prints HTTP status; body in /tmp/out inside the container
call() {
  local token="$1" method="$2" path="$3"; shift 3
  local auth=()
  [[ -n "$token" ]] && auth=(-H "Authorization: Bearer $token")
  docker exec "$API" curl -s -o /tmp/out -D /tmp/headers -w '%{http_code}' -X "$method" \
    -H 'Accept: application/json' "${auth[@]}" "$@" "http://127.0.0.1:8081/api/institutions/jabalia/health-notes$path"
}
json() { docker exec "$API" php -r '$d=json_decode(file_get_contents("/tmp/out"), true); $v=$d; foreach (explode(".", $argv[1]) as $k) { $v=$v[$k] ?? null; } echo is_bool($v) ? var_export($v, true) : (is_array($v) ? count($v) : $v);' "$1"; }
note() { call "$DIRECTOR" POST "" -H 'Content-Type: application/json' -d "{\"student_id\":$1,\"body\":\"$2\"}" >/dev/null; json note_id; }
upload() { call "$DIRECTOR" POST "/$1/attachments" -F "file=@/tmp/$2"; }

echo "==> Access"
check "anonymous request refused" 401 "$(call "" GET "")"
check "teacher refused" 403 "$(call "$TEACHER" GET "")"
check "institution member without appointment refused" 404 "$(call "$UNAPPOINTED" GET "")"
check "director can list" 200 "$(call "$DIRECTOR" GET "")"

echo "==> Notes and uploads"
A="$(note "$S1" "Synthetic drill note A")"
B="$(note "$S1" "Synthetic drill note B")"
C="$(note "$S2" "Synthetic drill note C")"
[[ -n "$A" && -n "$B" && -n "$C" ]] || { echo "ERROR: could not create notes" >&2; exit 4; }
check "PNG accepted" 201 "$(upload "$A" ok.png)"
check "PDF accepted" 201 "$(upload "$C" ok.pdf)"
FILE_C="$(json attachment_id)"
check "PDF with JavaScript rejected" 422 "$(upload "$C" active.pdf)"
check "HTML renamed to .pdf rejected" 422 "$(upload "$C" page.pdf)"
check "truncated PNG rejected" 422 "$(upload "$C" broken.png)"
check "attachment download" 200 "$(call "$DIRECTOR" GET "/$C/attachments/$FILE_C")"
headers="$(docker exec "$API" cat /tmp/headers | tr -d '\r' | tr 'A-Z' 'a-z')"
check "download is an attachment" yes "$(grep -q '^content-disposition: attachment' <<<"$headers" && echo yes || echo no)"
check "download has nosniff" yes "$(grep -q '^x-content-type-options: nosniff' <<<"$headers" && echo yes || echo no)"
check "download has sandbox CSP" yes "$(grep -q '^content-security-policy:.*sandbox' <<<"$headers" && echo yes || echo no)"
check "teacher cannot download" 403 "$(call "$TEACHER" GET "/$C/attachments/$FILE_C")"
check "stale edit refused" 409 "$(call "$DIRECTOR" PATCH "/$B" -H 'Content-Type: application/json' -d '{"body":"Synthetic stale","version":2}')"

echo "==> Backup, later changes, loss and restore"
export JABALIA_API_CONTAINER="$API" JABALIA_DB_CONTAINER="$PG" JABALIA_HEALTH_BACKUP_DIR="$WORK/backups"
bash "$ROOT/deploy/jabalia-health-notes-backup.sh" backup >/dev/null
ARCHIVE="$(ls "$WORK"/backups/jabalia-health-notes-*.tar.gz)"
check "backup archive written" yes "$([[ -f "$ARCHIVE" && -f "$ARCHIVE.sha256" ]] && echo yes || echo no)"
check "delete A after the backup" 200 "$(call "$DIRECTOR" DELETE "/$A" -H 'Content-Type: application/json' -d '{"version":1}')"
check "edit B after the backup" 200 "$(call "$DIRECTOR" PATCH "/$B" -H 'Content-Type: application/json' -d '{"body":"Synthetic later edit","version":1}')"
D="$(note "$S2" "Synthetic drill note D written after the backup")"
check "create D after the backup" yes "$([[ -n "$D" ]] && echo yes || echo no)"

docker exec "$PG" psql -X -q -U drill -d jabalia_health_drill \
  -c 'DELETE FROM jabalia_health_note_attachments' -c 'DELETE FROM jabalia_health_notes' >/dev/null
docker exec -u 0 "$API" find "$NOTES_DIR" -type f -delete
bash "$ROOT/deploy/jabalia-health-notes-restore.sh" "$ARCHIVE" --confirm-restore >/dev/null
check "restored notes are locked" 423 "$(call "$DIRECTOR" GET "")"
check "writes refused while locked" 423 "$(call "$DIRECTOR" POST "" -H 'Content-Type: application/json' -d "{\"student_id\":$S1,\"body\":\"Synthetic while locked\"}")"

echo "==> Reconcile"
docker exec "$API" php artisan jabalia:health-notes:reconcile | sed 's/^/      /'
check "unlocked after reconcile" 200 "$(call "$DIRECTOR" GET "?student_id=$S1")"
check "note deleted after the backup stays deleted" 1 "$(json notes)"
check "note edited after the backup needs review" true "$(json notes.0.needs_review)"
check "unchanged note's attachment survives restore" 200 "$(call "$DIRECTOR" GET "/$C/attachments/$FILE_C")"
check "new note gets a fresh ID" 201 "$(call "$DIRECTOR" POST "" -H 'Content-Type: application/json' -d "{\"student_id\":$S2,\"body\":\"Synthetic after restore\"}" )"
NEW="$(json note_id)"
check "new ID does not reuse one seen before" yes "$([[ "$NEW" -gt "$D" ]] && echo yes || echo no)"

echo
echo "Health notes drill: $PASSED passed, $FAILED failed (image $IMAGE)."
if [[ "$KEEP" == --keep ]]; then echo "Kept for inspection. Remove with: bash $0 cleanup"; fi
[[ "$FAILED" == 0 ]]
