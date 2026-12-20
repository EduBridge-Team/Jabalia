<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAccountPolicy;
use App\Support\JabaliaTeachingAssignments;
use App\Support\SchoolAdministration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JabaliaBehaviorReportController extends Controller
{
    private function scope(Request $request, string $slug, string $role, bool $lock = false): array
    {
        $tenant = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        abort_unless($slug === config('jabalia.organization_slug') && ($tenant->slug ?? null) === $slug
            && ($actor->role ?? null) === $role && ($actor->id ?? null), 403);

        $org = DB::table('organizations')->where('id', $tenant->id)->where('slug', $slug)->where('is_active', true);
        abort_unless(($lock ? $org->lockForUpdate() : $org)->first(), 403);
        $roles = $role === JabaliaAccountPolicy::TEACHER_ROLE ? ['teacher'] : config('jabalia.director_membership_roles');
        $membership = DB::table('organization_user')->where('organization_id', $tenant->id)
            ->where('user_id', $actor->id)->where('is_active', true)->whereIn('role', $roles);
        abort_unless(($lock ? $membership->lockForUpdate() : $membership)->first(), 403);

        return [(int) $tenant->id, (int) $actor->id];
    }

    private function reply(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }

    public function sections(Request $request, string $organizationSlug): JsonResponse
    {
        [$org, $actor] = $this->scope($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE);
        $sections = JabaliaTeachingAssignments::current($org, $actor)
            ->select(['s.id as section_id', 's.name as section_name', 'g.position', 'g.name as grade_name', 'school.name as school_name'])
            ->distinct()->orderBy('school.name')->orderBy('g.position')->orderBy('s.id')->get();

        return $this->reply(['sections' => $sections, 'today' => $this->today()]);
    }

    private function today(): string
    {
        return CarbonImmutable::today('Asia/Hebron')->toDateString();
    }

    private function roster(int $org, int $section): Builder
    {
        return DB::table('student_enrollments as enrollment')->join('children as child', 'child.id', '=', 'enrollment.child_id')
            ->where('enrollment.section_id', $section)->where('enrollment.status', 'active')
            ->where(fn ($query) => $query->whereNull('enrollment.enrolled_on')
                ->orWhere('enrollment.enrolled_on', '<=', $this->today()))->whereNull('enrollment.left_on')
            ->where('child.organization_id', $org);
    }

    public function students(Request $request, string $organizationSlug, int $section): JsonResponse
    {
        [$org, $actor] = $this->scope($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE);
        abort_unless(JabaliaTeachingAssignments::current($org, $actor)->where('s.id', $section)->exists(), 404);

        return $this->reply(['students' => $this->roster($org, $section)
            ->orderBy('child.name')->orderBy('child.id')->get(['child.id', 'child.name'])]);
    }

    public function submit(Request $request, string $organizationSlug): JsonResponse
    {
        $this->scope($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE);
        $data = $request->validate([
            'section_id' => ['required', 'integer', 'min:1'],
            'child_id' => ['required', 'integer', 'min:1'],
            'observed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
            'observation' => ['required', 'string', 'min:3', 'max:500'],
            'school_id' => ['prohibited'], 'teacher_id' => ['prohibited'], 'created_by' => ['prohibited'],
            'attachments' => ['prohibited'], 'health_note' => ['prohibited'],
        ]);
        $observation = trim($data['observation']);
        abort_if(mb_strlen($observation) < 3, 422, 'اكتب ملاحظة سلوكية قصيرة.');

        try {
            return DB::transaction(function () use ($request, $organizationSlug, $data, $observation) {
                [$org, $actor] = $this->scope($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE, true);
                $section = (int) $data['section_id'];
                // Current assignment is required even for a note dated earlier in that assignment.
                $assignment = JabaliaTeachingAssignments::current($org, $actor)->where('s.id', $section)
                    ->where('y.starts_on', '<=', $data['observed_on'])->where('y.ends_on', '>=', $data['observed_on'])
                    ->where(fn ($query) => $query->whereNull('a.starts_on')->orWhere('a.starts_on', '<=', $data['observed_on']))
                    ->lockForUpdate()->first();
                abort_unless($assignment, 404);
                $enrollment = $this->roster($org, $section)->where('child.id', $data['child_id'])
                    ->where(function (Builder $query) use ($data) {
                        $query->where('enrollment.enrolled_on', '<=', $data['observed_on']);
                        // An active legacy row without a start date supports today, not backdating.
                        if ($data['observed_on'] === $this->today()) {
                            $query->orWhereNull('enrollment.enrolled_on');
                        }
                    })->lockForUpdate()
                    ->first(['enrollment.id', 'enrollment.child_id']);
                abort_unless($enrollment, 404);

                $id = DB::table('jabalia_behavior_reports')->insertGetId([
                    'organization_id' => $org, 'school_id' => $assignment->school_id,
                    'section_id' => $section, 'enrollment_id' => $enrollment->id,
                    'child_id' => $enrollment->child_id, 'teacher_id' => $actor,
                    'observed_on' => $data['observed_on'], 'observation' => $observation, 'created_at' => now(),
                ]);

                return $this->reply(['report_id' => $id], 201);
            }, 3);
        } catch (QueryException) {
            // The SQL exception may include bindings containing the private observation.
            return $this->reply(['error' => 'تعذّر حفظ التقرير.'], 503);
        }
    }

    public function review(Request $request, string $organizationSlug): JsonResponse
    {
        [$org, $actor] = $this->scope($request, $organizationSlug, JabaliaAccountPolicy::DIRECTOR_ROLE);
        $appointment = SchoolAdministration::directorSchool($request);
        abort_unless($appointment && (int) $appointment->organization_id === $org
            && DB::table('school_management_assignments')->where('school_id', $appointment->id)
                ->where('user_id', $actor)->where('role', 'director')->whereNull('ends_at')
                ->where('starts_at', '<=', now())->exists(), 404);
        $school = (int) $appointment->id;
        $filters = $request->validate([
            'section_id' => ['nullable', 'integer', 'min:1'],
            'student_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $sections = DB::table('sections as section')->join('grades as grade', 'grade.id', '=', 'section.grade_id')
            ->join('academic_years as year', 'year.id', '=', 'section.academic_year_id')
            ->where('grade.school_id', $school)->where('year.school_id', $school);
        if (isset($filters['section_id'])) {
            abort_unless((clone $sections)->where('section.id', $filters['section_id'])->exists(), 404);
        }
        $classes = $sections->orderByDesc('year.starts_on')->orderBy('grade.position')->orderBy('section.id')
            ->get(['section.id as section_id', 'section.name as section_name', 'grade.name as grade_name', 'year.name as year_name']);

        $records = DB::table('jabalia_behavior_reports as report')
            ->join('sections as section', 'section.id', '=', 'report.section_id')
            ->join('grades as grade', 'grade.id', '=', 'section.grade_id')
            ->join('academic_years as year', 'year.id', '=', 'section.academic_year_id')
            ->join('children as child', 'child.id', '=', 'report.child_id')
            ->join('users as teacher', 'teacher.id', '=', 'report.teacher_id')
            ->where('report.organization_id', $org)->where('report.school_id', $school)
            ->where('child.organization_id', $org)->where('grade.school_id', $school)->where('year.school_id', $school);
        $reportedStudents = (clone $records)->distinct()->orderBy('child.name')->orderBy('child.id')
            ->get(['child.id as student_id', 'child.name as student_name', 'report.section_id']);
        $reports = $records
            ->when(isset($filters['section_id']), fn ($query) => $query->where('report.section_id', $filters['section_id']))
            ->when(isset($filters['student_id']), fn ($query) => $query->where('report.child_id', $filters['student_id']))
            ->orderByDesc('report.observed_on')->orderByDesc('report.id')
            ->paginate(20, ['report.id', 'report.observed_on', 'report.observation', 'report.created_at',
                'child.name as student_name', 'teacher.name as teacher_name',
                'section.name as section_name', 'grade.name as grade_name', 'year.name as year_name']);

        return $this->reply(['school_name' => $appointment->name, 'sections' => $classes, 'students' => $reportedStudents, 'reports' => [
            'data' => $reports->items(), 'current_page' => $reports->currentPage(), 'last_page' => $reports->lastPage(),
        ]]);
    }
}
