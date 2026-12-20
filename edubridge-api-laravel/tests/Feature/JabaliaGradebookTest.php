<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JabaliaGradebookTest extends TestCase
{
    private const SECRET = 'test-only-gradebook-key-for-synthetic-records';

    private const TEACHER = '/api/institutions/jabalia/my-gradebook';

    private const DIRECTOR = '/api/institutions/jabalia/marks-reports';

    private const HOMEROOM = '/api/institutions/jabalia/homeroom/marks-reports';

    private const MIGRATIONS = [
        '2026_10_08_140000_create_institution_academic_structure',
        '2026_11_08_090000_add_teacher_assignment_lifecycle',
        '2026_12_20_020000_create_jabalia_term_marks',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Hebron'));
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => true]);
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
            DB::table('academic_terms')->insert(['id' => $school, 'academic_year_id' => $school, 'name' => 'Term 1',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-01-15']);
        }
        DB::table('academic_terms')->insert(['id' => 12, 'academic_year_id' => 10, 'name' => 'Term 2',
            'position' => 2, 'starts_on' => '2027-01-16', 'ends_on' => '2027-06-30']);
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

    private function payload(array $marks, int $version = 0, int $child = 10): array
    {
        return ['rows' => [['child_id' => $child, 'version' => $version, 'marks' => $marks]]];
    }

    public function test_teacher_can_save_and_correct_the_four_marks_with_atomic_versioning(): void
    {
        $course = self::TEACHER.'/10/10/10';
        $this->asUser(1)->getJson(self::TEACHER.'/options')->assertOk()->assertJsonCount(2, 'options');
        $this->getJson($course)->assertOk()->assertJsonPath('course.can_edit', true)
            ->assertJsonPath('students.0.child_id', 10)->assertJsonPath('students.0.marks.monthly_one', null)
            ->assertJsonPath('students.0.total', null);
        $this->putJson($course, $this->payload(['monthly_one' => '0']))->assertOk()->assertJsonPath('saved.0.marks.monthly_one', 0)
            ->assertJsonPath('saved.0.total', null)->assertJsonPath('saved.0.version', 1);
        $this->putJson($course, $this->payload(['monthly_one' => '1']))->assertConflict();
        $this->putJson($course, $this->payload(['monthly_one' => '10', 'midterm' => '30', 'monthly_two' => '10', 'final_exam' => '50'], 1))
            ->assertOk()->assertJsonPath('saved.0.total', 100)->assertJsonPath('saved.0.version', 2);
        $this->assertDatabaseHas('jabalia_term_marks', ['organization_id' => 1, 'school_id' => 10, 'section_id' => 10,
            'academic_term_id' => 10, 'child_id' => 10, 'subject_id' => 10, 'teacher_id' => 1, 'monthly_one' => 10, 'version' => 2]);
        $this->assertDatabaseCount('jabalia_term_marks', 1);
    }

    public function test_scope_rejects_writes_to_unassigned_courses_or_by_homeroom_alone(): void
    {
        $payload = $this->payload(['monthly_one' => '1']);
        $this->putJson(self::TEACHER.'/10/10/10', $payload)->assertUnauthorized();
        $this->asUser(1)->putJson(self::TEACHER.'/11/10/10', $payload)->assertNotFound();
        $this->putJson(self::TEACHER.'/10/20/10', $payload)->assertNotFound();
        $this->putJson(self::TEACHER.'/10/10/20', $payload)->assertNotFound();
        $this->putJson(self::TEACHER.'/10/10/10', $this->payload(['monthly_one' => '1'], child: 11))->assertUnprocessable();
        $this->asUser(3)->putJson(self::TEACHER.'/10/10/10', $payload)->assertForbidden();
        $this->asUser(2)->putJson(self::TEACHER.'/10/10/10', $payload)->assertNotFound();
        DB::table('teacher_assignments')->where('section_id', 10)->update(['status' => 'ended', 'ends_on' => '2026-12-19']);
        $this->asUser(1)->putJson(self::TEACHER.'/10/10/10', $payload)->assertNotFound();
        $this->assertDatabaseCount('jabalia_term_marks', 0);
    }

    public function test_late_and_future_edits_lock_and_a_second_teacher_cannot_overwrite_someone_elses_marks(): void
    {
        $course = self::TEACHER.'/10/10/10';
        $this->asUser(1)->putJson(self::TEACHER.'/10/10/12', $this->payload(['monthly_one' => '1']))->assertConflict();
        $this->putJson($course, $this->payload(['monthly_one' => '5']))->assertOk();
        DB::table('teacher_assignments')->insert(['section_id' => 10, 'teacher_id' => 2, 'subject_id' => 10, 'starts_on' => '2026-11-01']);
        $this->asUser(2)->getJson($course)->assertOk()->assertJsonPath('students.0.can_edit', false);
        $this->putJson($course, $this->payload(['monthly_one' => '6'], 1))->assertForbidden();
        $this->travelTo(CarbonImmutable::parse('2027-01-16 10:00:00', 'Asia/Hebron'));
        $this->asUser(1)->getJson($course)->assertOk()->assertJsonPath('students.0.can_edit', false);
        $this->putJson($course, $this->payload(['monthly_one' => '6'], 1))->assertConflict();
        $this->assertDatabaseHas('jabalia_term_marks', ['child_id' => 10, 'monthly_one' => 5, 'teacher_id' => 1]);
    }

    public function test_read_only_reviews_respect_homeroom_and_director_boundaries(): void
    {
        $this->asUser(2)->putJson(self::TEACHER.'/11/10/10', $this->payload(['monthly_one' => '7'], child: 11))->assertOk();
        $this->putJson(self::TEACHER.'/20/20/20', $this->payload(['monthly_one' => '6'], child: 20))->assertOk();
        $review = $this->asUser(1)->getJson(self::HOMEROOM.'?section_id=11&term_id=10')->assertOk()
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.marks.monthly_one', 7)->assertJsonPath('records.0.total', null);
        $this->assertStringContainsString('no-store', $review->headers->get('Cache-Control'));
        $this->getJson(self::HOMEROOM.'?section_id=20&term_id=20')->assertNotFound();
        $this->putJson(self::HOMEROOM.'?section_id=11&term_id=10', [])->assertMethodNotAllowed();
        $this->asUser(2)->getJson(self::HOMEROOM.'?section_id=11&term_id=10')->assertNotFound();
        $this->asUser(3)->getJson(self::DIRECTOR.'?section_id=11&term_id=10&child_id=11')->assertOk()->assertJsonPath('records.0.child_id', 11);
        $this->getJson(self::DIRECTOR.'?section_id=20&term_id=20')->assertNotFound();
        $this->asUser(4)->getJson(self::DIRECTOR.'?section_id=20&term_id=20')->assertOk()->assertJsonPath('records.0.child_id', 20);
        $this->asUser(5)->getJson(self::DIRECTOR)->assertNotFound();
        $this->asUser(6)->getJson(self::DIRECTOR)->assertUnauthorized();
        DB::table('sections')->where('id', 11)->update(['homeroom_teacher_id' => 2]);
        $this->asUser(1)->getJson(self::HOMEROOM.'?section_id=11&term_id=10')->assertNotFound();
    }

    public function test_partial_save_rejects_fractions_unknown_keys_and_any_unenrolled_row(): void
    {
        $course = self::TEACHER.'/10/10/10';
        foreach ([['monthly_one' => '1.5'], ['monthly_one' => '11'], ['monthly_one' => null],
            ['fake_component' => '1'], ['final_exam' => '-1']] as $marks) {
            $this->asUser(1)->putJson($course, $this->payload($marks))->assertUnprocessable();
        }
        $rows = [...$this->payload(['monthly_one' => '4'])['rows'], ...$this->payload(['monthly_one' => '1'], child: 11)['rows']];
        $this->putJson($course, ['rows' => $rows])->assertUnprocessable();
        $this->assertDatabaseCount('jabalia_term_marks', 0);
    }
}
