# Jabalia student roster import (#24)

From Students, the currently appointed director downloads the interim XLSX template for the school's current academic year. It has one sheet with `رقم هوية الطالب` (student national ID) and `الشعبة` (section). Preserve IDs as text, including leading zeros, and copy the exact section code shown on the page. The file accepts up to 100 students. Do not add other columns, formulas, merged cells, or worksheets. The template is empty and contains no personal data.

Preview reads and checks the workbook in the browser before sending valid row numbers, IDs and section keys to the school's private API. It does not save the workbook or create enrollments. Review flags identify source lines without echoing student IDs or names. A current same-section placement is shown as already present; a different placement is not transferred. Unknown, unmatched, duplicate and ambiguous records are not placed automatically.

The director can explicitly approve only the eligible rows from a preview, within ten minutes. The server repeats the school, identity, authorization, capacity and clearance checks before writing. If anything material changed, the batch is rejected and the director must preview again. Exact successful replays do not add duplicate enrollments.

Eligibility requires an explicitly recorded approved admissions request for the same school in the current academic year. Pending, rejected, cancelled, missing or older requests must go to review. The import never creates student records, accepts off-platform approvals, approves admission requests, transfers students, or sends notifications. Jabalia's separate counselor and administration admission gate remains unchanged. If no recorded approvals qualify, the import will place no new students.

No database migration is required. Test with synthetic data only. Production smoke checks should use the health endpoint, workbook download, and anonymous rejection without uploading a roster or writing a student record.
