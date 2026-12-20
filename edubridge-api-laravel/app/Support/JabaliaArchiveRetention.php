<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class JabaliaArchiveRetention
{
    public const ERROR = ['code' => 'JABALIA_ARCHIVE_RETAINED', 'error' => 'لا يمكن حذف سجل محفوظ في أرشيف المدرسة.'];

    public static function school(int $school): bool
    {
        // A school-level delete cascades across archives and current records that become archives.
        return DB::table('academic_years')->where('school_id', $school)->exists()
            || DB::table('jabalia_teacher_assignment_history')->where('school_id', $school)->exists();
    }

    public static function child(object $child): bool
    {
        if (! ($child->organization_id ?? null) || ! Schema::hasTable('organizations') || ! DB::table('organizations')
            ->where('id', $child->organization_id)->where('slug', config('jabalia.organization_slug'))->exists()) {
            return false;
        }
        $today = JabaliaArchive::today();
        foreach (DB::table('schools')->where('organization_id', $child->organization_id)->pluck('id') as $school) {
            if (JabaliaArchive::students($child->organization_id, $school, $today)->where('e.child_id', $child->id)->exists()
                || JabaliaArchive::attendance($child->organization_id, $school, $today)->where('record.child_id', $child->id)->exists()
                || JabaliaArchive::marks($child->organization_id, $school, $today)->where('mark.child_id', $child->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public static function teacher(int $user): bool
    {
        if (! Schema::hasTable('organization_user') || ! Schema::hasTable('organizations')) {
            return false;
        }
        $organization = DB::table('organizations')->where('slug', config('jabalia.organization_slug'))->value('id');
        if (! $organization) {
            return false;
        }

        return DB::table('teacher_assignments as assignment')->join('sections as section', 'section.id', '=', 'assignment.section_id')
            ->join('grades as grade', 'grade.id', '=', 'section.grade_id')->join('schools as school', 'school.id', '=', 'grade.school_id')
            ->where('school.organization_id', $organization)->where('assignment.teacher_id', $user)->exists()
            || DB::table('jabalia_teacher_assignment_history')->where('organization_id', $organization)->where('teacher_id', $user)->exists()
            || DB::table('jabalia_teacher_school_transfers')->where('organization_id', $organization)->where('teacher_id', $user)->exists()
            || DB::table('timetable_entries as tt')->join('schools as school', 'school.id', '=', 'tt.school_id')
                ->where('school.organization_id', $organization)->where('tt.teacher_id', $user)->exists();
    }

    public static function timetable(int $school, int $entry): bool
    {
        $query = DB::table('timetable_entries')->where('school_id', $school)->where('id', $entry);

        return (clone $query)->exists() && ! JabaliaArchive::nonArchivedSchedule($query, JabaliaArchive::today())->exists();
    }
}
