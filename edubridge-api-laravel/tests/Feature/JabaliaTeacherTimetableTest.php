<?php

namespace Tests\Feature;

use App\Http\Controllers\JabaliaTeacherTimetableController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JabaliaTeacherTimetableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $date = \Carbon\CarbonImmutable::parse('2026-11-19 10:00:00', 'Asia/Hebron');
        \Carbon\Carbon::setTestNow($date);
        \Carbon\CarbonImmutable::setTestNow($date);

        Schema::create('organizations', fn (Blueprint $t) => [$t->id(), $t->string('slug'), $t->boolean('is_active')->default(true)]);
        Schema::create('schools', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('organization_id'), $t->string('name'), $t->boolean('is_active')->default(true)]);
        Schema::create('users', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('role')]);
        Schema::create('organization_user', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('organization_id'), $t->unsignedBigInteger('user_id'), $t->string('role'), $t->boolean('is_active')->default(true)]);
        Schema::create('academic_years', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('school_id'), $t->boolean('is_current')->default(false)]);
        Schema::create('grades', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('school_id'), $t->string('name')]);
        Schema::create('sections', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('grade_id'), $t->unsignedBigInteger('academic_year_id'), $t->string('name'), $t->unsignedBigInteger('homeroom_teacher_id')->nullable()]);
        Schema::create('subjects', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('school_id'), $t->string('name')]);
        Schema::create('academic_terms', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('academic_year_id'); $t->date('starts_on'); $t->date('ends_on');
        });
        Schema::create('timetable_entries', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('academic_term_id')->nullable(); $t->unsignedBigInteger('school_id'); $t->unsignedBigInteger('academic_year_id');
            $t->unsignedBigInteger('section_id'); $t->unsignedBigInteger('subject_id');
            $t->unsignedBigInteger('teacher_id')->nullable(); $t->unsignedTinyInteger('weekday');
            $t->unsignedTinyInteger('period_number'); $t->time('starts_at')->nullable();
            $t->time('ends_at')->nullable(); $t->string('room')->nullable();
        });
        Schema::create('class_substitutions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('timetable_entry_id'); $t->date('class_date');
            $t->unsignedBigInteger('original_teacher_id')->nullable(); $t->unsignedBigInteger('substitute_teacher_id')->nullable();
            $t->string('status')->default('assigned');
        });

        DB::table('organizations')->insert([['id' => 1, 'slug' => 'jabalia'], ['id' => 2, 'slug' => 'other']]);
        DB::table('schools')->insert([
            ['id' => 10, 'organization_id' => 1, 'name' => 'Jabalia', 'is_active' => true],
            ['id' => 12, 'organization_id' => 2, 'name' => 'Other', 'is_active' => true],
        ]);
        DB::table('users')->insert([
            ['id' => 101, 'name' => 'Teacher A', 'role' => 'teacher'],
            ['id' => 102, 'name' => 'Teacher B', 'role' => 'teacher'],
            ['id' => 104, 'name' => 'Director', 'role' => 'institution'],
        ]);
        DB::table('organization_user')->insert([
            ['organization_id' => 1, 'user_id' => 101, 'role' => 'teacher', 'is_active' => true],
            ['organization_id' => 1, 'user_id' => 102, 'role' => 'teacher', 'is_active' => true],
            ['organization_id' => 1, 'user_id' => 104, 'role' => 'owner', 'is_active' => true],
        ]);
        DB::table('academic_years')->insert([
            ['id' => 1, 'school_id' => 10, 'is_current' => true],
            ['id' => 2, 'school_id' => 10, 'is_current' => false],
            ['id' => 3, 'school_id' => 12, 'is_current' => true],
        ]);
        DB::table('grades')->insert([['id' => 1, 'school_id' => 10, 'name' => 'الأول'], ['id' => 3, 'school_id' => 12, 'name' => 'X']]);
        DB::table('sections')->insert([
            ['id' => 21, 'grade_id' => 1, 'academic_year_id' => 1, 'name' => 'أ'],
            ['id' => 22, 'grade_id' => 1, 'academic_year_id' => 2, 'name' => 'قديم'],
            ['id' => 24, 'grade_id' => 3, 'academic_year_id' => 3, 'name' => 'Other'],
        ]);
        DB::table('subjects')->insert([['id' => 1, 'school_id' => 10, 'name' => 'اللغة العربية'], ['id' => 3, 'school_id' => 12, 'name' => 'X']]);
        DB::table('timetable_entries')->insert([
            ['id' => 1, 'school_id' => 10, 'academic_year_id' => 1, 'section_id' => 21, 'subject_id' => 1, 'teacher_id' => 101, 'weekday' => 1, 'period_number' => 2],
            ['id' => 2, 'school_id' => 10, 'academic_year_id' => 1, 'section_id' => 21, 'subject_id' => 1, 'teacher_id' => 102, 'weekday' => 1, 'period_number' => 3],
            ['id' => 3, 'school_id' => 10, 'academic_year_id' => 2, 'section_id' => 22, 'subject_id' => 1, 'teacher_id' => 101, 'weekday' => 2, 'period_number' => 1],
            ['id' => 4, 'school_id' => 12, 'academic_year_id' => 3, 'section_id' => 24, 'subject_id' => 3, 'teacher_id' => 101, 'weekday' => 3, 'period_number' => 1],
        ]);
        DB::table('class_substitutions')->insert([
            ['timetable_entry_id' => 2, 'class_date' => '2026-11-22', 'original_teacher_id' => 102, 'substitute_teacher_id' => 101, 'status' => 'assigned'],
            ['timetable_entry_id' => 2, 'class_date' => '2026-11-10', 'original_teacher_id' => 102, 'substitute_teacher_id' => 101, 'status' => 'assigned'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['class_substitutions', 'timetable_entries','academic_terms', 'subjects', 'sections', 'grades', 'academic_years',
            'organization_user', 'users', 'schools', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
        \Carbon\CarbonImmutable::setTestNow();
        \Carbon\Carbon::setTestNow();
        parent::tearDown();
    }

    private function request(int $user, string $role = 'teacher'): Request
    {
        $r = Request::create('/', 'GET');
        $r->attributes->set('jwt_user', (object) ['id' => $user, 'role' => $role]);
        $r->attributes->set('organization', (object) ['id' => 1, 'slug' => 'jabalia']);
        return $r;
    }

    public function test_teacher_sees_only_own_current_year_periods_and_upcoming_substitutions(): void
    {
        $data = app(JabaliaTeacherTimetableController::class)->index($this->request(101), 'jabalia')->getData(true);
        $this->assertSame([1], array_column($data['timetable'], 'id'));
        $this->assertSame(['2026-11-22'], array_column($data['substitutions'], 'class_date'));

        $other = app(JabaliaTeacherTimetableController::class)->index($this->request(102), 'jabalia')->getData(true);
        $this->assertSame([2], array_column($other['timetable'], 'id'));
    }

    public function test_homeroom_view_is_read_only_scope_and_only_shows_the_effective_semester(): void
    {
        DB::table('sections')->whereIn('id', [21, 22, 24])->update(['homeroom_teacher_id' => 101]);
        DB::table('academic_terms')->insert([
            ['id' => 11, 'academic_year_id' => 1, 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-19'],
            ['id' => 12, 'academic_year_id' => 1, 'starts_on' => '2027-01-20', 'ends_on' => '2027-06-15'],
        ]);
        DB::table('timetable_entries')->insert([
            ['id'=>11, 'school_id'=>10, 'academic_year_id'=>1, 'academic_term_id'=>11, 'section_id'=>21, 'subject_id'=>1, 'teacher_id'=>101, 'weekday'=>1, 'period_number'=>1],
            ['id'=>12, 'school_id'=>10, 'academic_year_id'=>1, 'academic_term_id'=>11, 'section_id'=>21, 'subject_id'=>1, 'teacher_id'=>102, 'weekday'=>1, 'period_number'=>2],
            ['id'=>13, 'school_id'=>10, 'academic_year_id'=>1, 'academic_term_id'=>12, 'section_id'=>21, 'subject_id'=>1, 'teacher_id'=>101, 'weekday'=>1, 'period_number'=>1],
        ]);
        $controller = app(JabaliaTeacherTimetableController::class);
        $homeroom = $controller->index($this->request(101), 'jabalia')->getData(true);
        $this->assertSame([11], array_column($homeroom['timetable'], 'id'));
        $this->assertSame([21], array_column($homeroom['homeroom_sections'], 'section_id'));
        $this->assertSame([11, 12], array_column($homeroom['homeroom_sections'][0]['timetable'], 'id'));
        $this->assertSame(['Teacher A', 'Teacher B'], array_column($homeroom['homeroom_sections'][0]['timetable'], 'teacher_name'));
        $subjectTeacher = $controller->index($this->request(102), 'jabalia')->getData(true);
        $this->assertSame([12], array_column($subjectTeacher['timetable'], 'id'));
        $this->assertSame([], $subjectTeacher['homeroom_sections']);
        DB::table('sections')->where('id', 21)->update(['homeroom_teacher_id' => null]);
        $this->assertSame([], $controller->index($this->request(101), 'jabalia')->getData(true)['homeroom_sections']);
    }

    public function test_scheduling_a_future_semester_keeps_the_legacy_view_until_term_starts(): void
    {
        DB::table('academic_terms')->insert(['id' => 12, 'academic_year_id' => 1, 'starts_on' => '2027-01-20', 'ends_on' => '2027-06-15']);
        DB::table('timetable_entries')->insert(['id'=>12, 'school_id'=>10, 'academic_year_id'=>1, 'academic_term_id'=>12,
            'section_id'=>21, 'subject_id'=>1, 'teacher_id'=>101, 'weekday'=>1, 'period_number'=>2]);
        $controller = app(JabaliaTeacherTimetableController::class);
        $this->assertSame([1], array_column($controller->index($this->request(101), 'jabalia')->getData(true)['timetable'], 'id'));
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2027-01-20 10:00:00', 'Asia/Hebron'));
        $this->assertSame([12], array_column($controller->index($this->request(101), 'jabalia')->getData(true)['timetable'], 'id'));
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2027-06-16 10:00:00', 'Asia/Hebron'));
        $this->assertSame([], $controller->index($this->request(101), 'jabalia')->getData(true)['timetable']);
    }

    public function test_non_teacher_and_inactive_member_are_refused(): void
    {
        $controller = app(JabaliaTeacherTimetableController::class);
        $this->assertSame(403, $controller->index($this->request(104, 'institution'), 'jabalia')->getStatusCode());
        DB::table('organization_user')->where('user_id', 101)->update(['is_active' => false]);
        $this->assertSame(403, $controller->index($this->request(101), 'jabalia')->getStatusCode());
    }
}
