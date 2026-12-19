<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final class JabaliaTimetableScope
{
    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Hebron')->toDateString();
    }

    /**
     * Explicit term rows apply on their term dates. Keep the unassigned legacy
     * schedule until the first populated semester starts for this school/year.
     * Never merge legacy and semester lessons into the same dated view.
     */
    public static function effectiveOn(Builder $query, string $alias, string $date): Builder
    {
        return $query->where(function (Builder $effective) use ($alias, $date) {
            $effective->whereExists(function (Builder $term) use ($alias, $date) {
                $term->selectRaw('1')->from('academic_terms as effective_term')
                    ->whereColumn('effective_term.id', $alias.'.academic_term_id')
                    ->whereColumn('effective_term.academic_year_id', $alias.'.academic_year_id')
                    ->where('effective_term.starts_on', '<=', $date)
                    ->where('effective_term.ends_on', '>=', $date);
            })->orWhere(function (Builder $legacy) use ($alias, $date) {
                $legacy->whereNull($alias.'.academic_term_id')
                    ->whereNotExists(function (Builder $started) use ($alias, $date) {
                        $started->selectRaw('1')->from('timetable_entries as scoped_entry')
                            ->join('academic_terms as started_term', 'started_term.id', '=', 'scoped_entry.academic_term_id')
                            ->whereColumn('scoped_entry.school_id', $alias.'.school_id')
                            ->whereColumn('scoped_entry.academic_year_id', $alias.'.academic_year_id')
                            ->where('started_term.starts_on', '<=', $date);
                    });
            });
        });
    }
}
