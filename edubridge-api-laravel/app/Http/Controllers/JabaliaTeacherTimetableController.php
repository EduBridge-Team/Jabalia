<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read-only weekly timetable for the signed-in Jabalia teacher.
 *
 * A teacher sees only the periods they teach (timetable_entries.teacher_id)
 * and the upcoming substitutions assigned to them. The teacher id always comes
 * from the verified JWT, never from the request, so one teacher can never read
 * another teacher's schedule. Editing remains with the director routes.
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

        $entries = DB::table('timetable_entries as t')
            ->join('schools as sch', 'sch.id', '=', 't.school_id')
            ->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->join('sections as s', 's.id', '=', 't.section_id')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('subjects as sub', 'sub.id', '=', 't.subject_id')
            ->where('t.teacher_id', $actor->id)
            ->where('sch.organization_id', $org->id)
            ->where('sch.is_active', true)
            ->where('y.is_current', true)
            ->orderBy('t.weekday')->orderBy('t.period_number')
            ->get([
                't.id', 't.weekday', 't.period_number', 't.starts_at', 't.ends_at', 't.room',
                's.name as section_name', 'g.name as grade_name', 'sub.name as subject_name',
            ]);

        $today = CarbonImmutable::now('Asia/Hebron')->toDateString();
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
            'substitutions' => $substitutions,
        ]);
    }
}
