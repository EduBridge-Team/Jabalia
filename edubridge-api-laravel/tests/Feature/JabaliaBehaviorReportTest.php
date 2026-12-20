<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JabaliaBehaviorReportTest extends TestCase
{
    private const SECRET = 'test-only-behavior-report-key-for-synthetic-records';

    private const TEACHER = '/api/institutions/jabalia/my-behavior-reports';

    private const DIRECTOR = '/api/institutions/jabalia/behavior-reports';

    private const MIGRATIONS = [
        '2026_10_08_140000_create_institution_academic_structure',
        '2026_11_08_090000_add_teacher_assignment_lifecycle',
        '2026_12_20_010000_create_jabalia_behavior_reports',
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
            DB::table('teacher_assignments')->insert(['section_id' => $section, 'teacher_id' => $actor, 'subject_id' => $section === 11 ? 10 : $section, 'starts_on' => '2026-11-01']);
        }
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
        foreach (['school_management_assignments', 'children', 'schools', 'organization_user', 'organizations', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    private function asUser(int $id): static
    {
        return $this->withToken(AuthCredentials::issue(DB::table('users')->find($id), self::SECRET));
    }

    private function payload(array $override = []): array
    {
        return array_replace(['section_id' => 10, 'child_id' => 10, 'observed_on' => '2026-12-20',
            'observation' => 'Synthetic observation for the appointment-only director.'], $override);
    }

    public function test_teacher_can_submit_for_current_class_and_director_can_filter_private_reports(): void
    {
        $this->asUser(1)->getJson(self::TEACHER.'/sections')->assertOk()
            ->assertJsonCount(1, 'sections')->assertJsonPath('sections.0.section_id', 10);
        $this->getJson(self::TEACHER.'/sections/10/students')->assertOk()
            ->assertJsonCount(1, 'students')->assertJsonPath('students.0.id', 10);
        $create = $this->postJson(self::TEACHER, $this->payload())->assertCreated();
        $this->assertSame(['report_id'], array_keys($create->json()));
        $this->assertDatabaseHas('jabalia_behavior_reports', ['id' => $create->json('report_id'),
            'organization_id' => 1, 'school_id' => 10, 'enrollment_id' => 10, 'teacher_id' => 1]);

        $this->asUser(2)->postJson(self::TEACHER, $this->payload(['section_id' => 11, 'child_id' => 11]))->assertCreated();
        $this->postJson(self::TEACHER, $this->payload(['section_id' => 20, 'child_id' => 20]))->assertCreated();
        $review = $this->asUser(3)->getJson(self::DIRECTOR)->assertOk()->assertJsonCount(2, 'reports.data')
            ->assertJsonMissing(['student_name' => 'Synthetic student 20']);
        $this->assertStringContainsString('no-store', $review->headers->get('Cache-Control'));
        $this->getJson(self::DIRECTOR.'?section_id=10&student_id=10')->assertOk()->assertJsonCount(1, 'reports.data')
            ->assertJsonPath('reports.data.0.observation', $this->payload()['observation']);
        $this->getJson(self::DIRECTOR.'?section_id=20')->assertNotFound();
        $this->getJson(self::DIRECTOR.'?student_id=20')->assertOk()->assertJsonCount(0, 'reports.data');
        $this->asUser(4)->getJson(self::DIRECTOR)->assertOk()->assertJsonCount(1, 'reports.data')
            ->assertJsonPath('reports.data.0.student_name', 'Synthetic student 20');
    }

    public function test_unrelated_roles_classes_and_former_assignments_are_denied(): void
    {
        $this->postJson(self::TEACHER, $this->payload())->assertUnauthorized();
        $this->asUser(1)->getJson(self::TEACHER.'/sections/11/students')->assertNotFound();
        $this->postJson(self::TEACHER, $this->payload(['section_id' => 11, 'child_id' => 11]))->assertNotFound();
        $this->postJson(self::TEACHER, $this->payload(['child_id' => 11]))->assertNotFound();
        $this->postJson(self::TEACHER, $this->payload(['section_id' => 30, 'child_id' => 30]))->assertNotFound();
        $this->postJson('/api/institutions/other/my-behavior-reports', $this->payload(['section_id' => 30, 'child_id' => 30]))->assertForbidden();
        $this->getJson(self::DIRECTOR)->assertForbidden();
        $this->asUser(5)->getJson(self::DIRECTOR)->assertNotFound();
        $this->asUser(6)->getJson(self::DIRECTOR)->assertUnauthorized();
        DB::table('school_management_assignments')->where('user_id', 3)->update(['ends_at' => now()]);
        $this->asUser(3)->getJson(self::DIRECTOR)->assertNotFound();
        DB::table('teacher_assignments')->where('section_id', 10)->update(['status' => 'ended', 'ends_on' => '2026-12-19']);
        $this->asUser(1)->postJson(self::TEACHER, $this->payload())->assertNotFound();
        $this->assertDatabaseCount('jabalia_behavior_reports', 0);
    }

    public function test_active_enrollment_without_a_start_date_allows_today_but_not_a_backdated_note(): void
    {
        DB::table('student_enrollments')->where('id', 10)->update(['enrolled_on' => null]);
        $this->asUser(1)->getJson(self::TEACHER.'/sections/10/students')->assertOk()->assertJsonCount(1, 'students');
        $this->postJson(self::TEACHER, $this->payload(['observed_on' => '2026-12-19']))->assertNotFound();
        $this->postJson(self::TEACHER, $this->payload())->assertCreated();
    }

    public function test_reports_reject_future_dates_earlier_assignments_unenrolled_students_and_extra_data(): void
    {
        $this->asUser(1)->postJson(self::TEACHER, $this->payload(['observed_on' => '2026-12-21']))->assertUnprocessable();
        $this->postJson(self::TEACHER, $this->payload(['observed_on' => '2026-10-31']))->assertNotFound();
        $this->postJson(self::TEACHER, $this->payload(['observation' => str_repeat('x', 501)]))->assertUnprocessable();
        $this->postJson(self::TEACHER, $this->payload(['teacher_id' => 2, 'health_note' => 'not permitted']))->assertUnprocessable();
        DB::table('student_enrollments')->where('id', 10)->update(['status' => 'withdrawn', 'left_on' => '2026-12-19']);
        $this->postJson(self::TEACHER, $this->payload())->assertNotFound();
        $this->assertDatabaseCount('jabalia_behavior_reports', 0);
    }
}
