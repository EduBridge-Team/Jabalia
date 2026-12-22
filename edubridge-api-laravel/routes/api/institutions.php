<?php

use App\Http\Controllers\InstitutionAcademicController;
use App\Http\Controllers\InstitutionDirectorDirectoryController;
use App\Http\Controllers\InstitutionTeacherInvitationController;
use App\Http\Controllers\InstitutionTeacherMembershipController;
use App\Http\Controllers\InstitutionInternalTeacherController;
use App\Http\Controllers\InstitutionAttendanceController;
use App\Http\Controllers\InstitutionCurriculumController;
use App\Http\Controllers\InstitutionParticipantController;
use App\Http\Controllers\InstitutionManagementReportController;
use App\Http\Controllers\InstitutionStudentEnrollmentController;
use App\Http\Controllers\InstitutionSchoolController;
use App\Http\Controllers\InstitutionSubstitutionController;
use App\Http\Controllers\InstitutionTimetableController;
use App\Http\Controllers\JabaliaBehaviorReportController;
use App\Http\Controllers\JabaliaHealthNoteController;
use App\Http\Controllers\JabaliaTeachingSubmissionController;
use Illuminate\Support\Facades\Route;


// Main-domain institution accounts resolve their own tenant server-side.
// Never trust an organization slug or user ID supplied by the browser.
Route::get('/institutions/my-organization', function (\Illuminate\Http\Request $request) {
    $user = $request->attributes->get('jwt_user');
    if (!$user || ($user->role ?? null) !== 'institution') {
        return response()->json(['error' => 'غير مصرح لهذا الحساب'], 403);
    }

    $organizations = \Illuminate\Support\Facades\DB::table('organizations as o')
        ->join('organization_user as ou', 'ou.organization_id', '=', 'o.id')
        ->where('ou.user_id', $user->id)
        ->where('ou.is_active', true)
        ->where('o.is_active', true)
        ->whereIn('ou.role', ['owner', 'admin', 'school_admin'])
        ->select('o.*')
        ->limit(2)
        ->get();

    if ($organizations->count() !== 1) {
        return response()->json([
            'error' => $organizations->isEmpty()
                ? 'هذا الحساب غير مرتبط بمؤسسة فعالة'
                : 'الحساب مرتبط بأكثر من مؤسسة؛ يرجى تحديد المؤسسة من الإدارة',
        ], 403);
    }

    return response()->json(['organization' => $organizations->first()]);
});

// Explicit full path is also recognized by the Flutter ↔ Laravel contract checker.
Route::get('/institutions/{organizationSlug}/management-report', [InstitutionManagementReportController::class, 'index'])
    ->where(['organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}'])
    ->middleware('organization.member:owner,admin,school_admin');

Route::prefix('/institutions/{organizationSlug}')
    ->where(['organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}'])
    ->middleware('organization.member:owner,admin,school_admin')
    ->group(function () {
        Route::post('/school-accounts', [\App\Http\Controllers\SchoolProvisionController::class, 'affiliated'])
            ->middleware('throttle:10,1');
        Route::get('/internal-teachers', [InstitutionInternalTeacherController::class, 'index']);
        Route::post('/internal-teachers', [InstitutionInternalTeacherController::class, 'store'])->middleware('throttle:10,1');
        Route::post('/internal-teachers/bulk-preview', [InstitutionInternalTeacherController::class, 'bulkPreview'])->middleware('throttle:15,1');
        Route::post('/internal-teachers/bulk', [InstitutionInternalTeacherController::class, 'bulk'])->middleware('throttle:3,1');
        Route::patch('/internal-teachers/{identity}', [InstitutionInternalTeacherController::class, 'update'])->whereNumber('identity')->middleware('throttle:10,1');
        Route::post('/internal-teachers/{identity}/reset-password', [InstitutionInternalTeacherController::class, 'resetPassword'])->whereNumber('identity')->middleware('throttle:10,1');
        Route::get('/teachers', [InstitutionTeacherMembershipController::class, 'index']);
        Route::patch('/teachers/{teacher}', [InstitutionTeacherMembershipController::class, 'update'])->whereNumber('teacher');
        Route::get('/teacher-invitations', [InstitutionTeacherInvitationController::class, 'index']);
        Route::post('/teacher-invitations', [InstitutionTeacherInvitationController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('/teacher-invitations/{invitation}', [InstitutionTeacherInvitationController::class, 'revoke'])->whereNumber('invitation');
        Route::get('/schools', [InstitutionSchoolController::class, 'index']);
        Route::post('/schools', [InstitutionSchoolController::class, 'store']);
        Route::get('/schools/{school}', [InstitutionSchoolController::class, 'show'])->whereNumber('school');
        Route::patch('/schools/{school}', [InstitutionSchoolController::class, 'update'])->whereNumber('school');
        Route::delete('/schools/{school}', [InstitutionSchoolController::class, 'destroy'])->whereNumber('school');
        // Director profile, verified-identity appointment and revocation flows.
        // All mutations recheck owner/admin membership and school boundaries.
        Route::get('/schools/{school}/directors', [InstitutionDirectorDirectoryController::class, 'index'])
            ->whereNumber('school')->middleware('throttle:60,1');
        Route::post('/schools/{school}/directors', [InstitutionDirectorDirectoryController::class, 'store'])
            ->whereNumber('school')->middleware('throttle:10,1');
        Route::patch('/schools/{school}/directors/{director}', [InstitutionDirectorDirectoryController::class, 'update'])
            ->whereNumber('school')->whereNumber('director')->middleware('throttle:10,1');
        Route::post('/schools/{school}/director-assignments', [InstitutionDirectorDirectoryController::class, 'assign'])
            ->whereNumber('school')->middleware('throttle:10,1');
        Route::patch('/schools/{school}/director-assignments/{assignment}/end', [InstitutionDirectorDirectoryController::class, 'endAssignment'])
            ->whereNumber('school')->whereNumber('assignment')->middleware('throttle:10,1');
        Route::get('/schools/{school}/subject-quotas', [\App\Http\Controllers\JabaliaSubjectQuotaController::class, 'index'])->whereNumber('school');
        Route::put('/schools/{school}/subject-quotas', [\App\Http\Controllers\JabaliaSubjectQuotaController::class, 'update'])->whereNumber('school');
        Route::get('/schools/{school}/teaching-submissions', [JabaliaTeachingSubmissionController::class, 'review'])
            ->whereNumber('school')->middleware('throttle:60,1');
        Route::post('/schools/{school}/teaching-submissions/{submission}/approve', [JabaliaTeachingSubmissionController::class, 'approve'])
            ->whereNumber(['school', 'submission'])->middleware('throttle:20,1');
        Route::get('/behavior-reports', [JabaliaBehaviorReportController::class, 'review'])
            ->middleware('throttle:60,1');
        // Director-only student health notes; 404 unless JABALIA_HEALTH_NOTES_ENABLED (docs/JABALIA_HEALTH_NOTES.md).
        Route::get('/health-notes', [JabaliaHealthNoteController::class, 'index'])
            ->middleware('throttle:60,1,jabalia-health-read:');
        Route::post('/health-notes', [JabaliaHealthNoteController::class, 'store'])
            ->middleware('throttle:20,1,jabalia-health-write:');
        Route::patch('/health-notes/{note}', [JabaliaHealthNoteController::class, 'update'])
            ->whereNumber('note')->middleware('throttle:20,1,jabalia-health-write:');
        Route::delete('/health-notes/{note}', [JabaliaHealthNoteController::class, 'destroy'])
            ->whereNumber('note')->middleware('throttle:20,1,jabalia-health-write:');
        Route::post('/health-notes/{note}/attachments', [JabaliaHealthNoteController::class, 'upload'])
            ->whereNumber('note')->middleware('throttle:10,1,jabalia-health-upload:');
        Route::get('/health-notes/{note}/attachments/{attachment}', [JabaliaHealthNoteController::class, 'download'])
            ->whereNumber(['note', 'attachment'])->middleware('throttle:30,1,jabalia-health-read:');
        Route::delete('/health-notes/{note}/attachments/{attachment}', [JabaliaHealthNoteController::class, 'removeAttachment'])
            ->whereNumber(['note', 'attachment'])->middleware('throttle:20,1,jabalia-health-write:');
        Route::get('/archive', [\App\Http\Controllers\JabaliaArchiveController::class, 'options'])->middleware('throttle:60,1,jabalia-archive:');
        Route::get('/archive/{view}', [\App\Http\Controllers\JabaliaArchiveController::class, 'rows'])
            ->whereIn('view', ['students', 'marks', 'attendance', 'timetable', 'staff'])->middleware('throttle:60,1,jabalia-archive:');
        Route::get('/exam-schedule', [\App\Http\Controllers\JabaliaExamController::class, 'index'])
            ->middleware('throttle:60,1,jabalia-exams-read:');
        Route::post('/exam-schedule', [\App\Http\Controllers\JabaliaExamController::class, 'store'])
            ->middleware('throttle:30,1,jabalia-exams-write:');
        Route::patch('/exam-schedule/{exam}', [\App\Http\Controllers\JabaliaExamController::class, 'update'])
            ->whereNumber('exam')->middleware('throttle:30,1,jabalia-exams-write:');
        Route::delete('/exam-schedule/{exam}', [\App\Http\Controllers\JabaliaExamController::class, 'destroy'])
            ->whereNumber('exam')->middleware('throttle:30,1,jabalia-exams-write:');
        Route::get('/marks-reports', [\App\Http\Controllers\JabaliaGradebookController::class, 'directorReview'])->middleware('throttle:60,1');
        Route::get('/schools/{school}/homeroom-appointments', [\App\Http\Controllers\JabaliaHomeroomAppointmentController::class, 'index'])
            ->whereNumber('school')->middleware('throttle:60,1');
        Route::put('/schools/{school}/homeroom-appointments/{section}', [\App\Http\Controllers\JabaliaHomeroomAppointmentController::class, 'update'])
            ->whereNumber(['school', 'section'])->middleware('throttle:20,1');
        // Jabalia-only supervision: institution membership enforced by this route group.
        Route::get('/schools/{school}/supervisor-visits', [\App\Http\Controllers\JabaliaSupervisorVisitController::class, 'index'])->whereNumber('school');
        Route::post('/schools/{school}/supervisor-visits', [\App\Http\Controllers\JabaliaSupervisorVisitController::class, 'store'])->whereNumber('school')->middleware('throttle:10,1');
        Route::patch('/schools/{school}/supervisor-visits/{visit}', [\App\Http\Controllers\JabaliaSupervisorVisitController::class, 'updateStatus'])->whereNumber('school')->whereNumber('visit')->middleware('throttle:20,1');
        // Internal educational activity reports, never HR compliance attestations.
        Route::get('/schools/{school}/staff-attendance-summary', [\App\Http\Controllers\JabaliaStaffAttendanceReportController::class, 'index'])->whereNumber('school')->middleware('throttle:30,1');
        Route::get('/schools/{school}/teacher-activities', [\App\Http\Controllers\JabaliaTeacherActivityController::class, 'index'])->whereNumber('school');
        Route::post('/schools/{school}/teacher-activities', [\App\Http\Controllers\JabaliaTeacherActivityController::class, 'store'])->whereNumber('school')->middleware('throttle:10,1');
        Route::get('/schools/{school}/contract-readiness', [\App\Http\Controllers\JabaliaContractReadinessController::class, 'index'])->whereNumber('school');
        // Internal, append-only Jabalia student progress stories. No guardian/public endpoints.
        Route::get('/schools/{school}/success-stories', [\App\Http\Controllers\JabaliaSuccessStoryController::class, 'index'])->whereNumber('school');
        Route::post('/schools/{school}/success-stories', [\App\Http\Controllers\JabaliaSuccessStoryController::class, 'store'])->whereNumber('school')->middleware('throttle:10,1');
        Route::get('/schools/{school}/closure-days', [\App\Http\Controllers\JabaliaSchoolCalendarController::class, 'index'])->whereNumber('school');
        Route::post('/schools/{school}/closure-days', [\App\Http\Controllers\JabaliaSchoolCalendarController::class, 'store'])->whereNumber('school')->middleware('throttle:10,1');
        Route::delete('/schools/{school}/closure-days/{closure}', [\App\Http\Controllers\JabaliaSchoolCalendarController::class, 'destroy'])->whereNumber('school')->whereNumber('closure');
        Route::get('/schools/{school}/timetable-settings', [\App\Http\Controllers\JabaliaTimetableSettingsController::class, 'show'])->whereNumber('school');
        Route::put('/schools/{school}/timetable-settings', [\App\Http\Controllers\JabaliaTimetableSettingsController::class, 'update'])->whereNumber('school');
        Route::get('/schools/{school}/timetable-settings/terms/{term}', [\App\Http\Controllers\JabaliaTimetableSettingsController::class, 'showTerm'])->whereNumber(['school', 'term']);
        Route::put('/schools/{school}/timetable-settings/terms/{term}', [\App\Http\Controllers\JabaliaTimetableSettingsController::class, 'updateTerm'])->whereNumber(['school', 'term']);
        Route::get('/schools/{school}/participants', [InstitutionParticipantController::class, 'index'])->whereNumber('school');
        Route::get('/schools/{school}/teachers/{teacher}/history', [\App\Http\Controllers\JabaliaTeacherHistoryController::class, 'index'])->whereNumber('school')->whereNumber('teacher');
        Route::patch('/schools/{school}/teachers/{teacher}/profile', [\App\Http\Controllers\JabaliaTeacherHistoryController::class, 'updateProfile'])->whereNumber('school')->whereNumber('teacher');
        Route::get('/schools/{school}/teachers/{teacher}/transfers', [\App\Http\Controllers\JabaliaTeacherSchoolTransferController::class, 'index'])->whereNumber('school')->whereNumber('teacher');
        Route::post('/schools/{school}/teachers/{teacher}/transfers', [\App\Http\Controllers\JabaliaTeacherSchoolTransferController::class, 'store'])->whereNumber('school')->whereNumber('teacher');
        // Jabalia contract employment periods: immutable metadata, attached to
        // an existing private contract copy. Institution account only.
        Route::get('/schools/{school}/teachers/{teacher}/contract-periods', [\App\Http\Controllers\JabaliaTeacherContractPeriodController::class, 'index'])
            ->whereNumber('school')->whereNumber('teacher');
        Route::post('/schools/{school}/teachers/{teacher}/contract-periods', [\App\Http\Controllers\JabaliaTeacherContractPeriodController::class, 'store'])
            ->whereNumber('school')->whereNumber('teacher')->middleware('throttle:10,1');
        Route::get('/schools/{school}/teachers/{teacher}/documents', [\App\Http\Controllers\JabaliaTeacherDocumentController::class, 'index'])->whereNumber('school')->whereNumber('teacher');
        Route::get('/schools/{school}/teachers/{teacher}/document-access-events', [\App\Http\Controllers\JabaliaTeacherDocumentController::class, 'accessEvents'])->whereNumber('school')->whereNumber('teacher');
        Route::post('/schools/{school}/teachers/{teacher}/documents', [\App\Http\Controllers\JabaliaTeacherDocumentController::class, 'store'])->whereNumber('school')->whereNumber('teacher');
        Route::delete('/schools/{school}/teachers/{teacher}/documents/{document}', [\App\Http\Controllers\JabaliaTeacherDocumentController::class, 'destroy'])->whereNumber('school')->whereNumber('teacher')->whereNumber('document');
        Route::post('/schools/{school}/teachers/{teacher}/documents/{document}/file', [\App\Http\Controllers\JabaliaTeacherDocumentController::class, 'upload'])->whereNumber('school')->whereNumber('teacher')->whereNumber('document');
        Route::get('/schools/{school}/teachers/{teacher}/documents/{document}/file', [\App\Http\Controllers\JabaliaTeacherDocumentController::class, 'download'])->whereNumber('school')->whereNumber('teacher')->whereNumber('document');


        Route::prefix('/schools/{school}/academic')->whereNumber('school')->group(function () {
            Route::get('/', [InstitutionAcademicController::class, 'overview']);
            Route::post('/years', [InstitutionAcademicController::class, 'storeAcademicYear']);
            Route::post('/years/{academicYear}/terms', [InstitutionAcademicController::class, 'storeTerm'])->whereNumber('academicYear');
            Route::post('/grades', [InstitutionAcademicController::class, 'storeGrade']);
            Route::post('/sections', [InstitutionAcademicController::class, 'storeSection']);
            Route::post('/subjects', [InstitutionAcademicController::class, 'storeSubject']);
            Route::post('/teacher-assignments', [InstitutionAcademicController::class, 'assignTeacher']);
            Route::delete('/teacher-assignments/{assignment}', [InstitutionAcademicController::class, 'removeTeacherAssignment'])->whereNumber('assignment');
            Route::post('/student-enrollments', [InstitutionAcademicController::class, 'enrollStudent']);
            // Separate these from the shared IP counter used by the numeric health and tenant limits.
            Route::post('/student-roster/preview', [\App\Http\Controllers\JabaliaStudentRosterController::class, 'preview'])->middleware('throttle:10,1,jabalia-student-roster-preview:');
            Route::post('/student-roster/approve', [\App\Http\Controllers\JabaliaStudentRosterController::class, 'approve'])->middleware('throttle:3,1,jabalia-student-roster-approve:');
            Route::get('/student-enrollments', [InstitutionStudentEnrollmentController::class, 'history']);
            Route::patch('/student-enrollments/{enrollment}/status', [InstitutionStudentEnrollmentController::class, 'close'])->whereNumber('enrollment');
            Route::post('/student-enrollments/{enrollment}/transfer', [InstitutionStudentEnrollmentController::class, 'transfer'])->whereNumber('enrollment');
            Route::post('/student-enrollments/{enrollment}/promote', [\App\Http\Controllers\JabaliaAnnualPromotionController::class, 'promote'])->whereNumber('enrollment');
            Route::post('/student-enrollments/bulk-promotion-preview', [\App\Http\Controllers\JabaliaBulkPromotionController::class, 'preview']);
            Route::post('/student-enrollments/bulk-promotion-approve', [\App\Http\Controllers\JabaliaBulkPromotionController::class, 'approve']);
        });

        Route::prefix('/schools/{school}/attendance')->whereNumber('school')->group(function () {
            Route::get('/', [InstitutionAttendanceController::class, 'index']);
            Route::get('/report', [InstitutionAttendanceController::class, 'report']);
            Route::post('/', [InstitutionAttendanceController::class, 'store']);
            Route::get('/{attendanceSession}', [InstitutionAttendanceController::class, 'show'])->whereNumber('attendanceSession');
            Route::get('/{attendanceSession}/change-history', [InstitutionAttendanceController::class, 'changeHistory'])->whereNumber('attendanceSession');
            Route::put('/{attendanceSession}/records', [InstitutionAttendanceController::class, 'mark'])->whereNumber('attendanceSession');
            Route::put('/{attendanceSession}/corrections', [InstitutionAttendanceController::class, 'correct'])->whereNumber('attendanceSession')->middleware('throttle:20,1');
        });

        Route::prefix('/schools/{school}/timetable')->whereNumber('school')->group(function () {
            Route::get('/', [InstitutionTimetableController::class, 'index']);
            Route::post('/', [InstitutionTimetableController::class, 'store']);
            Route::patch('/{entry}', [InstitutionTimetableController::class, 'update'])->whereNumber('entry');
            Route::delete('/{entry}', [InstitutionTimetableController::class, 'destroy'])->whereNumber('entry');
            Route::get('/{entry}/available-substitutes', [InstitutionSubstitutionController::class, 'availableTeachers'])->whereNumber('entry');
            Route::post('/{entry}/substitutions', [InstitutionSubstitutionController::class, 'assign'])->whereNumber('entry');
        });

        Route::post('/schools/{school}/teacher-absences', [InstitutionSubstitutionController::class, 'reportAbsence'])->whereNumber('school');

        Route::prefix('/schools/{school}/curriculum')->whereNumber('school')->group(function () {
            Route::get('/', [InstitutionCurriculumController::class, 'overview']);
            Route::post('/books', [InstitutionCurriculumController::class, 'storeBook']);
            Route::post('/books/{book}/units', [InstitutionCurriculumController::class, 'storeUnit'])->whereNumber('book');
            Route::post('/units/{unit}/lessons', [InstitutionCurriculumController::class, 'storeLesson'])->whereNumber('unit');
        });
    });

// Jabalia classroom teachers may work ONLY on their active, explicitly
// assigned homeroom section. No generic school-wide attendance grant.
// Teachers see their own weekly periods and substitutions, plus the timetable of any assigned homeroom.
Route::get('/institutions/{organizationSlug}/my-timetable', [\App\Http\Controllers\JabaliaTeacherTimetableController::class, 'index'])
    ->where(['organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}'])
    ->middleware(['organization.member:teacher', 'throttle:60,1']);

Route::prefix('/institutions/{organizationSlug}/my-teaching-submissions')
    ->where(['organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}'])
    ->middleware('organization.member:teacher')
    ->group(function () {
        Route::get('/options', [JabaliaTeachingSubmissionController::class, 'options'])->middleware('throttle:60,1');
        Route::get('/', [JabaliaTeachingSubmissionController::class, 'mine'])->middleware('throttle:60,1');
        Route::post('/', [JabaliaTeachingSubmissionController::class, 'submit'])->middleware('throttle:20,1');
    });

Route::prefix('/institutions/{organizationSlug}/my-behavior-reports')
    ->where(['organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}'])
    ->middleware('organization.member:teacher')
    ->group(function () {
        Route::get('/sections', [JabaliaBehaviorReportController::class, 'sections'])->middleware('throttle:60,1');
        Route::get('/sections/{section}/students', [JabaliaBehaviorReportController::class, 'students'])
            ->whereNumber('section')->middleware('throttle:60,1');
        Route::post('/', [JabaliaBehaviorReportController::class, 'submit'])->middleware('throttle:20,1');
    });

Route::prefix('/institutions/{organizationSlug}/my-gradebook')
    ->where(['organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}'])
    ->middleware('organization.member:teacher')
    ->group(function () {
        Route::get('/options', [\App\Http\Controllers\JabaliaGradebookController::class, 'options'])->middleware('throttle:60,1');
        Route::get('/{section}/{subject}/{term}', [\App\Http\Controllers\JabaliaGradebookController::class, 'teacherRoster'])
            ->whereNumber(['section', 'subject', 'term'])->middleware('throttle:60,1');
        Route::put('/{section}/{subject}/{term}', [\App\Http\Controllers\JabaliaGradebookController::class, 'save'])
            ->whereNumber(['section', 'subject', 'term'])->middleware('throttle:20,1');
    });

Route::prefix('/institutions/{organizationSlug}/homeroom')
    ->where(['organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}'])
    ->middleware('organization.member:teacher')
    ->group(function () {
        Route::get('/sections', [\App\Http\Controllers\JabaliaHomeroomAttendanceController::class, 'sections']);
        Route::get('/marks-reports', [\App\Http\Controllers\JabaliaGradebookController::class, 'homeroomReview'])->middleware('throttle:60,1');
        Route::get('/sections/{section}/attendance', [\App\Http\Controllers\JabaliaHomeroomAttendanceController::class, 'show'])
            ->whereNumber('section');
        Route::post('/sections/{section}/attendance', [\App\Http\Controllers\JabaliaHomeroomAttendanceController::class, 'start'])
            ->whereNumber('section')->middleware('throttle:10,1');
        Route::put('/sections/{section}/attendance/{session}/records', [\App\Http\Controllers\JabaliaHomeroomAttendanceController::class, 'mark'])
            ->whereNumber('section')->whereNumber('session')->middleware('throttle:20,1');
        Route::put('/sections/{section}/attendance/{session}/corrections', [InstitutionAttendanceController::class, 'correctHomeroom'])
            ->whereNumber('section')->whereNumber('session')->middleware('throttle:20,1');
    });

Route::prefix('/institutions/{organizationSlug}/schools/{school}/teaching')
    ->where([
        'organizationSlug' => '[a-z0-9][a-z0-9-]{1,79}',
        'school' => '[0-9]+',
    ])
    ->middleware('organization.member:owner,admin,school_admin,teacher')
    ->group(function () {
        Route::get('/lessons/{lesson}', [InstitutionCurriculumController::class, 'showLesson'])->whereNumber('lesson');
        Route::post('/lessons/{lesson}/noor-plan', [InstitutionCurriculumController::class, 'generateNoorPlan'])->whereNumber('lesson')->middleware('jabalia.disabled:noor');
        Route::post('/generations/{generation}/approve', [InstitutionCurriculumController::class, 'approveGeneration'])->whereNumber('generation')->middleware('jabalia.disabled:noor');
    });
