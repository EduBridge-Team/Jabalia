<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class JabaliaArchive
{
    public static function today(): string
    {
        return CarbonImmutable::today('Asia/Hebron')->toDateString();
    }

    private static function sections(Builder $query, string $section, int $school): Builder
    {
        return $query->join('sections as s', 's.id', '=', $section)
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('academic_years as y', 'y.id', '=', 's.academic_year_id')
            ->where('g.school_id', $school)->where('y.school_id', $school);
    }

    public static function years(int $school, string $today): Builder
    {
        return DB::table('academic_years')->where('school_id', $school)->where('starts_on', '<=', $today);
    }

    public static function terms(int $school, string $today): Builder
    {
        return DB::table('academic_terms as term')->join('academic_years as y', 'y.id', '=', 'term.academic_year_id')
            ->where('y.school_id', $school)->where('y.starts_on', '<=', $today)->where('term.ends_on', '<', $today);
    }

    public static function students(int $org, int $school, string $today): Builder
    {
        return self::sections(DB::table('student_enrollments as e'), 'e.section_id', $school)
            ->join('children as c', 'c.id', '=', 'e.child_id')->where('c.organization_id', $org)
            ->where('y.starts_on', '<=', $today)
            ->where(fn ($q) => $q->where('y.ends_on', '<', $today)->orWhere(fn ($closed) => $closed
                ->whereIn('e.status', ['withdrawn', 'transferred', 'graduated', 'promoted'])
                ->where(fn ($date) => $date->whereNull('e.left_on')->orWhere('e.left_on', '<=', $today))))
            ->select('e.id', 'c.name as name', 'e.status', 'e.enrolled_on as starts_on', 'e.left_on as ends_on',
                'g.name as grade_name', 's.name as section_name', 'y.name as year_name');
    }

    public static function marks(int $org, int $school, string $today): Builder
    {
        return self::sections(DB::table('jabalia_term_marks as mark'), 'mark.section_id', $school)
            ->join('academic_terms as term', fn ($j) => $j->on('term.id', '=', 'mark.academic_term_id')->on('term.academic_year_id', '=', 'y.id'))
            ->join('children as c', 'c.id', '=', 'mark.child_id')->join('subjects as sub', 'sub.id', '=', 'mark.subject_id')
            ->where('mark.organization_id', $org)->where('mark.school_id', $school)->where('c.organization_id', $org)
            ->where('sub.school_id', $school)->where('term.ends_on', '<', $today)
            ->select('mark.id', 'c.name as name', 'g.name as grade_name', 's.name as section_name', 'sub.name as subject_name',
                'term.name as term_name', 'mark.monthly_one', 'mark.midterm', 'mark.monthly_two', 'mark.final_exam');
    }

    public static function attendance(int $org, int $school, string $today): Builder
    {
        $records = DB::table('attendance_records as record')->join('attendance_sessions as a', 'a.id', '=', 'record.attendance_session_id');

        return self::sections($records, 'a.section_id', $school)
            ->join('children as c', 'c.id', '=', 'record.child_id')->where('c.organization_id', $org)
            ->whereNull('a.period_number')->where('a.status', 'closed')->whereNotNull('record.marked_at')
            ->whereColumn('a.attendance_date', '>=', 'y.starts_on')->whereColumn('a.attendance_date', '<=', 'y.ends_on')
            ->where(fn ($q) => $q->where('y.ends_on', '<', $today)->orWhereExists(function ($terms) use ($today) {
                $terms->selectRaw('1')->from('academic_terms as closed_term')->whereColumn('closed_term.academic_year_id', 'y.id')
                    ->where('closed_term.ends_on', '<', $today)
                    ->whereColumn('a.attendance_date', '>=', 'closed_term.starts_on')->whereColumn('a.attendance_date', '<=', 'closed_term.ends_on');
            }))
            ->select('record.id', 'c.name as name', 'a.attendance_date as date', 'record.status', 'g.name as grade_name', 's.name as section_name');
    }

    public static function timetable(int $school, string $today): Builder
    {
        return self::sections(DB::table('timetable_entries as tt'), 'tt.section_id', $school)
            ->join('subjects as sub', 'sub.id', '=', 'tt.subject_id')->leftJoin('users as teacher', 'teacher.id', '=', 'tt.teacher_id')
            ->leftJoin('academic_terms as term', fn ($j) => $j->on('term.id', '=', 'tt.academic_term_id')->on('term.academic_year_id', '=', 'y.id'))
            ->where('tt.school_id', $school)->where('sub.school_id', $school)->whereColumn('tt.academic_year_id', 'y.id')
            ->where(fn ($q) => $q->where('term.ends_on', '<', $today)->orWhere(fn ($legacy) => $legacy
                ->whereNull('tt.academic_term_id')->where('y.ends_on', '<', $today)))
            ->select('tt.id', 'tt.weekday', 'tt.period_number', 'tt.starts_at', 'tt.ends_at', 'tt.room', 'term.name as term_name',
                'sub.name as name', 'teacher.name as teacher_name', 'g.name as grade_name', 's.name as section_name');
    }

    public static function formerTeachers(int $org, int $school, string $today): Builder
    {
        $canonical = self::sections(DB::table('teacher_assignments as assignment'), 'assignment.section_id', $school)
            ->join('users as u', 'u.id', '=', 'assignment.teacher_id')
            ->join('subjects as sub', 'sub.id', '=', 'assignment.subject_id')->where('sub.school_id', $school)
            ->where('y.starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('assignment.starts_on')->orWhere('assignment.starts_on', '<=', $today))
            ->selectRaw("'assignment' as source")
            ->addSelect('assignment.id', 'u.name as name', 'assignment.starts_on', 'assignment.ends_on', 'y.id as year_id',
                'y.name as year_name', 'g.name as grade_name', 's.name as section_name', 'sub.name as subject_name');

        // Some old assignments survive only in the history table. Do not use
        // its reasons, notes or actor IDs, or duplicate a surviving assignment.
        $history = DB::table('jabalia_teacher_assignment_history as h')->join('users as u', 'u.id', '=', 'h.teacher_id')
            ->leftJoin('sections as s', 's.id', '=', 'h.section_id')->leftJoin('grades as g', 'g.id', '=', 's.grade_id')
            ->leftJoin('academic_years as y', 'y.id', '=', 's.academic_year_id')->leftJoin('subjects as sub', 'sub.id', '=', 'h.subject_id')
            ->where('h.organization_id', $org)->where('h.school_id', $school)->where('h.starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('h.section_id')->orWhere(fn ($section) => $section
                ->where('g.school_id', $school)->where('y.school_id', $school)->where('y.starts_on', '<=', $today)))
            ->where(fn ($q) => $q->whereNull('h.subject_id')->orWhere('sub.school_id', $school))
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('teacher_assignments as live')->whereColumn('live.teacher_id', 'h.teacher_id')
                    ->whereColumn('live.section_id', 'h.section_id')->whereColumn('live.subject_id', 'h.subject_id')
                    ->where(fn ($end) => $end->whereColumn('live.ends_on', 'h.ends_on')->orWhere(fn ($current) => $current
                        ->whereNull('live.ends_on')->whereNull('h.ends_on')))
                    ->where(fn ($start) => $start->whereColumn('live.starts_on', 'h.starts_on')->orWhereNull('live.starts_on'));
            })
            ->selectRaw("'history' as source")
            ->addSelect('h.id', 'u.name as name', 'h.starts_on', 'h.ends_on', 'y.id as year_id',
                'y.name as year_name', 'g.name as grade_name', 's.name as section_name', 'sub.name as subject_name');

        return DB::query()->fromSub(self::onlyFormer($canonical, $org, $school, $today)
            ->unionAll(self::onlyFormer($history, $org, $school, $today)), 'staff');
    }

    private static function onlyFormer(Builder $query, int $org, int $school, string $today): Builder
    {
        return $query->where(fn ($q) => $q->whereExists(function ($member) use ($org) {
            $member->selectRaw('1')->from('organization_user as membership')->whereColumn('membership.user_id', 'u.id')
                ->where('membership.organization_id', $org)->where('membership.role', 'teacher')->where('membership.is_active', false);
        })->orWhereExists(function ($transfer) use ($org, $school, $today) {
            $transfer->selectRaw('1')->from('jabalia_teacher_school_transfers as departure')
                ->whereColumn('departure.teacher_id', 'u.id')->where('departure.organization_id', $org)
                ->where('departure.from_school_id', $school)->where('departure.effective_on', '<=', $today)
                ->whereNotExists(function ($later) use ($org, $school, $today) {
                    $later->selectRaw('1')->from('jabalia_teacher_school_transfers as arrival')->whereColumn('arrival.teacher_id', 'u.id')
                        ->where('arrival.organization_id', $org)->where('arrival.to_school_id', $school)->where('arrival.effective_on', '<=', $today)
                        ->where(fn ($date) => $date->whereColumn('arrival.effective_on', '>', 'departure.effective_on')->orWhere(fn ($same) => $same
                            ->whereColumn('arrival.effective_on', 'departure.effective_on')->whereColumn('arrival.id', '>', 'departure.id')));
                });
        }));
    }

    // Apply this predicate only to the source-school dependency check. Archived lessons remain in place.
    public static function nonArchivedSchedule(Builder $query, string $today): Builder
    {
        return $query->whereNotExists(function ($term) use ($today) {
            $term->selectRaw('1')->from('academic_terms as archived_term')->whereColumn('archived_term.id', 'timetable_entries.academic_term_id')
                ->whereColumn('archived_term.academic_year_id', 'timetable_entries.academic_year_id')->where('archived_term.ends_on', '<', $today);
        })->where(fn ($q) => $q->whereNotNull('timetable_entries.academic_term_id')->orWhereNotExists(function ($year) use ($today) {
            $year->selectRaw('1')->from('academic_years as archived_year')->whereColumn('archived_year.id', 'timetable_entries.academic_year_id')
                ->whereColumn('archived_year.school_id', 'timetable_entries.school_id')->where('archived_year.ends_on', '<', $today);
        }));
    }
}
