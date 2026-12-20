<?php

namespace App\Support;

final class JabaliaTimetableVersion
{
    public static function of(object $row): string
    {
        // Optimistic concurrency only, not an authorization token. Compare
        // semantic fields too since multiple writes can share a timestamp.
        $time = static fn ($value) => $value === null ? null
            : (strlen((string) $value) === 5 ? $value.':00' : (string) $value);
        return hash('sha256', json_encode([
            (int) $row->id, (int) $row->school_id, (int) $row->academic_year_id,
            $row->academic_term_id === null ? null : (int) $row->academic_term_id,
            (int) $row->section_id, (int) $row->subject_id,
            $row->teacher_id === null ? null : (int) $row->teacher_id,
            (int) $row->weekday, (int) $row->period_number,
            $time($row->starts_at), $time($row->ends_at), $row->room, $row->updated_at,
        ], JSON_THROW_ON_ERROR));
    }
}
