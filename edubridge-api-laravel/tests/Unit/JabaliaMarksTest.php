<?php

namespace Tests\Unit;

use App\Support\JabaliaMarks;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JabaliaMarksTest extends TestCase
{
    public function test_whole_marks_are_exact_and_can_include_zero_and_the_maximum(): void
    {
        self::assertSame(0, JabaliaMarks::score('0', 10));
        self::assertSame(10, JabaliaMarks::score('10', 10));
        self::assertSame(50, JabaliaMarks::score('50', 50));
    }

    #[DataProvider('invalidMarks')]
    public function test_invalid_marks_are_rejected(string $raw, int $max): void
    {
        $this->expectException(InvalidArgumentException::class);
        JabaliaMarks::score($raw, $max);
    }

    public static function invalidMarks(): array
    {
        return [['', 10], ['-1', 10], ['10.01', 10], ['11', 10], ['8.5', 10], ['8.0', 10],
            ['1e1', 10], ['08', 10], [' 8', 10]];
    }

    public function test_blank_zero_incomplete_and_total_are_distinct(): void
    {
        self::assertSame(['marks' => array_fill_keys(array_keys(JabaliaMarks::COMPONENTS), null), 'total' => null], JabaliaMarks::present(null));
        $row = (object) ['monthly_one' => 0, 'midterm' => 30, 'monthly_two' => 0, 'final_exam' => null];
        self::assertSame(0, JabaliaMarks::present($row)['marks']['monthly_one']);
        self::assertNull(JabaliaMarks::present($row)['total']);
        $row->final_exam = 20;
        self::assertSame(50, JabaliaMarks::present($row)['total']);
        $row = (object) ['monthly_one' => 10, 'midterm' => 30, 'monthly_two' => 10, 'final_exam' => 50];
        self::assertSame(100, JabaliaMarks::present($row)['total']);
    }
}
