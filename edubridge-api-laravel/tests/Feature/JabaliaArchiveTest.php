<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JabaliaArchiveTest extends TestCase
{
    private const SECRET = 'test-only-key-for-fictional-archive-fixtures';

    private const BASE = '/api/institutions/jabalia/archive';

    private const SCHOOL = '/api/institutions/jabalia/schools/10';

    private const MIGRATIONS = [
        '2026_10_08_140000_create_institution_academic_structure',
        '2026_10_08_141000_create_institution_attendance_tables',
        '2026_10_08_142000_create_institution_timetable_tables',
        '2026_10_29_000000_create_jabalia_teacher_history_tables',
        '2026_10_29_220000_create_jabalia_teacher_school_transfers',
        '2026_11_08_090000_add_teacher_assignment_lifecycle',
        '2026_12_19_200000_scope_timetable_entries_to_academic_terms',
        '2026_12_20_020000_create_jabalia_term_marks',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Hebron'));
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => false]);
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('role');
            $t->string('verification_status');
        });
        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->string('slug');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('organization_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('schools', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->string('name');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('children', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->string('name');
            $t->string('status')->nullable();
        });
        Schema::create('school_management_assignments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
        });
        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }

        DB::table('organizations')->insert([['id' => 1, 'slug' => 'jabalia'], ['id' => 2, 'slug' => 'other']]);
        foreach ([1 => 'teacher', 2 => 'teacher', 3 => 'institution', 4 => 'institution', 5 => 'institution', 6 => 'admin', 7 => 'parent'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'role' => $role, 'name' => "Synthetic User $id", 'email' => "user$id@example.test", 'verification_status' => 'verified']);
            if (in_array($role, ['teacher', 'institution'], true)) {
                DB::table('organization_user')->insert(['organization_id' => 1, 'user_id' => $id,
                    'role' => $role === 'institution' ? 'owner' : $role, 'is_active' => $id !== 2]);
            }
        }
        DB::table('organization_user')->insert(['organization_id' => 2, 'user_id' => 5, 'role' => 'owner']);
        foreach ([10 => 1, 20 => 1, 30 => 2] as $school => $org) {
            DB::table('schools')->insert(['id' => $school, 'organization_id' => $org, 'name' => "Synthetic School $school"]);
            DB::table('academic_years')->insert(['id' => $school, 'school_id' => $school, 'name' => "Past year $school", 'starts_on' => '2025-09-01', 'ends_on' => '2026-06-30']);
            DB::table('grades')->insert(['id' => $school, 'school_id' => $school, 'name' => "Synthetic Grade $school", 'position' => 4]);
            DB::table('sections')->insert(['id' => $school, 'grade_id' => $school, 'academic_year_id' => $school, 'name' => 'A']);
            DB::table('subjects')->insert(['id' => $school, 'school_id' => $school, 'name' => 'Synthetic Subject']);
            DB::table('academic_terms')->insert(['id' => $school, 'academic_year_id' => $school, 'name' => 'Closed term', 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-15']);
        }
        DB::table('school_management_assignments')->insert([
            ['school_id' => 10, 'user_id' => 3, 'role' => 'director', 'starts_at' => '2026-09-01'],
            ['school_id' => 20, 'user_id' => 4, 'role' => 'director', 'starts_at' => '2026-09-01'],
        ]);
        foreach ([11 => ['2026-09-01', '2027-06-30', true], 12 => ['2027-09-01', '2028-06-30', false]] as $id => [$start, $end, $current]) {
            DB::table('academic_years')->insert(['id' => $id, 'school_id' => 10, 'name' => "Year $id", 'starts_on' => $start, 'ends_on' => $end, 'is_current' => $current]);
        }
        DB::table('grades')->insert(['id' => 11, 'school_id' => 10, 'name' => 'Next grade', 'position' => 5]);
        DB::table('sections')->insert(['id' => 11, 'grade_id' => 11, 'academic_year_id' => 11, 'name' => 'A']);
        DB::table('academic_terms')->insert(['id' => 11, 'academic_year_id' => 11, 'name' => 'Current term', 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-15']);
        foreach ([10 => 1, 11 => 1, 12 => 1, 20 => 1, 30 => 2] as $id => $org) {
            DB::table('children')->insert(['id' => $id, 'organization_id' => $org, 'name' => "Synthetic Student $id"]);
        }
        foreach ([10 => [10, 10, 'active', '2025-09-05', null], 11 => [11, 11, 'active', '2026-09-05', null], 12 => [12, 11, 'withdrawn', '2026-09-05', '2026-11-01'], 20 => [20, 20, 'active', '2025-09-05', null], 30 => [30, 30, 'active', '2025-09-05', null]] as $id => [$child, $section, $status, $start, $end]) {
            DB::table('student_enrollments')->insert(['id' => $id, 'child_id' => $child, 'section_id' => $section, 'status' => $status, 'enrolled_on' => $start, 'left_on' => $end]);
        }
        DB::table('teacher_assignments')->insert(['section_id' => 10, 'subject_id' => 10, 'teacher_id' => 2, 'status' => 'ended', 'starts_on' => '2025-09-01', 'ends_on' => '2026-06-30']);
        DB::table('teacher_assignments')->insert(['section_id' => 11, 'subject_id' => 10, 'teacher_id' => 1, 'starts_on' => '2026-09-01']);
        DB::table('jabalia_term_marks')->insert(['organization_id' => 1, 'school_id' => 10, 'section_id' => 10, 'subject_id' => 10, 'academic_term_id' => 10, 'child_id' => 10, 'teacher_id' => 2, 'monthly_one' => 0]);
        DB::table('jabalia_term_marks')->insert(['organization_id' => 1, 'school_id' => 10, 'section_id' => 11, 'subject_id' => 10, 'academic_term_id' => 11, 'child_id' => 11, 'teacher_id' => 1, 'monthly_one' => 9]);
        DB::table('attendance_sessions')->insert(['id' => 10, 'section_id' => 10, 'attendance_date' => '2025-11-09', 'status' => 'closed']);
        DB::table('attendance_records')->insert(['attendance_session_id' => 10, 'child_id' => 10, 'status' => 'absent', 'marked_at' => '2025-11-09']);
        DB::table('attendance_records')->insert(['attendance_session_id' => 10, 'child_id' => 12, 'status' => 'present', 'marked_at' => null]);
        foreach ([10 => [10, 10, 2], 11 => [11, 11, 1], 12 => [10, null, 2]] as $id => [$section, $term, $teacher]) {
            DB::table('timetable_entries')->insert(['id' => $id, 'school_id' => 10, 'academic_year_id' => $section, 'section_id' => $section,
                'academic_term_id' => $term, 'subject_id' => 10, 'teacher_id' => $teacher, 'weekday' => 7, 'period_number' => $term ? 1 : 2]);
        }
    }

    protected function tearDown(): void
    {
        // The term-scope down path deliberately refuses to erase semester assignments.
        DB::table('timetable_entries')->delete();
        foreach (array_reverse(self::MIGRATIONS) as $migration) {
            (require database_path("migrations/$migration.php"))->down();
        }
        foreach (['school_management_assignments', 'children', 'schools', 'organization_user', 'organizations', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    private function asUser(int $id): static
    {
        return $this->withToken(AuthCredentials::issue(DB::table('users')->find($id), self::SECRET));
    }

    public function test_only_the_appointed_director_can_read_their_school_archive(): void
    {
        $this->getJson(self::BASE)->assertUnauthorized();
        $this->asUser(1)->getJson(self::BASE)->assertForbidden();
        $this->asUser(7)->getJson(self::BASE)->assertForbidden();
        $this->asUser(5)->getJson(self::BASE)->assertForbidden();
        $this->asUser(5)->getJson('/api/institutions/other/archive')->assertForbidden();
        $this->asUser(4)->getJson(self::BASE.'/students?year_id=10')->assertNotFound();
        $this->asUser(3)->getJson(self::BASE.'/students?year_id=20')->assertNotFound();
        $this->asUser(3)->getJson(self::BASE.'/students?year_id=12')->assertNotFound();
        $this->asUser(3)->postJson(self::BASE.'/students?year_id=10')->assertMethodNotAllowed();
        DB::table('school_management_assignments')->where('user_id', 3)->update(['ends_at' => now()]);
        $this->asUser(3)->getJson(self::BASE)->assertForbidden();
    }

    public function test_period_filters_distinguish_closed_live_future_and_unconfirmed_data(): void
    {
        $this->asUser(3)->getJson(self::BASE)->assertOk()->assertJsonCount(2, 'years')->assertJsonCount(1, 'terms')
            ->assertJsonPath('years.1.closed', true)->assertJsonPath('school_name', 'Synthetic School 10')->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-store, private');
        $this->getJson(self::BASE.'/students?year_id=11')->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.status', 'withdrawn');
        $this->getJson(self::BASE.'/marks?year_id=10&term_id=10')->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.marks.monthly_one', 0)
            ->assertJsonPath('records.0.marks.midterm', null)->assertJsonPath('records.0.total', null);
        $this->getJson(self::BASE.'/marks?year_id=11&term_id=11')->assertNotFound();
        $this->getJson(self::BASE.'/attendance?year_id=10&term_id=10')->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.status', 'absent');
        $this->getJson(self::BASE.'/timetable?year_id=10')->assertOk()->assertJsonCount(2, 'records')->assertJsonPath('records.1.term_name', null);
        $this->getJson(self::BASE.'/timetable?year_id=10&term_id=10')->assertOk()->assertJsonCount(1, 'records');
        $this->getJson(self::BASE.'/staff')->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.name', 'Synthetic User 2')
            ->assertDontSee('user2@example.test');
    }

    public function test_promotion_retains_prior_year_records_while_the_active_roster_moves_forward(): void
    {
        $this->asUser(3)->getJson(self::BASE.'/students?year_id=10')->assertOk()->assertJsonPath('records.0.status', 'active');
        $this->getJson(self::SCHOOL.'/participants')->assertOk()->assertJsonCount(1, 'student_enrollments')
            ->assertJsonPath('student_enrollments.0.child_id', 11);
        $this->postJson(self::SCHOOL.'/academic/student-enrollments/10/promote', ['target_section_id' => 11, 'promoted_on' => '2026-09-01'])->assertCreated();
        $this->getJson(self::BASE.'/students?year_id=10')->assertOk()->assertJsonPath('records.0.status', 'transferred');
        $this->getJson(self::BASE.'/marks?year_id=10')->assertOk()->assertJsonCount(1, 'records');
        $this->getJson(self::BASE.'/attendance?year_id=10')->assertOk()->assertJsonCount(1, 'records');
        $this->getJson(self::BASE.'/timetable?year_id=10')->assertOk()->assertJsonCount(2, 'records');
        $this->getJson(self::SCHOOL.'/participants')->assertOk()->assertJsonCount(2, 'student_enrollments');
    }

    public function test_former_staff_history_preserves_earlier_assignments_without_exposing_internal_notes(): void
    {
        DB::table('jabalia_teacher_assignment_history')->insert([
            'organization_id' => 1, 'school_id' => 10, 'teacher_id' => 2, 'section_id' => null,
            'starts_on' => '2024-09-01', 'ends_on' => '2025-06-30', 'status' => 'ended', 'reason' => 'Internal synthetic note',
        ]);
        DB::table('jabalia_teacher_assignment_history')->insert([
            'organization_id' => 1, 'school_id' => 10, 'teacher_id' => 2, 'section_id' => 10, 'subject_id' => 10,
            'starts_on' => '2025-09-01', 'ends_on' => '2026-06-30', 'status' => 'ended',
        ]);
        $this->asUser(3)->getJson(self::BASE.'/staff')->assertOk()->assertJsonCount(2, 'records')
            ->assertJsonPath('records.1.year_name', null)->assertDontSee('Internal synthetic note');
        $this->getJson(self::BASE.'/staff?year_id=10')->assertOk()->assertJsonCount(1, 'records');
    }

    public function test_transferring_a_teacher_retains_archived_lessons_and_their_return_removes_former_status(): void
    {
        DB::table('organization_user')->where('user_id', 2)->update(['is_active' => true]);
        $this->asUser(3)->getJson(self::BASE.'/staff')->assertOk()->assertJsonCount(0, 'records');
        $this->postJson(self::SCHOOL.'/teachers/2/transfers', ['to_school_id' => 20, 'effective_on' => '2026-12-20'])->assertCreated();
        $this->getJson(self::BASE.'/staff')->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.name', 'Synthetic User 2');
        $this->getJson(self::BASE.'/timetable?year_id=10')->assertOk()->assertJsonCount(2, 'records');
        $this->asUser(4)->postJson('/api/institutions/jabalia/schools/20/teachers/2/transfers', [
            'to_school_id' => 10, 'effective_on' => '2026-12-20',
        ])->assertCreated();
        $this->asUser(3)->getJson(self::BASE.'/staff')->assertOk()->assertJsonCount(0, 'records');
    }

    public function test_term_ends_after_its_last_day_without_waiting_for_the_year_to_end(): void
    {
        DB::table('academic_terms')->where('id', 11)->update(['ends_on' => '2026-12-20']);
        $this->asUser(3)->getJson(self::BASE.'/marks?year_id=11&term_id=11')->assertNotFound();
        $this->getJson(self::BASE.'/timetable?year_id=11')->assertOk()->assertJsonCount(0, 'records');
        $this->travel(1)->day();
        $this->getJson(self::BASE.'/marks?year_id=11&term_id=11')->assertOk()->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.marks.monthly_one', 9);
        $this->getJson(self::BASE.'/timetable?year_id=11&term_id=11')->assertOk()->assertJsonCount(1, 'records');
        $this->deleteJson(self::SCHOOL.'/timetable/11')->assertConflict();
        $this->getJson(self::SCHOOL.'/participants')->assertOk()->assertJsonCount(1, 'student_enrollments');
    }

    public function test_archive_guards_block_ordinary_school_student_staff_and_historical_timetable_deletes(): void
    {
        $this->asUser(3)->deleteJson(self::SCHOOL)->assertConflict()->assertJsonPath('code', 'JABALIA_ARCHIVE_RETAINED');
        $this->deleteJson(self::SCHOOL.'/timetable/10')->assertConflict()->assertJsonPath('code', 'JABALIA_ARCHIVE_RETAINED');
        $this->deleteJson(self::SCHOOL.'/timetable/12')->assertConflict();
        $this->deleteJson(self::SCHOOL.'/timetable/11')->assertOk();
        $this->asUser(6)->deleteJson('/api/children/10')->assertConflict()->assertJsonPath('code', 'JABALIA_ARCHIVE_RETAINED');
        $this->deleteJson('/api/users/2')->assertConflict()->assertJsonPath('code', 'JABALIA_ARCHIVE_RETAINED');
        $this->assertDatabaseHas('student_enrollments', ['id' => 10, 'child_id' => 10]);
        $this->assertDatabaseHas('organization_user', ['user_id' => 2, 'is_active' => false]);
        $this->assertDatabaseHas('timetable_entries', ['id' => 10]);
    }
}
