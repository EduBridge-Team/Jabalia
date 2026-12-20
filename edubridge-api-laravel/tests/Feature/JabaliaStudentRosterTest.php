<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JabaliaStudentRosterTest extends TestCase
{
    private const SECRET = 'test-only-roster-key-for-synthetic-records';

    private const PREFIX = '/api/institutions/jabalia/schools/10/academic/student-roster/preview';

    private const APPROVE = '/api/institutions/jabalia/schools/10/academic/student-roster/approve';

    private const MIGRATIONS = [
        '2026_10_08_140000_create_institution_academic_structure',
        '2026_11_08_090000_add_teacher_assignment_lifecycle',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Hebron'));
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('r', 32))]);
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
            $t->string('child_national_id')->nullable();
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

        if (DB::getDriverName() === 'pgsql') {
            (require database_path('migrations/2026_10_25_170000_create_school_enrollment_requests.php'))->up();
        } else {
            // The production request migration uses an ALTER TABLE syntax exclusive to PostgreSQL.
            Schema::create('school_enrollment_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('child_id');
                $t->unsignedBigInteger('school_id');
                $t->unsignedBigInteger('requested_by');
                $t->string('status');
                $t->unsignedInteger('version')->default(1);
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
            });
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
            DB::table('children')->insert(['id' => $id, 'organization_id' => $org, 'name' => "Synthetic student $id", 'child_national_id' => sprintf('%09d', $id)]);
            DB::table('student_enrollments')->insert(['id' => $id, 'child_id' => $id, 'section_id' => $section, 'status' => 'active', 'enrolled_on' => '2026-10-01']);
            DB::table('teacher_assignments')->insert(['section_id' => $section, 'teacher_id' => $actor, 'subject_id' => $section === 11 ? 10 : $section, 'starts_on' => '2026-11-01']);
        }
        foreach ([51, 52, 53, 54, 55, 56] as $id) {
            DB::table('children')->insert(['id' => $id, 'organization_id' => 1, 'name' => "Synthetic student $id", 'child_national_id' => sprintf('%09d', $id === 56 ? 55 : $id)]);
        }
        foreach ([51 => [10, 'approved', '2026-12-18'], 52 => [10, 'pending', null], 53 => [20, 'approved', '2026-12-18'], 54 => [10, 'approved', '2026-08-01'], 55 => [10, 'pending', null], 56 => [10, 'pending', null]] as $id => [$school, $status, $date]) {
            DB::table('school_enrollment_requests')->insert(['child_id' => $id, 'school_id' => $school, 'requested_by' => 6, 'status' => $status, 'decided_at' => $date, 'decided_by' => $date ? 3 : null]);
        }
        DB::table('school_management_assignments')->insert([
            ['school_id' => 10, 'user_id' => 3, 'role' => 'director', 'starts_at' => '2026-09-01 00:00:00'],
            ['school_id' => 20, 'user_id' => 4, 'role' => 'director', 'starts_at' => '2026-09-01 00:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('school_enrollment_requests');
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

    private static function batch(array $students, int $section = 10, int $year = 10): array
    {
        $rows = [];
        foreach (array_values($students) as $index => $id) {
            $rows[] = ['row' => 2 + $index, 'national_id' => sprintf('%09d', $id), 'section_id' => $section];
        }

        return ['year_id' => $year, 'rows' => $rows];
    }

    public function test_roster_throttles_are_independent_of_health_tenant_and_each_other(): void
    {
        $this->getJson('/api/health')->assertOk();
        $this->getJson('/api/institutions/jabalia/context')->assertOk();
        $this->postJson(self::PREFIX, [])->assertUnauthorized();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson(self::APPROVE, [])->assertUnauthorized();
        }
        $this->postJson(self::APPROVE, [])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->postJson(self::PREFIX, [])->assertUnauthorized();
        $this->getJson('/api/health')->assertOk();
    }

    public function test_preview_preserves_admissions_and_discloses_no_id_or_name(): void
    {
        $before = DB::table('student_enrollments')->count();
        $this->asUser(3)->postJson(self::PREFIX, self::batch([10, 11, 51, 52, 53, 54, 55, 30, 99]))
            ->assertOk()->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-store, private')
            ->assertJsonStructure(['preview_token'])->assertJsonPath('rows', [
                ['row' => 2, 'status' => 'already_present'],
                ['row' => 3, 'status' => 'different_placement'],
                ['row' => 4, 'status' => 'eligible'],
                ['row' => 5, 'status' => 'admission_review'],
                ['row' => 6, 'status' => 'no_match'],
                ['row' => 7, 'status' => 'admission_review'],
                ['row' => 8, 'status' => 'ambiguous'],
                ['row' => 9, 'status' => 'no_match'],
                ['row' => 10, 'status' => 'no_match'],
            ]);
        self::assertSame($before, DB::table('student_enrollments')->count());
    }

    public function test_only_the_current_director_of_the_selected_school_may_preview(): void
    {
        $this->postJson(self::PREFIX, self::batch([51]))->assertUnauthorized();
        $this->asUser(1)->postJson(self::PREFIX, self::batch([51]))->assertForbidden();
        $this->asUser(4)->postJson(self::PREFIX, self::batch([51]))->assertForbidden();
        $this->asUser(5)->postJson(self::PREFIX, self::batch([51]))->assertForbidden();
        $this->asUser(3)->postJson(self::PREFIX, self::batch([51], year: 20))->assertUnprocessable();
        DB::table('school_management_assignments')->where('user_id', 3)->update(['starts_at' => '2027-01-01']);
        $this->asUser(3)->postJson(self::PREFIX, self::batch([51]))->assertForbidden();
    }

    public function test_preview_rejects_duplicate_ids_wrong_sections_and_full_sections(): void
    {
        $this->asUser(3)->postJson(self::PREFIX, self::batch([51, 51]))->assertOk()
            ->assertJsonPath('rows.0.status', 'duplicate_id')->assertJsonPath('rows.1.status', 'duplicate_id');
        $this->asUser(3)->postJson(self::PREFIX, self::batch([51], section: 20))->assertOk()
            ->assertJsonPath('rows.0.status', 'section');
        DB::table('sections')->where('id', 10)->update(['capacity' => 1]);
        $this->asUser(3)->postJson(self::PREFIX, self::batch([51]))->assertOk()->assertJsonPath('rows.0.status', 'full');
    }

    public function test_approval_is_bound_to_the_reviewed_eligible_rows_and_replays_do_not_duplicate(): void
    {
        $preview = $this->asUser(3)->postJson(self::PREFIX, self::batch([51, 52, 10]))->assertOk();
        $token = $preview->json('preview_token');
        self::assertIsString($token);
        $preview->assertDontSee('000000051')->assertDontSee('Synthetic student');
        $this->assertDatabaseMissing('student_enrollments', ['child_id' => 51]);
        $this->asUser(3)->postJson(self::APPROVE, ['preview_token' => $token])->assertOk()
            ->assertExactJson(['rows' => [['row' => 2, 'status' => 'imported']]]);
        $this->assertDatabaseHas('student_enrollments', ['child_id' => 51, 'section_id' => 10, 'status' => 'active']);
        $this->assertDatabaseMissing('student_enrollments', ['child_id' => 52]);
        $this->assertDatabaseHas('school_enrollment_requests', ['child_id' => 52, 'status' => 'pending', 'version' => 1]);
        $this->asUser(3)->postJson(self::APPROVE, ['preview_token' => $token])->assertOk()
            ->assertExactJson(['rows' => [['row' => 2, 'status' => 'already_present']]]);
        self::assertSame(1, DB::table('student_enrollments')->where('child_id', 51)->count());
    }

    public function test_changed_clearance_rolls_back_the_whole_batch(): void
    {
        DB::table('school_enrollment_requests')->where('child_id', 52)->update(['status' => 'approved', 'decided_by' => 3, 'decided_at' => '2026-12-18']);
        $token = $this->asUser(3)->postJson(self::PREFIX, self::batch([51, 52]))->assertOk()->json('preview_token');
        DB::table('school_enrollment_requests')->where('child_id', 52)->update(['version' => 2]);
        $this->asUser(3)->postJson(self::APPROVE, ['preview_token' => $token])->assertConflict();
        $this->assertDatabaseMissing('student_enrollments', ['child_id' => 51]);
        $this->assertDatabaseMissing('student_enrollments', ['child_id' => 52]);
    }

    public function test_approval_does_not_accept_a_moved_identity_wrong_actor_or_expired_preview(): void
    {
        $token = $this->asUser(3)->postJson(self::PREFIX, self::batch([51]))->assertOk()->json('preview_token');
        DB::table('school_management_assignments')->where('school_id', 10)->update(['user_id' => 5]);
        $this->asUser(5)->postJson(self::APPROVE, ['preview_token' => $token])->assertForbidden();
        DB::table('school_management_assignments')->where('school_id', 10)->update(['user_id' => 3]);
        DB::table('children')->where('id', 51)->update(['child_national_id' => '000100051']);
        $this->asUser(3)->postJson(self::APPROVE, ['preview_token' => $token])->assertConflict();
        $this->travel(11)->minutes();
        $this->asUser(3)->postJson(self::APPROVE, ['preview_token' => $token])->assertConflict();
        $this->assertDatabaseMissing('student_enrollments', ['child_id' => 51]);
    }
}
