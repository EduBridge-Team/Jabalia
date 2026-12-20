<?php

namespace App\Support;

use InvalidArgumentException;

final class JabaliaMarks
{
    public const COMPONENTS = ['monthly_one' => 10, 'midterm' => 30, 'monthly_two' => 10, 'final_exam' => 50];

    public static function score(string $raw, int $maximum): int
    {
        if (! preg_match('/\A(0|[1-9][0-9]?)\z/', $raw) || (int) $raw > $maximum) {
            throw new InvalidArgumentException('Invalid whole mark or component maximum exceeded');
        }

        return (int) $raw;
    }

    public static function present(?object $record): array
    {
        $marks = [];
        $total = 0;
        $complete = true;
        foreach (array_keys(self::COMPONENTS) as $component) {
            $score = $record->{$component} ?? null;
            $marks[$component] = $score === null ? null : (int) $score;
            $complete = $complete && $score !== null;
            $total += (int) $score;
        }

        return ['marks' => $marks, 'total' => $complete ? $total : null];
    }
}
