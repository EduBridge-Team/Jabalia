<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JabaliaAttendanceCorrectionTest extends TestCase
{
    private const SECRET = 'test-only-attendance-fixture-key-for-synthetic-records';

    private const TEACHER = '/api/institutions/jabalia/homeroom';

    private const DIRECTOR = '/api/institutions/jabalia/schools/10';

    private const MIGRATIONS = [
        '2026_10_08_140000_create_institution_academic_structure',
        '2026_10_08_141000_create_institution_attendance_tables',
        '2026_11_06_030000_create_jabalia_attendance_change_events',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Hebron'));
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => true]);
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->string('role'); $t->string('verification_status');
        });
        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('slug'); $t->boolean('is_active')->default(true);
        });
        Schema::create('organization_user', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id');
            $t->string('role'); $t->boolean('is_active')->default(true);
        });
        Schema::create('schools', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->boolean('is_active')->default(true);
        });
        Schema::create('children', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name');
        });
        Schema::create('school_management_assignments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('school_id'); $t->unsignedBigInteger('user_id');
            $t->string('role'); $t->timestamp('starts_at'); $t->timestamp('ends_at')->nullable();
        });
        Schema::create('child_parent', function (Blueprint $t) {
            $t->unsignedBigInteger('child_id'); $t->unsignedBigInteger('parent_id');
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('title'); $t->string('message'); $t->string('type');
            $t->boolean('is_read'); $t->timestamp('created_at');
        });
        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }

        DB::table('organizations')->insert([['id' => 1, 'slug' => 'jabalia'], ['id' => 2, 'slug' => 'other']]);
        foreach ([1 => 'teacher', 2 => 'teacher', 3 => 'institution', 4 => 'institution', 5 => 'institution', 6 => 'parent'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'role' => $role, 'name' => "Fixture user $id", 'email' => "user$id@example.test", 'verification_status' => 'verified']);
            DB::table('organization_user')->insert(['organization_id' => 1, 'user_id' => $id,
                'role' => $role === 'institution' ? 'owner' : $role]);
        }
        DB::table('organization_user')->insert(['organization_id' => 2, 'user_id' => 1, 'role' => 'teacher']);
        foreach ([10 => 1, 20 => 1, 30 => 2] as $school => $org) {
            DB::table('schools')->insert(['id' => $school, 'organization_id' => $org, 'name' => "Fixture school $school"]);
            DB::table('academic_years')->insert(['id' => $school, 'school_id' => $school, 'name' => '2026/27',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'is_current' => true]);
            DB::table('grades')->insert(['id' => $school, 'school_id' => $school, 'name' => "Grade $school"]);
            DB::table('sections')->insert(['id' => $school, 'grade_id' => $school, 'academic_year_id' => $school, 'name' => 'A']);
            DB::table('subjects')->insert(['id' => $school, 'school_id' => $school, 'name' => 'Subject']);
        }
        DB::table('grades')->insert(['id' => 11, 'school_id' => 10, 'name' => 'Grade 11']);
        DB::table('sections')->insert(['id' => 11, 'grade_id' => 11, 'academic_year_id' => 10, 'name' => 'A', 'homeroom_teacher_id' => 1]);
        foreach ([10 => [10, 1], 11 => [11, 2], 20 => [20, 2], 30 => [30, 1]] as $id => [$section, $actor]) {
            $org = $section === 30 ? 2 : 1;
            DB::table('children')->insert(['id' => $id, 'organization_id' => $org, 'name' => "Synthetic student $id"]);
            DB::table('student_enrollments')->insert(['id' => $id, 'child_id' => $id, 'section_id' => $section, 'status' => 'active', 'enrolled_on' => '2026-10-01']);
            if ($section === 10) DB::table('teacher_assignments')->insert(['section_id' => 10, 'teacher_id' => 2, 'subject_id' => 10]);
        }
        DB::table('sections')->where('id', 10)->update(['homeroom_teacher_id' => 1]);
        DB::table('child_parent')->insert(['child_id' => 10, 'parent_id' => 6]);
        DB::table('school_management_assignments')->insert([
            ['school_id' => 10, 'user_id' => 3, 'role' => 'director', 'starts_at' => '2026-09-01 00:00:00'],
            ['school_id' => 20, 'user_id' => 4, 'role' => 'director', 'starts_at' => '2026-09-01 00:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(self::MIGRATIONS) as $migration) {
            (require database_path("migrations/$migration.php"))->down();
        }
        foreach (['notifications', 'child_parent', 'school_management_assignments', 'children', 'schools', 'organization_user', 'organizations', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    private function asUser(int $id): static
    {
        return $this->withToken(AuthCredentials::issue(DB::table('users')->find($id), self::SECRET));
    }

    private function roll(string $date, string $status = 'present', int $section = 10, string $state = 'closed', ?int $period = null, bool $confirmed = true): int
    {
        $id = DB::table('attendance_sessions')->insertGetId(['section_id' => $section,
            'attendance_date' => $date, 'status' => $state, 'period_number' => $period]);
        DB::table('attendance_records')->insert(['attendance_session_id' => $id, 'child_id' => $section,
            'status' => $status, 'marked_at' => $confirmed ? '2026-12-18 10:00:00' : null, 'note' => 'Private synthetic note']);
        return $id;
    }

    private function correction(string $previous = 'present', string $status = 'absent', int $child = 10): array
    {
        return ['records' => [['child_id' => $child, 'previous_status' => $previous, 'status' => $status]]];
    }

    private function teacherPath(int $id, int $section = 10): string
    {
        return self::TEACHER."/sections/$section/attendance/$id/corrections";
    }

    public function test_assigned_teacher_corrects_confirmed_closed_roll_without_reopening_or_showing_notes(): void
    {
        $recent = $this->roll('2026-12-17');
        $this->asUser(1)->getJson(self::TEACHER.'/sections/10/attendance?date=2026-12-17')->assertOk()
            ->assertJsonPath('can_correct', true)->assertJsonPath('can_mark', false)->assertDontSee('Private synthetic note');
        $this->putJson($this->teacherPath($recent), $this->correction())->assertOk();
        $this->assertDatabaseHas('attendance_sessions', ['id' => $recent, 'status' => 'closed']);
        $this->assertDatabaseHas('attendance_records', ['attendance_session_id' => $recent, 'status' => 'absent', 'marked_by' => 1, 'note' => 'Private synthetic note']);
        $this->assertDatabaseHas('jabalia_attendance_change_events', ['attendance_session_id' => $recent,
            'previous_status' => 'present', 'new_status' => 'absent', 'actor_id' => 1]);
        $this->putJson($this->teacherPath($recent), $this->correction())->assertConflict();
        $this->putJson($this->teacherPath($recent), $this->correction('absent', 'absent'))->assertUnprocessable();
        $this->assertDatabaseCount('jabalia_attendance_change_events', 1);
    }

    public function test_only_the_appointed_director_can_correct_older_registers(): void
    {
        $old = $this->roll('2026-11-19');
        $unknown = $this->roll('2026-11-18', section: 20);
        $this->putJson($this->teacherPath($old), $this->correction())->assertUnauthorized();
        $this->asUser(1)->getJson(self::TEACHER.'/sections/10/attendance?date=2026-11-19')->assertUnprocessable();
        $this->putJson($this->teacherPath($old), $this->correction())->assertConflict();
        $directorPath = self::DIRECTOR."/attendance/$old/corrections";
        $this->asUser(5)->putJson($directorPath, $this->correction())->assertNotFound();
        $this->asUser(4)->putJson($directorPath, $this->correction())->assertNotFound();
        $this->asUser(3)->putJson(self::DIRECTOR."/attendance/$unknown/corrections", $this->correction())->assertNotFound();
        $this->getJson(self::DIRECTOR."/attendance/$old")->assertOk()->assertJsonPath('can_correct', true);
        $this->putJson($directorPath, $this->correction())->assertOk();
        $this->assertDatabaseHas('jabalia_attendance_change_events', ['attendance_session_id' => $old, 'actor_id' => 3]);
        DB::table('school_management_assignments')->where('user_id', 3)->update(['ends_at' => now()]);
        $this->putJson($directorPath, $this->correction('absent', 'present'))->assertNotFound();
    }

    public function test_teacher_scope_and_restrictions_are_enforced_at_write_time(): void
    {
        $old = $this->roll('2026-11-20'); // Exactly 30 days back.
        $lecture = $this->roll('2026-12-14', period: 1);
        $other = $this->roll('2026-12-15', section: 20);
        $unconfirmed = $this->roll('2026-12-15', confirmed: false);
        $future = $this->roll('2026-12-21');
        $todayOpen = $this->roll('2026-12-20', state: 'open');
        $this->asUser(2)->putJson($this->teacherPath($old), $this->correction())->assertNotFound(); // Subject teacher only.
        $this->asUser(1)->putJson($this->teacherPath($lecture), $this->correction())->assertConflict();
        $this->putJson($this->teacherPath($other), $this->correction())->assertNotFound();
        $this->putJson($this->teacherPath($unconfirmed), $this->correction())->assertUnprocessable();
        $this->putJson($this->teacherPath($future), $this->correction())->assertConflict();
        $this->putJson($this->teacherPath($todayOpen), $this->correction())->assertConflict();
        $this->putJson($this->teacherPath($old), $this->correction(child: 20))->assertUnprocessable();
        $withNote = $this->correction();
        $withNote['records'][0]['note'] = 'Should not be accepted';
        $this->putJson($this->teacherPath($old), $withNote)->assertUnprocessable();
        $this->putJson($this->teacherPath($old), $this->correction() + ['close_session' => true])->assertUnprocessable();
        $this->putJson($this->teacherPath($old), $this->correction())->assertOk();
        DB::table('sections')->where('id', 10)->update(['homeroom_teacher_id' => 2]);
        $this->putJson($this->teacherPath($old), $this->correction('absent', 'present'))->assertNotFound();
        $this->assertDatabaseCount('jabalia_attendance_change_events', 1);
    }

    public function test_correction_reuses_the_fourth_day_rule_without_duplicates_or_extra_daily_rows(): void
    {
        foreach (['2026-12-14', '2026-12-15', '2026-12-16'] as $date) $this->roll($date, 'absent');
        $fourth = $this->roll('2026-12-17');
        $path = $this->teacherPath($fourth);
        $this->asUser(1)->putJson($path, $this->correction())->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => 6, 'type' => 'school_attendance_consecutive']);
        $this->putJson($path, $this->correction('absent', 'present'))->assertOk();
        $this->putJson($path, $this->correction())->assertOk();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('attendance_sessions', 4);
        $this->assertDatabaseCount('attendance_records', 4);
        $this->assertDatabaseCount('jabalia_attendance_change_events', 3);
    }

    public function test_director_can_appoint_an_active_teacher_without_a_subject_assignment_and_revoke_old_scope(): void
    {
        DB::table('teacher_assignments')->delete();
        DB::table('sections')->where('id', 11)->update(['homeroom_teacher_id' => null]);
        $path = self::DIRECTOR.'/homeroom-appointments';
        $this->asUser(1)->getJson($path)->assertForbidden();
        $this->asUser(5)->getJson($path)->assertNotFound();
        $this->asUser(3)->getJson($path)->assertOk()->assertJsonCount(2, 'teachers')->assertJsonCount(2, 'sections');
        $this->putJson($path.'/20', ['teacher_id' => 2, 'expected_teacher_id' => null])->assertNotFound();
        $this->putJson($path.'/10', ['teacher_id' => 2, 'expected_teacher_id' => null])->assertConflict();
        $this->putJson($path.'/11', ['teacher_id' => 6, 'expected_teacher_id' => null])->assertUnprocessable();
        $this->putJson($path.'/11', ['teacher_id' => 2, 'expected_teacher_id' => null])->assertOk()->assertJsonPath('teacher.id', 2);
        $this->putJson($path.'/10', ['teacher_id' => 2, 'expected_teacher_id' => 1])->assertOk();
        $this->asUser(1)->getJson(self::TEACHER.'/sections')->assertOk()->assertJsonCount(0, 'sections');
        $this->asUser(2)->getJson(self::TEACHER.'/sections')->assertOk()->assertJsonCount(2, 'sections');
    }
}
