<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class JabaliaTeachingAssignments
{
    private static function current(int $organization, int $teacher): Builder
    {
        $today = CarbonImmutable::today('Asia/Hebron')->toDateString();

        return DB::table('teacher_assignments as a')
            ->join('sections as s', 's.id', '=', 'a.section_id')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('academic_years as y', 'y.id', '=', 's.academic_year_id')
            ->join('schools as school', 'school.id', '=', 'g.school_id')
            ->join('subjects as sub', 'sub.id', '=', 'a.subject_id')
            ->where('a.teacher_id', $teacher)->where('a.status', 'active')
            ->where(fn (Builder $q) => $q->whereNull('a.starts_on')->orWhere('a.starts_on', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('a.ends_on')->orWhere('a.ends_on', '>=', $today))
            ->where('school.organization_id', $organization)->where('school.is_active', true)
            ->where('g.is_active', true)->where('sub.is_active', true)->where('y.is_current', true)
            ->whereColumn('y.school_id', 'school.id')->whereColumn('sub.school_id', 'school.id')
            ->select([
                'a.id as assignment_id', 'a.starts_on as assignment_starts_on', 'a.ends_on as assignment_ends_on',
                'school.id as school_id', 'school.name as school_name', 'y.starts_on as year_starts_on', 'y.ends_on as year_ends_on',
                'g.name as grade_name', 's.id as section_id', 's.name as section_name', 'sub.id as subject_id', 'sub.name as subject_name',
            ]);
    }

    public static function periods(int $organization, int $teacher): Builder
    {
        return self::current($organization, $teacher)
            ->join('timetable_entries as p', function ($join) {
                $join->on('p.school_id', '=', 'school.id')->on('p.academic_year_id', '=', 'y.id')
                    ->on('p.section_id', '=', 's.id')->on('p.subject_id', '=', 'sub.id')->on('p.teacher_id', '=', 'a.teacher_id');
            })->addSelect(['p.id as timetable_entry_id', 'p.weekday', 'p.period_number']);
    }

    public static function hasSemesterTimetable(): bool
    {
        // The manual workflow also works on releases with the original year-wide schedule.
        return class_exists(JabaliaTimetableScope::class) && Schema::hasColumn('timetable_entries', 'academic_term_id');
    }

    public static function periodOptions(int $organization, int $teacher): Builder
    {
        $query = self::periods($organization, $teacher);
        if (self::hasSemesterTimetable()) {
            $query->leftJoin('academic_terms as scheduled_term', function ($join) {
                $join->on('scheduled_term.id', '=', 'p.academic_term_id')
                    ->on('scheduled_term.academic_year_id', '=', 'p.academic_year_id');
            })->addSelect(['scheduled_term.name as scheduled_term_name',
                'scheduled_term.starts_on as scheduled_term_starts_on', 'scheduled_term.ends_on as scheduled_term_ends_on']);
        }

        return $query;
    }

    public static function periodsOn(int $organization, int $teacher, string $date): Builder
    {
        $query = self::periods($organization, $teacher);

        return self::hasSemesterTimetable() ? JabaliaTimetableScope::effectiveOn($query, 'p', $date) : $query;
    }

    public static function terms(int $organization, int $teacher): Builder
    {
        return self::current($organization, $teacher)
            ->join('academic_terms as term', 'term.academic_year_id', '=', 'y.id')
            ->whereColumn('term.starts_on', '>=', 'y.starts_on')->whereColumn('term.ends_on', '<=', 'y.ends_on')
            ->where(fn (Builder $q) => $q->whereNull('a.starts_on')->orWhereColumn('a.starts_on', '<=', 'term.ends_on'))
            ->where(fn (Builder $q) => $q->whereNull('a.ends_on')->orWhereColumn('a.ends_on', '>=', 'term.starts_on'))
            ->addSelect(['term.id as academic_term_id', 'term.name as term_name', 'term.starts_on as term_starts_on']);
    }

    public static function lessonDateMatches(object $period, string $date): bool
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Hebron');

        return $day->dayOfWeekIso === (int) $period->weekday
            && $date >= $period->year_starts_on && $date <= $period->year_ends_on
            && ($period->assignment_starts_on === null || $date >= $period->assignment_starts_on)
            && ($period->assignment_ends_on === null || $date <= $period->assignment_ends_on);
    }
}
