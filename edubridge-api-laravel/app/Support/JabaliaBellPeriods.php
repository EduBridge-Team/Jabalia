<?php

namespace App\Support;

use App\Http\Controllers\JabaliaTimetableSettingsController;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class JabaliaBellPeriods
{
    public const TABLE = 'jabalia_term_bell_periods';

    public static function term(int $school, int $term): Builder
    {
        return DB::table('academic_terms as term')->join('academic_years as y', 'y.id', '=', 'term.academic_year_id')
            ->where('term.id', $term)->where('y.school_id', $school)
            ->select('term.*', 'y.is_current', 'y.starts_on as year_starts_on', 'y.ends_on as year_ends_on');
    }

    public static function editable(object $term): bool
    {
        $today = JabaliaTimetableScope::today();
        return $term->ends_on >= $today && $term->year_ends_on >= $today
            && ($term->is_current || $term->year_starts_on > $today);
    }

    /** Caller already scopes the term to the school. A null term never inherits an override. */
    public static function resolve(int $school, ?int $term): array
    {
        $settings = JabaliaTimetableSettingsController::forSchool($school);
        $periods = $term !== null && Schema::hasTable(self::TABLE)
            ? DB::table(self::TABLE.' as bell')->join('academic_terms as term', 'term.id', '=', 'bell.academic_term_id')
                ->join('academic_years as y', 'y.id', '=', 'term.academic_year_id')
                ->where('bell.academic_term_id', $term)->where('y.school_id', $school)->value('bell.periods') : null;
        return [
            'settings' => $periods === null ? $settings : [...$settings, 'periods' => json_decode($periods, true, flags: JSON_THROW_ON_ERROR)],
            'source' => $periods === null ? 'school' : 'semester',
        ];
    }

    public static function version(array $resolved): string
    {
        return hash('sha256', json_encode($resolved, JSON_THROW_ON_ERROR));
    }

    public static function preservesSlot(object $row, array $settings, bool $ownTimes = false): bool
    {
        if (!in_array((int) $row->weekday, $settings['weekdays'], true)) return false;
        if ($ownTimes) return true;
        $period = $settings['periods'][(int) $row->period_number - 1] ?? null;
        return $period && substr((string) $row->starts_at, 0, 5) === $period['starts_at']
            && substr((string) $row->ends_at, 0, 5) === $period['ends_at'];
    }

    /** The class/year quota must fit every unclosed term, and any year-only schedule. */
    public static function quotaCapacity(int $year, array $schoolSettings, bool $onlyIfCustomized = false): ?int
    {
        if (!Schema::hasTable(self::TABLE)) return $onlyIfCustomized ? null : count($schoolSettings['weekdays']) * count($schoolSettings['periods']);
        $periodsByTerm = DB::table('academic_terms as term')->leftJoin(self::TABLE.' as bell', 'bell.academic_term_id', '=', 'term.id')
            ->where('term.academic_year_id', $year)->where('term.ends_on', '>=', JabaliaTimetableScope::today())->pluck('bell.periods');
        if ($onlyIfCustomized && !$periodsByTerm->contains(fn ($periods) => $periods !== null)) return null;
        $base = count($schoolSettings['periods']);
        $counts = $periodsByTerm->map(fn ($periods) => $periods === null ? $base : count(json_decode($periods, true, flags: JSON_THROW_ON_ERROR)));
        // Keep the existing template cap: a later term may still inherit it.
        $counts->push($base);
        return count($schoolSettings['weekdays']) * $counts->min();
    }

    public static function maxQuota(int $school, int $year): int
    {
        if (!Schema::hasTable('jabalia_section_subject_quotas')) return 0;
        return (int) DB::table('jabalia_section_subject_quotas as quota')->join('sections as s', 's.id', '=', 'quota.section_id')
            ->where('quota.school_id', $school)->where('s.academic_year_id', $year)
            ->groupBy('quota.section_id')->selectRaw('SUM(quota.weekly_periods) AS total')->pluck('total')->max();
    }
}
