# Jabalia school archive

The Arabic web archive is at `/institution/archive`, under Academic Affairs. It is a read-only view of existing school records. The API checks the signed-in institution account's active school director appointment on each request and limits results to that school in Jabalia. The archive is not an account role, and access does not follow an outgoing director.

| View | What is included |
| --- | --- |
| Student enrollment | Enrollments in a closed academic year, or ended enrollment records in a started year. A promotion adds a current placement and leaves the earlier enrollment in place. |
| Marks | Saved marks for closed terms. A recorded zero is not a missing mark; the total is only shown for complete records. |
| Attendance | Confirmed school-day attendance from a closed term or year. Class-period attendance, unconfirmed sessions and unmarked placeholders are not included. |
| Timetable | Stored lessons in closed terms. Legacy rows with no term are shown only once the whole year is closed, and are never assigned a term by the archive. |
| Former teachers | School assignment rows for inactive teacher members or teachers with a completed departure from that school and no later return. Earlier assignment records that survive only in the history table are included without internal notes. If older data no longer identifies the year or class, the archive does not guess. |

Periods close after their inclusive end date in `Asia/Hebron`. Future academic years are not offered. Results are paged and served privately with no cache storage. The archive does not add exports, expiry, restore or edit controls, identity/admission documents, medical or HR records, credentials, or correspondence. It does not change who can make corrections through existing source workflows.

The archive has no database migration or copied snapshots. Application guards reject ordinary destructive requests that would remove retained Jabalia records: historical student profiles, school roots with academic or assignment history, staff with school history, and closed timetable entries. Non-archived timetable changes still use the existing workflows; an archived lesson stays in place when a teacher transfers or an assignment ends. This protects against accidental deletion through those application routes. It does not make the database immutable or change the separate account privacy process. Backups remain separate from the archive.

## Verify locally with synthetic records

- `php artisan test --compact tests/Feature/JabaliaArchiveTest.php`
- After promoting a synthetic student, confirm that the active roster shows the new placement and that a director can still open the old enrollment, marks, attendance and timetable. Check that a different school's director cannot use its year IDs and a teacher, parent or former director cannot enter the archive.
- Check that attempts to delete retained records through ordinary management paths fail and that the existing attendance correction and live timetable flows still work.
