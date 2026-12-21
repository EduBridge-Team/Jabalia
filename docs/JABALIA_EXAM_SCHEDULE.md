# Jabalia exam schedule (first release)

The appointed director opens **جدول الاختبارات** in the academic section of Jabalia's web portal. Select the class section and semester, then enter the subject, date, start and end in local school time. The school supplies all entries. Dates must be within the selected semester and end must be after start. An overlap for the same section on the same date is rejected, even for another subject. Back-to-back exams can share a boundary; exams in other sections do not block each other.

A saved exam can be edited in place without changing its section or semester, or deleted after confirmation. Reload before retrying a changed record. No exams are taken from marks or weekly lessons. The exam schedule does not change either of those features. It is not published to teachers or families and sends no alerts. It does not enforce school closures, bell times, invigilator/room rules or exam categories.

## Release checks

The additive `2026_12_21_000000_create_jabalia_exams` migration adds an empty table and does not write existing records. Verify it against fresh and pre-release PostgreSQL before rollout, and back up the target database before migrating. Apply the migration before switching the app. After there are saved exams, keep the table on app rollback: schema rollback refuses to drop a populated exam schedule.

Use synthetic data to check the current director's create, edit and confirmed delete; deny unrelated roles and directors for another school. Confirm that a concurrent overlapping save does not insert an extra exam and that stale edits and deletes leave the saved row unchanged. Production smoke checks can confirm health and anonymous denial, without entering school data.
