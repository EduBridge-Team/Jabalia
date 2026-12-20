<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class JabaliaStudentRoster
{
    public static function currentYear(int $school, int $year, bool $lock = false): ?object
    {
        $query = DB::table('academic_years')->where('school_id', $school)->where('id', $year)->where('is_current', true);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private static function sections(int $school, int $year): Builder
    {
        return DB::table('sections as section')->join('grades as grade', 'grade.id', '=', 'section.grade_id')
            ->where('grade.school_id', $school)->where('grade.is_active', true)->where('section.academic_year_id', $year);
    }

    private static function currentEnrollment(int $child, int $year): Builder
    {
        return DB::table('student_enrollments as enrollment')->join('sections as section', 'section.id', '=', 'enrollment.section_id')
            ->join('academic_years as year', 'year.id', '=', 'section.academic_year_id')
            ->where('enrollment.child_id', $child)->where('enrollment.status', 'active')
            ->where(fn ($q) => $q->where('section.academic_year_id', $year)->orWhere('year.is_current', true));
    }

    /** Inspect only the selected school and academic year; never create or approve an admission. */
    public static function inspect(int $organization, int $school, object $year, array $rows, bool $lock = false): array
    {
        $sections = self::sections($school, $year->id)->whereIn('section.id', array_column($rows, 'section_id'))
            ->get(['section.id', 'section.name', 'section.capacity', 'grade.name as grade_name'])->keyBy('id');
        $identities = DB::table('children')->where('organization_id', $organization)
            ->whereIn('child_national_id', array_column($rows, 'national_id'))
            ->where(fn ($q) => $q->whereExists(function ($requests) use ($school) {
                $requests->selectRaw('1')->from('school_enrollment_requests as request')
                    ->whereColumn('request.child_id', 'children.id')->where('request.school_id', $school);
            })->orWhereExists(function ($enrollments) use ($school) {
                $enrollments->selectRaw('1')->from('student_enrollments as enrollment')
                    ->join('sections as section', 'section.id', '=', 'enrollment.section_id')
                    ->join('grades as grade', 'grade.id', '=', 'section.grade_id')
                    ->whereColumn('enrollment.child_id', 'children.id')->where('grade.school_id', $school);
            }))
            ->get(['id', 'child_national_id'])->groupBy('child_national_id');
        $idCounts = array_count_values(array_column($rows, 'national_id'));
        $reserved = [];
        $results = [];
        foreach ($rows as $row) {
            $result = ['row' => $row['row']];
            $id = $row['national_id'];
            $matches = $identities->get($id, collect());
            $section = $sections->get($row['section_id']);
            if ($idCounts[$id] > 1) {
                $result['status'] = 'duplicate_id';
            } elseif (! $section) {
                $result['status'] = 'section';
            } elseif ($matches->isEmpty()) {
                $result['status'] = 'no_match';
            } elseif ($matches->count() !== 1) {
                $result['status'] = 'ambiguous';
            } else {
                $child = (int) $matches->first()->id;
                $result += self::eligibility($child, $school, $year, $section, $reserved, $lock);
                if ($result['status'] === 'eligible') {
                    $reserved[$section->id] = ($reserved[$section->id] ?? 0) + 1;
                }
            }
            $results[] = $result;
        }

        return $results;
    }

    private static function eligibility(int $child, int $school, object $year, object $section, array $reserved, bool $lock): array
    {
        $current = self::currentEnrollment($child, $year->id)->pluck('enrollment.section_id');
        if ($current->isNotEmpty()) {
            return ['status' => $current->count() === 1 && (int) $current->first() === (int) $section->id ? 'already_present' : 'different_placement', 'child_id' => $child];
        }
        if (DB::table('student_enrollments')->where('child_id', $child)->where('section_id', $section->id)->exists()) {
            return ['status' => 'prior_placement'];
        }
        $requests = DB::table('school_enrollment_requests')->where('child_id', $child)->orderByDesc('id');
        $clearance = ($lock ? $requests->lockForUpdate() : $requests)->first(['id', 'version', 'school_id', 'status', 'decided_by', 'decided_at']);
        $today = CarbonImmutable::today('Asia/Hebron')->toDateString();
        if (! $clearance || (int) $clearance->school_id !== $school || $clearance->status !== 'approved'
            || ! $clearance->decided_by || ! $clearance->decided_at
            || substr($clearance->decided_at, 0, 10) < $year->starts_on || substr($clearance->decided_at, 0, 10) > min($year->ends_on, $today)) {
            return ['status' => 'admission_review'];
        }
        if ($section->capacity !== null) {
            $count = DB::table('student_enrollments')->where('section_id', $section->id)->where('status', 'active')->count();
            if ($count + ($reserved[$section->id] ?? 0) >= (int) $section->capacity) {
                return ['status' => 'full'];
            }
        }

        return ['status' => 'eligible', 'child_id' => $child, 'approval_id' => (int) $clearance->id, 'approval_version' => (int) $clearance->version];
    }
}
