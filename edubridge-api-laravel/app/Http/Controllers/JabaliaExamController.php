<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAccountPolicy;
use App\Support\SchoolAdministration;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JabaliaExamController extends Controller
{
    private const TABLE = 'jabalia_exams';

    private function school(Request $request, string $slug, bool $lock = false): int
    {
        $tenant = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        abort_unless($slug === config('jabalia.organization_slug') && ($tenant->slug ?? null) === $slug
            && ($actor->role ?? null) === JabaliaAccountPolicy::DIRECTOR_ROLE && ($actor->id ?? null), 403);

        $org = DB::table('organizations')->where('id', $tenant->id)->where('slug', $slug)->where('is_active', true);
        abort_unless(($lock ? $org->lockForUpdate() : $org)->first(), 403);
        $school = SchoolAdministration::directorSchool($request, $lock);
        abort_unless($school && (int) $school->organization_id === (int) $tenant->id, 404);

        $membership = DB::table('organization_user')->where('organization_id', $tenant->id)->where('user_id', $actor->id)
            ->where('is_active', true)->whereIn('role', config('jabalia.director_membership_roles'));
        abort_unless(($lock ? $membership->lockForUpdate() : $membership)->first(), 403);
        $appointment = DB::table('school_management_assignments')->where('school_id', $school->id)->where('user_id', $actor->id)
            ->where('role', 'director')->whereNull('ends_at')->where('starts_at', '<=', now());
        abort_unless(($lock ? $appointment->lockForUpdate() : $appointment)->first(), 404);

        return (int) $school->id;
    }

    private function classes(int $school): Builder
    {
        return DB::table('sections as section')->join('grades as grade', 'grade.id', '=', 'section.grade_id')
            ->join('academic_years as year', 'year.id', '=', 'section.academic_year_id')
            ->where('grade.school_id', $school)->where('year.school_id', $school);
    }

    private function terms(int $school): Builder
    {
        return DB::table('academic_terms as term')->join('academic_years as year', 'year.id', '=', 'term.academic_year_id')
            ->where('year.school_id', $school);
    }

    private function subjects(int $school): Builder
    {
        return DB::table('subjects')->where('school_id', $school)->where('is_active', true);
    }

    private function examScope(int $school, int $section, int $term, bool $lock = false): object
    {
        $query = $this->classes($school)->join('academic_terms as term', 'term.academic_year_id', '=', 'year.id')
            ->where('section.id', $section)->where('term.id', $term);
        $course = ($lock ? $query->lockForUpdate() : $query)->first([
            'term.starts_on', 'term.ends_on', 'year.starts_on as year_starts_on', 'year.ends_on as year_ends_on',
        ]);
        abort_unless($course, 404);

        return $course;
    }

    private function reply(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }

    public function index(Request $request, string $organizationSlug): JsonResponse
    {
        $school = $this->school($request, $organizationSlug);
        $data = $request->validate([
            'section_id' => ['required_with:academic_term_id', 'integer', 'min:1'],
            'academic_term_id' => ['required_with:section_id', 'integer', 'min:1'],
        ]);
        if (! isset($data['section_id'], $data['academic_term_id'])) {
            return $this->reply([
                'sections' => $this->classes($school)->orderByDesc('year.starts_on')->orderBy('grade.position')->orderBy('section.id')
                    ->get(['section.id', 'section.name', 'section.academic_year_id', 'grade.name as grade_name', 'year.name as year_name']),
                'terms' => $this->terms($school)->orderByDesc('year.starts_on')->orderBy('term.position')
                    ->get(['term.id', 'term.academic_year_id', 'term.name', 'term.starts_on', 'term.ends_on']),
                'subjects' => $this->subjects($school)->orderBy('name')->orderBy('id')->get(['id', 'name']),
            ]);
        }
        $this->examScope($school, (int) $data['section_id'], (int) $data['academic_term_id']);
        $exams = DB::table(self::TABLE.' as exam')->join('subjects as subject', 'subject.id', '=', 'exam.subject_id')
            ->where('exam.school_id', $school)->where('subject.school_id', $school)
            ->where('exam.section_id', $data['section_id'])->where('exam.academic_term_id', $data['academic_term_id'])
            ->orderBy('exam.exam_date')->orderBy('exam.starts_at')->orderBy('exam.id')
            ->get(['exam.id', 'exam.subject_id', 'subject.name as subject_name', 'exam.exam_date', 'exam.starts_at', 'exam.ends_at', 'exam.version']);

        return $this->reply(['exams' => $exams]);
    }

    public function store(Request $request, string $organizationSlug): JsonResponse
    {
        return $this->save($request, $organizationSlug, null);
    }

    public function update(Request $request, string $organizationSlug, int $exam): JsonResponse
    {
        return $this->save($request, $organizationSlug, $exam);
    }

    private function save(Request $request, string $slug, ?int $exam): JsonResponse
    {
        $this->school($request, $slug);
        $data = $request->validate([
            'section_id' => $exam === null ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'academic_term_id' => $exam === null ? ['required', 'integer', 'min:1'] : ['prohibited'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'exam_date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'version' => $exam === null ? ['prohibited'] : ['required', 'integer', 'min:1'],
            'school_id' => ['prohibited'], 'organization_id' => ['prohibited'],
        ]);

        return DB::transaction(function () use ($request, $slug, $exam, $data) {
            // The school and organization rows are locked before any overlap query.
            // In particular, two first inserts for an empty class/day still serialize.
            $school = $this->school($request, $slug, true);
            $row = $exam === null ? null : $this->storedExam($school, $exam);
            if ($row && (int) $row->version !== (int) $data['version']) {
                return $this->stale();
            }
            $section = (int) ($row->section_id ?? $data['section_id']);
            $term = (int) ($row->academic_term_id ?? $data['academic_term_id']);
            $scope = $this->examScope($school, $section, $term, true);
            abort_unless($this->subjects($school)->where('id', $data['subject_id'])->lockForUpdate()->first(), 404);
            if ($data['exam_date'] < max($scope->starts_on, $scope->year_starts_on)
                || $data['exam_date'] > min($scope->ends_on, $scope->year_ends_on)) {
                return $this->reply(['error' => 'اختر تاريخًا ضمن الفصل الدراسي المحدد.', 'code' => 'exam_date_outside_term'], 422);
            }
            $values = [
                'subject_id' => (int) $data['subject_id'], 'exam_date' => $data['exam_date'],
                'starts_at' => $data['starts_at'].':00', 'ends_at' => $data['ends_at'].':00',
            ];
            $overlap = DB::table(self::TABLE)->where('school_id', $school)->where('section_id', $section)
                ->where('exam_date', $values['exam_date'])->where('starts_at', '<', $values['ends_at'])
                ->where('ends_at', '>', $values['starts_at'])->when($exam !== null, fn ($q) => $q->where('id', '!=', $exam));
            if ($overlap->exists()) {
                return $this->reply(['error' => 'يتداخل هذا الاختبار مع اختبار آخر للشعبة نفسها.', 'code' => 'exam_overlap'], 409);
            }
            if ($row) {
                $version = (int) $row->version + 1;
                DB::table(self::TABLE)->where('school_id', $school)->where('id', $exam)->update([...$values, 'version' => $version]);

                return $this->reply(['id' => $exam, 'version' => $version]);
            }
            $id = DB::table(self::TABLE)->insertGetId([...$values, 'school_id' => $school, 'section_id' => $section, 'academic_term_id' => $term]);

            return $this->reply(['id' => $id, 'version' => 1], 201);
        }, 3);
    }

    private function storedExam(int $school, int $exam): object
    {
        $row = DB::table(self::TABLE)->where('school_id', $school)->where('id', $exam)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    private function stale(): JsonResponse
    {
        return $this->reply(['error' => 'تغيّر الاختبار. حدّث الجدول وراجع التغيير قبل المحاولة من جديد.', 'code' => 'exam_stale'], 409);
    }

    public function destroy(Request $request, string $organizationSlug, int $exam): JsonResponse
    {
        $this->school($request, $organizationSlug);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        return DB::transaction(function () use ($request, $organizationSlug, $exam, $data) {
            $school = $this->school($request, $organizationSlug, true);
            $row = $this->storedExam($school, $exam);
            $this->examScope($school, (int) $row->section_id, (int) $row->academic_term_id, true);
            if ((int) $row->version !== (int) $data['version']) {
                return $this->stale();
            }
            DB::table(self::TABLE)->where('school_id', $school)->where('id', $exam)->delete();

            return $this->reply(['deleted' => true]);
        }, 3);
    }
}
