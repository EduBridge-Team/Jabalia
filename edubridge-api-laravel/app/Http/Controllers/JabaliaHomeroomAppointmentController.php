<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAttendanceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JabaliaHomeroomAppointmentController extends Controller
{
    private function sections(int $school): Builder
    {
        return DB::table('sections as s')->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('academic_years as y', 'y.id', '=', 's.academic_year_id')
            ->where('g.school_id', $school)->where('y.school_id', $school)->where('y.is_current', true);
    }

    private function teachers(int $org): Builder
    {
        return DB::table('organization_user as membership')->join('users as u', 'u.id', '=', 'membership.user_id')
            ->where('membership.organization_id', $org)->where('membership.is_active', true)
            ->where('membership.role', 'teacher')->where('u.role', 'teacher');
    }

    public function index(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        abort_unless(JabaliaAttendanceAccess::director($request, $organizationSlug, $school), 404);
        $org = $request->attributes->get('organization');
        $sections = $this->sections($school)->leftJoin('users as assigned', 'assigned.id', '=', 's.homeroom_teacher_id')
            ->orderBy('g.position')->orderBy('s.id')->get(['s.id', 's.name', 'g.id as grade_id', 'g.name as grade_name',
                's.homeroom_teacher_id', 'assigned.name as homeroom_teacher_name']);
        $teachers = $this->teachers($org->id)->orderBy('u.name')->orderBy('u.id')->get(['u.id', 'u.name']);
        return response()->json(['sections' => $sections, 'teachers' => $teachers], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request, string $organizationSlug, int $school, int $section): JsonResponse
    {
        abort_unless(JabaliaAttendanceAccess::director($request, $organizationSlug, $school), 404);
        $data = $request->validate(['teacher_id' => ['required', 'integer', 'min:1'],
            'expected_teacher_id' => ['present', 'nullable', 'integer', 'min:1']]);
        $org = $request->attributes->get('organization');

        return DB::transaction(function () use ($request, $organizationSlug, $org, $school, $section, $data) {
            abort_unless(DB::table('schools')->where('id', $school)->where('organization_id', $org->id)
                ->where('is_active', true)->lockForUpdate()->first()
                && JabaliaAttendanceAccess::director($request, $organizationSlug, $school, true), 404);
            $current = $this->sections($school)->where('s.id', $section)->lockForUpdate()->first(['s.homeroom_teacher_id']);
            abort_unless($current, 404);
            $expected = $data['expected_teacher_id'];
            abort_unless($expected === null ? $current->homeroom_teacher_id === null
                : (int) $current->homeroom_teacher_id === (int) $expected, 409, 'تغيّر مربي الصف. أعد تحميل القائمة');
            $teacher = $this->teachers($org->id)->where('u.id', $data['teacher_id'])->lockForUpdate()->first(['u.id', 'u.name']);
            abort_unless($teacher, 422, 'اختر معلمًا فعّالًا من المؤسسة');
            if ((int) $current->homeroom_teacher_id !== (int) $teacher->id) {
                DB::table('sections')->where('id', $section)->update(['homeroom_teacher_id' => $teacher->id, 'updated_at' => now()]);
            }
            return response()->json(['section_id' => $section, 'teacher' => $teacher], 200, ['Cache-Control' => 'private, no-store']);
        }, 3);
    }
}
