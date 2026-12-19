# Jabalia manual teaching submissions

[Jabalia #23](https://github.com/EduBridge-Team/Jabalia/issues/23) adds a private, manual workflow in the Jabalia web portal. It does not use or enable Noor, curriculum generation, or general lessons. There is no change to the Flutter client.

## Teacher

From the teacher dashboard, open **تحضير الحصص والخطط التدريسية**. Choose a type, enter a title and plain-text preparation or plan, and send it for director review. Sent entries are read-only and the teacher sees only their own submission history.

- **Lesson prep:** choose a recurring period assigned to your account in the current academic year and a date on that period's weekday. The server derives the class, subject, school and author. The date must be in the academic year and in the assignment's recorded date range. If the school has semester-scoped timetables, the selected period must also be effective on that date under the timetable rules. Substitute appointments alone do not grant access to the regular teacher's prep workflow.
- **Teaching plan:** choose a class section, subject and semester. The active class/subject assignment must overlap that semester, and the semester must belong to the section's current academic year. A teaching plan does not need a scheduled period.

Active teacher membership, current assignments, school and target eligibility are checked server-side, including at submission time. No student data or attachments are required.

## Director

From the director dashboard, open **مراجعة التحضير والخطط**, choose an active Jabalia school, and use the request-type and status filters. Expand one pending entry to read it and select **اعتماد هذا الطلب**. This is the existing Jabalia director role (`institution` with active `owner`, `admin` or `school_admin` membership); ordinary teacher and platform-admin accounts cannot approve. Even after a role change, an author cannot approve their own submission.

The two types are approved separately. Each approval updates only that submitted record, stores the approving account and time, and cannot overwrite a previous decision. There is no bulk approve, rejection, edit or publish action. Removing a timetable slot or academic term does not erase the submitted work: the date/period number or semester label remains available to both roles.

## API and deployment

Authenticated requests use the existing verified-identity and tenant membership checks:

| Method and path (after `/api/institutions/jabalia`) | Caller |
| --- | --- |
| `GET /my-teaching-submissions/options` | Teacher's eligible periods and class/subject/semester options |
| `GET /my-teaching-submissions` | Teacher's paginated history |
| `POST /my-teaching-submissions` | Teacher submission |
| `GET /schools/{school}/teaching-submissions` | Director review for one school |
| `POST /schools/{school}/teaching-submissions/{submission}/approve` | Director approval for one record |

The list endpoints accept `kind=lesson_prep` or `kind=teaching_plan`, `status=pending` or `status=approved`, and `page`. Both submission kinds require `title` and `content`. Prep adds `timetable_entry_id` and `lesson_on` (`YYYY-MM-DD`); plans add `section_id`, `subject_id` and `academic_term_id`. Clients do not supply the author, school or approval fields. The API rejects invalid targets and repeat approval writes.

Run the regular Laravel migrations before serving the new web page from a release. The migration adds one table and does not touch timetable, curriculum or lesson rows. The school, author, class and subject remain linked to their submissions; the optional slot/semester links can be removed by existing deletes. Take the normal release backup. Reverting code alone leaves the submitted data in place; directly rolling back the migration drops that table and its submissions.
