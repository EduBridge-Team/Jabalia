<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAccountPolicy;
use App\Support\JabaliaTeachingAssignments;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JabaliaTeachingSubmissionController extends Controller
{
    private function context(Request $request, string $slug, string $role, bool $lock = false): array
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

    private function records(int $org): Builder
    {
        return DB::table('jabalia_teaching_submissions as item')
            ->join('sections as section', 'section.id', '=', 'item.section_id')
            ->join('grades as grade', 'grade.id', '=', 'section.grade_id')
            ->join('subjects as subject', 'subject.id', '=', 'item.subject_id')
            ->join('schools as school', 'school.id', '=', 'item.school_id')
            ->join('users as teacher', 'teacher.id', '=', 'item.teacher_id')
            ->where('item.organization_id', $org)->where('school.organization_id', $org)->where('school.is_active', true)
            ->select([
                'item.id', 'item.kind', 'item.title', 'item.content', 'item.created_at', 'item.approved_at',
                'item.lesson_on', 'item.period_number', 'item.term_name', 'item.timetable_entry_id', 'item.academic_term_id',
                'item.section_id', 'item.subject_id', 'item.teacher_id', 'item.school_id',
                'section.name as section_name', 'grade.name as grade_name', 'subject.name as subject_name',
                'school.name as school_name', 'teacher.name as teacher_name',
            ]);
    }

    private function page(Request $request, Builder $records): JsonResponse
    {
        $filters = $request->validate([
            'kind' => ['nullable', 'in:lesson_prep,teaching_plan'],
            'status' => ['nullable', 'in:pending,approved'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        if (isset($filters['kind'])) {
            $records->where('item.kind', $filters['kind']);
        }
        if (($filters['status'] ?? null) === 'pending') {
            $records->whereNull('item.approved_at');
        } elseif (($filters['status'] ?? null) === 'approved') {
            $records->whereNotNull('item.approved_at');
        }
        $items = $records->orderByDesc('item.id')->paginate(20);

        return response()->json(['submissions' => $items]);
    }

    private function school(int $org, int $school, bool $lock = false): void
    {
        $schools = DB::table('schools')->where('id', $school)->where('organization_id', $org)->where('is_active', true);
        abort_unless(($lock ? $schools->lockForUpdate() : $schools)->first(), 404);
    }

    public function options(Request $request, string $organizationSlug): JsonResponse
    {
        [$org, $teacher] = $this->context($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE);

        return response()->json([
            'periods' => JabaliaTeachingAssignments::periodOptions($org, $teacher)
                ->orderBy('school.name')->orderBy('p.weekday')->orderBy('p.period_number')->get()->unique('timetable_entry_id')->values(),
            'plans' => JabaliaTeachingAssignments::terms($org, $teacher)
                ->orderBy('school.name')->orderBy('g.position')->orderBy('s.name')->orderBy('sub.name')->orderBy('term.position')->get()
                ->unique(fn ($row) => $row->section_id.':'.$row->subject_id.':'.$row->academic_term_id)->values(),
        ]);
    }

    public function mine(Request $request, string $organizationSlug): JsonResponse
    {
        [$org, $teacher] = $this->context($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE);

        return $this->page($request, $this->records($org)->where('item.teacher_id', $teacher));
    }

    public function submit(Request $request, string $organizationSlug): JsonResponse
    {
        $this->context($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE);
        $data = $request->validate([
            'kind' => ['required', 'in:lesson_prep,teaching_plan'],
            'title' => ['required', 'string', 'max:160'],
            'content' => ['required', 'string', 'max:12000'],
            'timetable_entry_id' => ['required_if:kind,lesson_prep', 'prohibited_unless:kind,lesson_prep', 'integer', 'min:1'],
            'lesson_on' => ['required_if:kind,lesson_prep', 'prohibited_unless:kind,lesson_prep', 'date_format:Y-m-d'],
            'section_id' => ['required_if:kind,teaching_plan', 'prohibited_unless:kind,teaching_plan', 'integer', 'min:1'],
            'subject_id' => ['required_if:kind,teaching_plan', 'prohibited_unless:kind,teaching_plan', 'integer', 'min:1'],
            'academic_term_id' => ['required_if:kind,teaching_plan', 'prohibited_unless:kind,teaching_plan', 'integer', 'min:1'],
            'teacher_id' => ['prohibited'],
            'school_id' => ['prohibited'],
            'approved_at' => ['prohibited'],
            'approved_by' => ['prohibited'],
        ]);

        return DB::transaction(function () use ($request, $organizationSlug, $data) {
            [$org, $teacher] = $this->context($request, $organizationSlug, JabaliaAccountPolicy::TEACHER_ROLE, true);
            if ($data['kind'] === 'lesson_prep') {
                $targets = JabaliaTeachingAssignments::periodsOn($org, $teacher, $data['lesson_on'])
                    ->where('p.id', $data['timetable_entry_id'])->lockForUpdate()->get();
                $target = $targets->first(fn ($period) => JabaliaTeachingAssignments::lessonDateMatches($period, $data['lesson_on']));
                if (! $target) {
                    throw ValidationException::withMessages(['lesson_on' => 'اختر تاريخاً يوافق حصة مجدولة ضمن تكليفك الحالي.']);
                }
                $context = ['timetable_entry_id' => $target->timetable_entry_id, 'lesson_on' => $data['lesson_on'],
                    'period_number' => $target->period_number];
            } else {
                $target = JabaliaTeachingAssignments::terms($org, $teacher)
                    ->where('a.section_id', $data['section_id'])->where('a.subject_id', $data['subject_id'])
                    ->where('term.id', $data['academic_term_id'])->lockForUpdate()->first();
                if (! $target) {
                    throw ValidationException::withMessages(['academic_term_id' => 'اختر فصلاً دراسياً ومادة وشعبة ضمن تكليفك الحالي.']);
                }
                $context = ['academic_term_id' => $target->academic_term_id, 'term_name' => $target->term_name];
            }
            $id = DB::table('jabalia_teaching_submissions')->insertGetId([
                ...$context, 'organization_id' => $org, 'school_id' => $target->school_id, 'teacher_id' => $teacher,
                'section_id' => $target->section_id, 'subject_id' => $target->subject_id,
                'kind' => $data['kind'], 'title' => $data['title'], 'content' => $data['content'],
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return response()->json(['submission' => $this->records($org)->where('item.id', $id)->first()], 201);
        }, 3);
    }

    public function review(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        [$org] = $this->context($request, $organizationSlug, JabaliaAccountPolicy::DIRECTOR_ROLE);
        $this->school($org, $school);

        return $this->page($request, $this->records($org)->where('item.school_id', $school));
    }

    public function approve(Request $request, string $organizationSlug, int $school, int $submission): JsonResponse
    {
        return DB::transaction(function () use ($request, $organizationSlug, $school, $submission) {
            [$org, $director] = $this->context($request, $organizationSlug, JabaliaAccountPolicy::DIRECTOR_ROLE, true);
            $this->school($org, $school, true);
            $query = DB::table('jabalia_teaching_submissions')->where('organization_id', $org)
                ->where('school_id', $school)->where('id', $submission);
            $row = $query->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if((int) $row->teacher_id === $director, 403);
            abort_if($row->approved_at !== null, 409, 'سبق اعتماد هذا الطلب.');

            $query->update(['approved_by' => $director, 'approved_at' => now(), 'updated_at' => now()]);

            return response()->json(['submission' => $this->records($org)->where('item.id', $submission)->first()]);
        }, 3);
    }
}
