<?php

namespace App\Http\Controllers;

use App\Support\JabaliaTimetableScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read-only weekly timetable for the signed-in Jabalia teacher.
 *
 * A teacher sees only the periods they teach (timetable_entries.teacher_id)
 * and upcoming substitutions assigned to them. An assigned homeroom teacher
 * also gets their section's timetable. The actor and section assignments are
 * resolved server-side. Editing remains with the director routes.
 */
class JabaliaTeacherTimetableController extends Controller
{
    public function index(Request $request, string $organizationSlug): JsonResponse
    {
        $org = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');

        if ($organizationSlug !== 'jabalia' || ($org->slug ?? null) !== 'jabalia'
            || ($actor->role ?? null) !== 'teacher' || !($actor->id ?? null)) {
            return response()->json(['error' => 'غير مصرح لهذا الحساب'], 403);
        }

        // Middleware validates membership too; repeat it at the authorization
        // boundary so a direct controller invocation cannot bypass it.
        $isMember = DB::table('organization_user')->where('organization_id', $org->id)
            ->where('user_id', $actor->id)->where('role', 'teacher')
            ->where('is_active', true)->exists();
        if (!$isMember) {
            return response()->json(['error' => 'غير مصرح لهذا الحساب'], 403);
        }

        $today = JabaliaTimetableScope::today();
        $schedule = DB::table('timetable_entries as t')
            ->join('schools as sch', 'sch.id', '=', 't.school_id')
            ->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->join('sections as s', 's.id', '=', 't.section_id')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('subjects as sub', 'sub.id', '=', 't.subject_id')
            ->where('sch.organization_id', $org->id)
            ->where('sch.is_active', true)
            ->whereColumn('y.school_id', 'sch.id')
            ->whereColumn('g.school_id', 'sch.id')
            ->whereColumn('s.academic_year_id', 'y.id')
            ->whereColumn('sub.school_id', 'sch.id')
            ->where('y.is_current', true)
            ->orderBy('t.weekday')->orderBy('t.period_number');
        JabaliaTimetableScope::effectiveOn($schedule, 't', $today);

        $columns = [
            't.id', 't.weekday', 't.period_number', 't.starts_at', 't.ends_at', 't.room',
            's.name as section_name', 'g.name as grade_name', 'sub.name as subject_name',
        ];
        $entries = (clone $schedule)->where('t.teacher_id', $actor->id)->get($columns);
        $homeroomSections = DB::table('sections as s')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('schools as sch', 'sch.id', '=', 'g.school_id')
            ->join('academic_years as y', 'y.id', '=', 's.academic_year_id')
            ->where('s.homeroom_teacher_id', $actor->id)
            ->whereColumn('y.school_id', 'sch.id')
            ->where('y.is_current', true)
            ->where('sch.is_active', true)
            ->where('sch.organization_id', $org->id)
            ->orderBy('sch.id')->orderBy('s.id')
            ->get(['s.id as section_id', 's.name as section_name', 'g.name as grade_name', 'sch.name as school_name']);
        if ($homeroomSections->isNotEmpty()) {
            $sectionEntries = (clone $schedule)
                ->leftJoin('users as teacher', 'teacher.id', '=', 't.teacher_id')
                ->whereIn('s.id', $homeroomSections->pluck('section_id'))
                ->where('s.homeroom_teacher_id', $actor->id)
                ->get([...$columns, 's.id as section_id', 'teacher.name as teacher_name'])
                ->groupBy('section_id');
            foreach ($homeroomSections as $section) {
                $section->timetable = $sectionEntries->get($section->section_id, collect());
            }
        }

        $substitutions = DB::table('class_substitutions as cs')
            ->join('timetable_entries as t', 't.id', '=', 'cs.timetable_entry_id')
            ->join('schools as sch', 'sch.id', '=', 't.school_id')
            ->join('sections as s', 's.id', '=', 't.section_id')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('subjects as sub', 'sub.id', '=', 't.subject_id')
            ->where('cs.substitute_teacher_id', $actor->id)
            ->where('cs.status', 'assigned')
            ->where('sch.organization_id', $org->id)
            ->whereDate('cs.class_date', '>=', $today)
            ->orderBy('cs.class_date')->orderBy('t.period_number')
            ->limit(50)
            ->get([
                'cs.id', 'cs.class_date', 't.weekday', 't.period_number', 't.starts_at', 't.ends_at', 't.room',
                's.name as section_name', 'g.name as grade_name', 'sub.name as subject_name',
            ]);

        return response()->json([
            'timetable' => $entries,
            'homeroom_sections' => $homeroomSections,
            'substitutions' => $substitutions,
        ]);
    }
}
