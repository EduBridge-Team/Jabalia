<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAccountPolicy;
use App\Support\JabaliaArchive;
use App\Support\JabaliaMarks;
use App\Support\SchoolAdministration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JabaliaArchiveController extends Controller
{
    private function access(Request $request, string $slug): array
    {
        $org = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        abort_unless($slug === config('jabalia.organization_slug') && ($org->slug ?? null) === $slug
            && ($actor->role ?? null) === JabaliaAccountPolicy::DIRECTOR_ROLE && ($actor->id ?? null), 403);
        $school = SchoolAdministration::directorSchool($request);
        abort_unless($school && (int) $school->organization_id === (int) $org->id
            && DB::table('school_management_assignments')->where('school_id', $school->id)->where('user_id', $actor->id)
                ->where('role', 'director')->whereNull('ends_at')->where('starts_at', '<=', now())->exists(), 403);

        return [(int) $org->id, $school];
    }

    public function options(Request $request, string $organizationSlug): JsonResponse
    {
        [, $school] = $this->access($request, $organizationSlug);
        $today = JabaliaArchive::today();
        $years = JabaliaArchive::years($school->id, $today)->orderByDesc('starts_on')->orderByDesc('id')
            ->get(['id', 'name', 'ends_on'])->map(fn ($row) => ['id' => $row->id, 'name' => $row->name, 'closed' => $row->ends_on < $today]);
        $terms = JabaliaArchive::terms($school->id, $today)->orderByDesc('y.starts_on')->orderBy('term.position')->orderBy('term.id')
            ->get(['term.id', 'term.name', 'term.academic_year_id']);

        return $this->reply(['school_name' => $school->name, 'years' => $years, 'terms' => $terms]);
    }

    public function rows(Request $request, string $organizationSlug, string $view): JsonResponse
    {
        [$org, $school] = $this->access($request, $organizationSlug);
        $data = $request->validate([
            'year_id' => [$view === 'staff' ? 'nullable' : 'required', 'integer', 'min:1'],
            'term_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $today = JabaliaArchive::today();
        $year = null;
        $term = null;
        if (isset($data['year_id'])) {
            $year = JabaliaArchive::years($school->id, $today)->where('id', $data['year_id'])->first();
            abort_unless($year, 404);
        }
        if (isset($data['term_id'])) {
            abort_unless($year && in_array($view, ['marks', 'attendance', 'timetable'], true), 422);
            $term = JabaliaArchive::terms($school->id, $today)->where('term.id', $data['term_id'])
                ->where('y.id', $year->id)->first(['term.id', 'term.starts_on', 'term.ends_on']);
            abort_unless($term, 404);
        }
        $query = match ($view) {
            'students' => JabaliaArchive::students($org, $school->id, $today)->orderBy('c.name')->orderBy('e.id'),
            'marks' => JabaliaArchive::marks($org, $school->id, $today)->orderBy('c.name')->orderBy('sub.name')->orderBy('mark.id'),
            'attendance' => JabaliaArchive::attendance($org, $school->id, $today)->orderByDesc('a.attendance_date')->orderBy('c.name')->orderBy('record.id'),
            'timetable' => JabaliaArchive::timetable($school->id, $today)->orderBy('g.position')->orderBy('s.name')->orderBy('tt.weekday')->orderBy('tt.period_number')->orderBy('tt.id'),
            'staff' => JabaliaArchive::formerTeachers($org, $school->id, $today)->orderBy('staff.name')->orderByDesc('staff.starts_on')->orderBy('staff.source')->orderBy('staff.id'),
            default => abort(404),
        };
        if ($year) {
            $query->where($view === 'staff' ? 'staff.year_id' : 'y.id', $year->id);
        }
        if ($term) {
            match ($view) {
                'attendance' => $query->whereBetween('a.attendance_date', [$term->starts_on, $term->ends_on]),
                'marks', 'timetable' => $query->where('term.id', $term->id),
            };
        }
        $rows = $query->paginate(40);
        $items = $rows->getCollection()->map(function ($row) use ($view) {
            if ($view === 'staff') {
                $result = (array) $row;
                $result['id'] = $row->source.':'.$row->id;
                unset($result['source'], $result['year_id']);

                return $result;
            }
            if ($view !== 'marks') {
                return (array) $row;
            }
            $result = array_diff_key((array) $row, JabaliaMarks::COMPONENTS);

            return [...$result, ...JabaliaMarks::present($row)];
        });

        return $this->reply(['records' => $items, 'page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]);
    }

    private function reply(array $body): JsonResponse
    {
        return response()->json($body, 200, ['Cache-Control' => 'private, no-store']);
    }
}
