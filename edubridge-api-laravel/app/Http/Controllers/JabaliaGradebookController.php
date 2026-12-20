<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAccountPolicy;
use App\Support\JabaliaMarks;
use App\Support\JabaliaTeachingAssignments;
use App\Support\SchoolAdministration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class JabaliaGradebookController extends Controller
{
    private function teacher(Request $request, string $slug, bool $lock = false): array
    {
        $org = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        abort_unless($slug === config('jabalia.organization_slug') && ($org->slug ?? null) === $slug
            && ($actor->role ?? null) === JabaliaAccountPolicy::TEACHER_ROLE && ($actor->id ?? null), 403);
        $organization = DB::table('organizations')->where('id', $org->id)->where('slug', $slug)->where('is_active', true);
        abort_unless(($lock ? $organization->lockForUpdate() : $organization)->first(), 403);
        $membership = DB::table('organization_user')->where('organization_id', $org->id)->where('user_id', $actor->id)
            ->where('role', 'teacher')->where('is_active', true);
        abort_unless(($lock ? $membership->lockForUpdate() : $membership)->first(), 403);

        return [(int) $org->id, (int) $actor->id];
    }

    private function today(): string
    {
        return CarbonImmutable::today('Asia/Hebron')->toDateString();
    }

    private function reply(array $data): JsonResponse
    {
        return response()->json($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function open(object $course): bool
    {
        return $course->term_starts_on <= $this->today() && $course->term_ends_on >= $this->today();
    }

    private function teacherTerms(int $org, int $teacher): Builder
    {
        return JabaliaTeachingAssignments::terms($org, $teacher)->addSelect('term.ends_on as term_ends_on');
    }

    public function options(Request $request, string $organizationSlug): JsonResponse
    {
        [$org, $teacher] = $this->teacher($request, $organizationSlug);
        $options = $this->teacherTerms($org, $teacher)->orderBy('school.name')->orderBy('g.position')
            ->orderBy('s.id')->orderBy('sub.name')->orderBy('term.position')->get()
            ->unique(fn ($row) => "$row->section_id:$row->subject_id:$row->academic_term_id")->values()
            ->map(fn ($row) => [...(array) $row, 'can_edit' => $this->open($row)]);

        return $this->reply(['options' => $options, 'components' => JabaliaMarks::COMPONENTS]);
    }

    private function course(int $org, int $teacher, int $section, int $subject, int $term, bool $lock = false): object
    {
        $query = $this->teacherTerms($org, $teacher)->where('s.id', $section)->where('sub.id', $subject)->where('term.id', $term);
        $course = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($course, 404);

        return $course;
    }

    private function roster(int $org, int $section): Builder
    {
        return DB::table('children as child')->join('student_enrollments as enrollment', 'enrollment.child_id', '=', 'child.id')
            ->where('child.organization_id', $org)->where('enrollment.section_id', $section)
            ->where('enrollment.status', 'active')->whereNull('enrollment.left_on')
            ->where(fn ($query) => $query->whereNull('enrollment.enrolled_on')->orWhere('enrollment.enrolled_on', '<=', $this->today()));
    }

    private function marks(int $org, int $school, int $section, int $subject, int $term): Builder
    {
        return DB::table('jabalia_term_marks')->where('organization_id', $org)->where('school_id', $school)
            ->where('section_id', $section)->where('subject_id', $subject)->where('academic_term_id', $term);
    }

    public function teacherRoster(Request $request, string $organizationSlug, int $section, int $subject, int $term): JsonResponse
    {
        [$org, $teacher] = $this->teacher($request, $organizationSlug);
        $course = $this->course($org, $teacher, $section, $subject, $term);
        $marks = $this->marks($org, (int) $course->school_id, $section, $subject, $term)->get()->keyBy('child_id');
        $students = $this->roster($org, $section)->orderBy('child.name')->orderBy('child.id')
            ->get(['child.id as child_id', 'child.name as child_name'])->unique('child_id')->values()
            ->map(function ($student) use ($marks, $course, $teacher) {
                $record = $marks->get($student->child_id);

                return ['child_id' => (int) $student->child_id, 'child_name' => $student->child_name,
                    'version' => (int) ($record?->version ?? 0), 'can_edit' => $this->open($course) && (! $record || (int) $record->teacher_id === $teacher),
                    ...JabaliaMarks::present($record)];
            });

        return $this->reply(['course' => [...(array) $course, 'can_edit' => $this->open($course)], 'students' => $students]);
    }

    public function save(Request $request, string $organizationSlug, int $section, int $subject, int $term): JsonResponse
    {
        $this->teacher($request, $organizationSlug);
        $componentRules = implode(',', array_keys(JabaliaMarks::COMPONENTS));
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*' => ['required', 'array:child_id,version,marks'],
            'rows.*.child_id' => ['required', 'integer', 'min:1', 'distinct'],
            'rows.*.version' => ['required', 'integer', 'min:0', 'max:2147483646'],
            'rows.*.marks' => ['required', "array:$componentRules", 'min:1'],
            'rows.*.marks.*' => ['required', 'string', 'max:2'],
        ]);
        $updates = [];
        foreach ($data['rows'] as $row) {
            $normalized = [];
            foreach ($row['marks'] as $component => $value) {
                try {
                    $normalized[$component] = JabaliaMarks::score($value, JabaliaMarks::COMPONENTS[$component]);
                } catch (InvalidArgumentException) {
                    throw ValidationException::withMessages(['rows' => ['أدخل علامات صحيحة دون كسور وضمن حدود كل اختبار.']]);
                }
            }
            $updates[(int) $row['child_id']] = ['version' => (int) $row['version'], 'marks' => $normalized];
        }
        ksort($updates);

        return DB::transaction(function () use ($request, $organizationSlug, $section, $subject, $term, $updates) {
            [$org, $teacher] = $this->teacher($request, $organizationSlug, true);
            $course = $this->course($org, $teacher, $section, $subject, $term, true);
            abort_unless($this->open($course), 409, 'إدخال العلامات متاح فقط خلال الفصل الدراسي.');
            $school = (int) $course->school_id;
            $children = $this->roster($org, $section)->whereIn('child.id', array_keys($updates))
                ->orderBy('child.id')->lockForUpdate()->get(['child.id'])->pluck('id')->unique();
            abort_unless($children->count() === count($updates), 422, 'يوجد طالب غير مسجّل في الصف المحدد.');
            $current = $this->marks($org, $school, $section, $subject, $term)->whereIn('child_id', array_keys($updates))
                ->orderBy('child_id')->lockForUpdate()->get()->keyBy('child_id');
            foreach ($updates as $child => $update) {
                $record = $current->get($child);
                abort_if($record && (int) $record->teacher_id !== $teacher, 403);
                abort_unless((int) ($record?->version ?? 0) === $update['version'], 409, 'تغيّرت العلامات. أعد تحميل القائمة.');
            }
            $saved = [];
            foreach ($updates as $child => $update) {
                $record = $current->get($child);
                $values = $update['marks'];
                $version = (int) ($record?->version ?? 0) + 1;
                $mutated = [...$values, 'version' => $version, 'updated_at' => now()];
                if ($record) {
                    DB::table('jabalia_term_marks')->where('id', $record->id)->update($mutated);
                } else {
                    DB::table('jabalia_term_marks')->insert([
                        'organization_id' => $org, 'school_id' => $school, 'section_id' => $section, 'subject_id' => $subject,
                        'academic_term_id' => $term, 'child_id' => $child, 'teacher_id' => $teacher,
                        ...$mutated, 'created_at' => now(),
                    ]);
                }
                $merged = (object) array_replace((array) $record, $values);
                $saved[] = ['child_id' => $child, 'version' => $version, 'can_edit' => true, ...JabaliaMarks::present($merged)];
            }

            return $this->reply(['saved' => $saved]);
        }, 3);
    }

    private function reviewScope(Request $request, string $slug, bool $homeroom): array
    {
        if ($homeroom) {
            [$organization, $teacher] = $this->teacher($request, $slug);

            return [$organization, $teacher, null];
        }
        $org = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        abort_unless($slug === config('jabalia.organization_slug') && ($org->slug ?? null) === $slug
            && ($actor->role ?? null) === JabaliaAccountPolicy::DIRECTOR_ROLE && ($actor->id ?? null), 403);
        $member = DB::table('organization_user')->where('organization_id', $org->id)->where('user_id', $actor->id)
            ->where('is_active', true)->whereIn('role', config('jabalia.director_membership_roles'))->exists();
        $school = $member ? SchoolAdministration::directorSchool($request) : null;
        abort_unless($school && (int) $school->organization_id === (int) $org->id
            && DB::table('school_management_assignments')->where('school_id', $school->id)->where('user_id', $actor->id)
                ->where('role', 'director')->whereNull('ends_at')->where('starts_at', '<=', now())->exists(), 404);

        return [(int) $org->id, null, (int) $school->id];
    }

    private function reviewCourses(int $org, ?int $teacher, ?int $school): Builder
    {
        return DB::table('sections as s')->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('schools as school', 'school.id', '=', 'g.school_id')
            ->join('academic_years as y', 'y.id', '=', 's.academic_year_id')
            ->join('academic_terms as term', 'term.academic_year_id', '=', 'y.id')
            ->whereColumn('y.school_id', 'school.id')->where('school.is_active', true)->where('school.organization_id', $org)
            ->when($teacher !== null, fn ($q) => $q->where('s.homeroom_teacher_id', $teacher)->where('y.is_current', true),
                fn ($q) => $q->where('school.id', $school));
    }

    public function directorReview(Request $request, string $organizationSlug): JsonResponse
    {
        return $this->review($request, $organizationSlug, false);
    }

    public function homeroomReview(Request $request, string $organizationSlug): JsonResponse
    {
        return $this->review($request, $organizationSlug, true);
    }

    private function review(Request $request, string $slug, bool $homeroom): JsonResponse
    {
        [$org, $teacher, $school] = $this->reviewScope($request, $slug, $homeroom);
        $data = $request->validate(['section_id' => ['required_with:term_id', 'nullable', 'integer', 'min:1'],
            'term_id' => ['required_with:section_id', 'nullable', 'integer', 'min:1'],
            'child_id' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $scope = $this->reviewCourses($org, $teacher, $school);
        if (! isset($data['section_id'], $data['term_id'])) {
            $options = $scope->orderByDesc('y.starts_on')->orderBy('school.name')->orderBy('g.position')
                ->orderBy('s.id')->orderBy('term.position')->get(['s.id as section_id', 'g.name as grade_name', 's.name as section_name',
                    'term.id as academic_term_id', 'term.name as term_name', 'y.name as year_name', 'school.name as school_name']);

            return $this->reply(['options' => $options]);
        }
        $course = $scope->where('s.id', $data['section_id'])->where('term.id', $data['term_id'])->first(['school.id as school_id']);
        abort_unless($course, 404);
        $records = DB::table('jabalia_term_marks as mark')->join('children as child', 'child.id', '=', 'mark.child_id')
            ->join('subjects as subject', 'subject.id', '=', 'mark.subject_id')
            ->where('mark.organization_id', $org)->where('child.organization_id', $org)->where('mark.school_id', $course->school_id)
            ->where('subject.school_id', $course->school_id)->where('mark.section_id', $data['section_id'])->where('mark.academic_term_id', $data['term_id']);
        $students = (clone $records)->distinct()->orderBy('child.name')->orderBy('child.id')->get(['child.id as child_id', 'child.name as child_name']);
        $list = $records->when(isset($data['child_id']), fn ($q) => $q->where('mark.child_id', $data['child_id']))
            ->orderBy('child.name')->orderBy('child.id')->orderBy('subject.name')->orderBy('mark.id')
            ->paginate(50, ['mark.id', 'mark.child_id', 'child.name as child_name', 'subject.name as subject_name', 'mark.subject_id',
                'mark.monthly_one', 'mark.midterm', 'mark.monthly_two', 'mark.final_exam']);

        return $this->reply(['students' => $students, 'page' => $list->currentPage(), 'last_page' => $list->lastPage(),
            'records' => $list->getCollection()->map(fn ($row) => ['id' => $row->id, 'child_id' => $row->child_id, 'child_name' => $row->child_name,
                'subject_id' => $row->subject_id, 'subject_name' => $row->subject_name, ...JabaliaMarks::present($row)])->values()]);
    }
}
