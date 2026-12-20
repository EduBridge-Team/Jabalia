# Jabalia gradebook, first release (#21)

- A subject teacher enters marks for active enrollments in an assigned class, subject and semester. The marks are whole numbers: monthly test 1 out of 10, midterm out of 30, monthly test 2 out of 10, and final out of 50. Blank is not zero. A total out of 100 appears only after all four marks are recorded.
- Teachers may correct marks they recorded while the semester is open, including its start and end dates in `Asia/Hebron`. Future and closed semesters are read-only. A saved mark can be corrected, not erased. A stale save is rejected rather than overwriting a newer one.
- The appointed director can review marks for their school by class, semester, and student. Homeroom teachers can review their appointed classes in the current academic year. Both reports are read-only, and neither is an official report card.
- No parent access, report card publishing, exam scheduling, reopening, or historical backfill is included.

## Release checks

Before release, verify a fresh database and a representative pre-release schema can apply `2026_12_20_020000_create_jabalia_term_marks` on PostgreSQL. It adds `jabalia_term_marks`; existing tables and records are not rewritten. Back up the live database before deployment. Do not roll back this migration after teachers have entered marks: the migration rollback drops this table and its data.

For smoke checks use synthetic accounts and student data in a disposable or staging environment. Verify whole marks, blank vs. zero, completion totals, same-teacher corrections, closed-semester lock, and read-only review scopes. In production, verify health, the expected release and assets, schema state, and anonymous rejection without entering test marks for real students.
