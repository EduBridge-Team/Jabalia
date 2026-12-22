# Jabalia student health notes (director only)

Decision source: issue #22 (2026-12-21). Only the appointed director of the Jabalia school can create, view, edit or remove a student's health notes. A note is free text with up to five attachments (PDF, JPEG or PNG). Teachers, families, other directors and unappointed institution members are refused. Admission medical files keep their own workflow and permissions; nothing here reads or changes them.

**The feature ships switched off.** Every endpoint answers 404 and the menu link is hidden until it is enabled (see [Enabling](#enabling)). Do not enable it for real records until every [release check](#release-checks) has passed on the production host.

**Production status:** enabled on 2026-12-23 at `e6d3da46` after the release drill passed 27/27 on the host (#22 closed). Current state and rollback: [HANDOFF_JABALIA_2026-12-22.md](HANDOFF_JABALIA_2026-12-22.md).

## دليل مدير المدرسة

<div dir="rtl" lang="ar">

1. افتح **الملاحظات الصحية** من قائمة «الحضور والتقارير» ثم اختر الطالب. تظهر القائمة طلاب المدرسة الحاليين ومن لديه ملاحظات سابقة.
2. اكتب الملاحظة (حتى 2000 حرف) واضغط **حفظ الملاحظة**. لا تكتب معلومات لا تحتاجها المدرسة.
3. لإرفاق ملف اختر **إرفاق ملف**: PDF أو صورة JPEG/PNG حتى 5 ميغابايت، وخمسة ملفات كحد أقصى لكل ملاحظة. يُرفض ملف PDF الذي يحتوي على محتوى نشط مثل JavaScript.
4. **تعديل** يحفظ النص الجديد. إذا عدّلت الملاحظة من نافذة أخرى، حدّث الصفحة ثم أعد المحاولة.
5. **حذف الملاحظة** يحذفها مع مرفقاتها نهائياً بعد التأكيد. تبقى الملاحظات إلى أن يحذفها المدير؛ لا يوجد حذف تلقائي.
6. إذا ظهرت عبارة **تحتاج مراجعة**، فقد استُعيدت الملاحظة من نسخة احتياطية وقد لا تتضمن آخر تعديل. تحقّق منها ثم احفظها أو احذفها.
7. إذا ظهرت رسالة أن الملاحظات **مقفلة**، فهناك استعادة نسخة احتياطية لم تكتمل مطابقتها بعد. تواصل مع مسؤول النظام.

</div>

## What is stored

| Table | Content | In ordinary database backups |
| --- | --- | --- |
| `jabalia_health_notes` | Note text, student, school, author, version, review flag | **Definition only, no rows** |
| `jabalia_health_note_attachments` | Storage path, type, size, uploader | **Definition only, no rows** |
| `jabalia_health_note_events` | Ledger: IDs, action, actor, time and a keyed digest. No text, file names or file contents | Yes |
| `jabalia_health_note_guard` | Restore lock state | Yes |

Attachment files live on their own Docker volume, `edubridge-jabalia-health-notes`, mounted at `storage/app/private/jabalia-health-notes`. They are stored under random names; the original file name is not kept. Downloads are recorded in the ledger before the file is sent, and are served as attachments with `nosniff`, `Cache-Control: private, no-store` and a sandbox CSP.

Upload checks: the declared type, the file signature, and for images a successful decode within 10,000 × 10,000 pixels. A PDF is rejected if it references JavaScript, launch actions, embedded files, rich media, XFA or form submission, or does not end with `%%EOF`. This is a keyword check: it cannot see inside compressed object streams, so the download headers remain the main protection. Do not open attachments from unknown sources.

## Backups

Health note rows and files are captured only by `deploy/jabalia-health-notes-backup.sh`. Its archives **expire 30 days after capture**: each run prunes archives whose capture time is 30 or more days old. Retention for all other school backups is unchanged.

- Ordinary Jabalia PostgreSQL dumps must exclude the rows with `--exclude-table-data=jabalia_health_notes --exclude-table-data=jabalia_health_note_attachments`. The in-repository pre-deploy (`deploy/schools-update.sh`) and pre-seed (`deploy/jabalia-demo-seed-production.sh`) dumps already do this. **The daily `jabalia-backup.timer` script lives on the host and must be changed there.**
- The health archive directory (default `~/jabalia-health-note-backups`) must not be inside a restic, offsite, Google Drive or other long-retention source. The script refuses known long-retention paths, but it cannot see host backup configuration: check it.
- The `edubridge-jabalia-health-notes` volume must not be added to the private file backup or any other volume backup.

```bash
bash deploy/jabalia-health-notes-backup.sh preflight /path/to/latest/ordinary-jabalia.dump  # read-only checks
bash deploy/jabalia-health-notes-backup.sh backup   # capture, verify, prune
bash deploy/jabalia-health-notes-backup.sh prune    # expiry only, e.g. from a daily timer
```

Schedule `backup` (or at least `prune`) daily, so expiry happens even when no new backup is taken.

## Restore and reconciliation

Each archive's SQL ends by setting the restore lock, so any restore of it, scripted or manual, locks the notes. While locked, every health note endpoint answers 423 and the page shows a locked message.

```bash
bash deploy/jabalia-health-notes-restore.sh ~/jabalia-health-note-backups/jabalia-health-notes-<UTC>.tar.gz --confirm-restore
docker exec edubridge-jabalia-api php artisan jabalia:health-notes:reconcile --status
docker exec edubridge-jabalia-api php artisan jabalia:health-notes:reconcile
```

The restore script refuses to merge into non-empty tables or a non-empty volume, and moves ID sequences past every ID in the ledger. Reconciliation uses the ledger, which survives in the ordinary database backup:

- notes and attachments deleted after the capture are deleted again, with their files;
- notes edited after the capture, or with no ledger history, are marked **needs review** for the director;
- attachment rows without a file are removed and their note marked for review; files without a row are deleted;
- notes created after the capture cannot be recovered and are counted as `notes_not_in_backup`.

The command prints counts only, then lifts the lock. A full disaster recovery restores the ordinary database dump first (empty health tables, ledger intact), then the health archive.

## Enabling

1. Set `JABALIA_HEALTH_NOTES_ENABLED=true` in the Jabalia environment used by Compose. It sets the API flag and the web build argument `VITE_JABALIA_HEALTH_NOTES_ENABLED`.
2. Rebuild the web image (the menu link is a build-time flag) and recreate the API container.

Either flag alone is not enough to show notes: the API flag is the control and the web flag only shows the link.

`scripts/build-web.mjs` passes `VITE_JABALIA_HEALTH_NOTES_ENABLED` into the bundle (fixed in #46; before that the link never appeared). After a deploy, `docker exec edubridge-jabalia-web sh -c 'grep -l "VITE_JABALIA_HEALTH_NOTES_ENABLED:\"true\"" /app/edubridge-web/dist/assets/*.js | wc -l'` prints `1` when the link is built in.

**Disabling:** set `JABALIA_HEALTH_NOTES_ENABLED=false` first, then redeploy (or roll back to images built with the flag off). Retagging images alone does not switch the API off, because it reads the flag from the environment at start. Stored notes stay in the database and in the health archives.

## Release checks

Run these with synthetic records only, before enabling the feature for real use:

`bash deploy/jabalia-health-notes-drill.sh run` automates checks 3–6 against the deployed API image. It starts its own PostgreSQL and API containers on an internal network with generated secrets and synthetic records, never reads `.env.jabalia` or touches production containers, volumes or databases, and removes everything at the end (`--keep` to inspect, then `cleanup`). Every line must print `PASS`.

1. Apply migration `2026_12_22_000000_create_jabalia_health_notes` on a backed-up database. It adds empty tables. Rollback refuses to drop the tables while notes exist.
2. Recreate the API with the new volume. Confirm `preflight` passes, including the ordinary dump check against a dump taken by the **host's** daily backup after its exclusion change.
3. Take a `backup`, confirm the archive and its `.sha256` are mode 600 in a 700 directory outside long-retention paths, and confirm `prune` removes an archive whose name is dated 30 days back.
4. Restore into a disposable stack: confirm the lock (423), run reconcile, and check that a deletion and an edit made after the capture are handled as described.
5. Upload a valid PDF, JPEG and PNG; confirm an HTML file renamed to `.pdf`, a PDF with `/JavaScript` and a truncated PNG are rejected; confirm download headers.
6. Confirm a teacher, another school's director and an ended appointment are refused.

Automated coverage: `tests/Feature/JabaliaHealthNoteTest.php` and `edubridge-web/tests/jabalia-health-notes.test.mjs`.
