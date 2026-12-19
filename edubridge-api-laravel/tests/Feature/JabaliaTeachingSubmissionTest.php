<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JabaliaTeachingSubmissionTest extends TestCase
{
    private const TEACHER = '/api/institutions/jabalia/my-teaching-submissions';

    private const DIRECTOR = '/api/institutions/jabalia/schools/10/teaching-submissions';

    private const SECRET = 'test-only-teaching-submission-signing-key-32-bytes';

    private const MIGRATIONS = [
        '2026_10_08_140000_create_institution_academic_structure',
        '2026_10_08_142000_create_institution_timetable_tables',
        '2026_11_08_090000_add_teacher_assignment_lifecycle',
        '2026_12_19_210000_create_jabalia_teaching_submissions',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-19 12:00:00', 'Asia/Hebron'));
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => true,
            'jabalia.disabled_features' => ['noor', 'lessons']]);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('role');
            $table->string('verification_status');
        });
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('children', fn (Blueprint $table) => $table->id());
        foreach (self::MIGRATIONS as $name) {
            (require database_path("migrations/$name.php"))->up();
        }

        DB::table('organizations')->insert([['id' => 1, 'slug' => 'jabalia'], ['id' => 2, 'slug' => 'other']]);
        foreach ([1 => 'teacher', 2 => 'teacher', 3 => 'institution', 4 => 'institution', 5 => 'teacher'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => "Account $id", 'email' => "account$id@example.test",
                'role' => $role, 'verification_status' => 'verified']);
            DB::table('organization_user')->insert(['organization_id' => $id === 4 ? 2 : 1, 'user_id' => $id,
                'role' => $id === 5 || $role === 'institution' ? 'owner' : 'teacher']);
        }
        // A Jabalia member can also have valid access elsewhere. This workflow still never crosses tenants.
        DB::table('organization_user')->insert(['organization_id' => 2, 'user_id' => 3, 'role' => 'owner']);
        foreach ([10 => 1, 20 => 1, 30 => 2] as $school => $org) {
            DB::table('schools')->insert(['id' => $school, 'organization_id' => $org, 'name' => "School $school"]);
            DB::table('academic_years')->insert(['id' => $school, 'school_id' => $school, 'name' => '2026/27',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'is_current' => true]);
            DB::table('academic_terms')->insert(['id' => $school, 'academic_year_id' => $school, 'name' => 'First',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-01-31']);
            DB::table('grades')->insert(['id' => $school, 'school_id' => $school, 'name' => "Grade $school"]);
            DB::table('sections')->insert(['id' => $school, 'grade_id' => $school, 'academic_year_id' => $school, 'name' => 'A']);
            DB::table('subjects')->insert(['id' => $school, 'school_id' => $school, 'name' => 'Math']);
        }
        DB::table('subjects')->insert(['id' => 11, 'school_id' => 10, 'name' => 'Arabic']);
        $this->assign(1, 10, 10);
        $this->assign(2, 10, 11);
        $this->assign(1, 30, 30);
        foreach ([11 => [10, 10, 1, 2], 12 => [10, 11, 2, 3], 31 => [30, 30, 1, 2]] as $period => [$school, $subject, $teacher, $number]) {
            DB::table('timetable_entries')->insert(['id' => $period, 'school_id' => $school, 'academic_year_id' => $school,
                'section_id' => $school, 'subject_id' => $subject, 'teacher_id' => $teacher, 'weekday' => 7, 'period_number' => $number]);
        }
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(self::MIGRATIONS) as $name) {
            (require database_path("migrations/$name.php"))->down();
        }
        foreach (['children', 'schools', 'organization_user', 'organizations', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    private function asUser(int $id): static
    {
        return $this->withToken(AuthCredentials::issue(DB::table('users')->find($id), self::SECRET));
    }

    private function assign(int $teacher, int $section, int $subject, string $starts = '2026-09-01'): void
    {
        DB::table('teacher_assignments')->insert(['teacher_id' => $teacher, 'section_id' => $section, 'subject_id' => $subject,
            'starts_on' => $starts]);
    }

    private function prep(array $override = []): array
    {
        return [...['kind' => 'lesson_prep', 'title' => 'Fractions', 'content' => "Warm-up\nExamples", 'timetable_entry_id' => 11,
            'lesson_on' => '2026-12-20'], ...$override];
    }

    private function plan(array $override = []): array
    {
        return [...['kind' => 'teaching_plan', 'title' => 'Semester math', 'content' => 'Unit sequence and assessment',
            'section_id' => 10, 'subject_id' => 10, 'academic_term_id' => 10], ...$override];
    }

    public function test_teacher_submits_both_kinds_and_director_approves_each_independently(): void
    {
        $options = $this->asUser(1)->getJson(self::TEACHER.'/options')->assertOk();
        $this->assertSame([11], array_column($options->json('periods'), 'timetable_entry_id'));
        $this->assertSame([10], array_column($options->json('plans'), 'academic_term_id'));
        $p = $this->postJson(self::TEACHER, $this->prep())->assertCreated()->assertJsonPath('submission.teacher_id', 1)
            ->assertJsonPath('submission.lesson_on', '2026-12-20')->assertJsonPath('submission.period_number', 2)->json('submission.id');
        $t = $this->postJson(self::TEACHER, $this->plan())->assertCreated()->assertJsonPath('submission.academic_term_id', 10)
            ->assertJsonPath('submission.term_name', 'First')->json('submission.id');
        $this->asUser(2)->getJson(self::TEACHER)->assertOk()->assertJsonCount(0, 'submissions.data');
        $this->asUser(3)->getJson(self::DIRECTOR.'?kind=lesson_prep&status=pending')->assertOk()
            ->assertJsonCount(1, 'submissions.data')->assertJsonPath('submissions.data.0.content', "Warm-up\nExamples");
        $this->postJson(self::DIRECTOR."/$p/approve")->assertOk()->assertJsonPath('submission.id', $p);
        $this->assertDatabaseHas('jabalia_teaching_submissions', ['id' => $p, 'approved_by' => 3]);
        $this->assertDatabaseHas('jabalia_teaching_submissions', ['id' => $t, 'approved_at' => null, 'approved_by' => null]);
        $this->postJson(self::DIRECTOR."/$p/approve")->assertConflict();
        $this->postJson(self::DIRECTOR."/$t/approve")->assertOk();
        $this->asUser(1)->getJson(self::TEACHER.'?status=approved')->assertOk()->assertJsonCount(2, 'submissions.data');
    }

    public function test_inactive_or_out_of_scope_targets_cannot_be_submitted(): void
    {
        $this->asUser(1);
        foreach ([$this->prep(['timetable_entry_id' => 12]), $this->prep(['timetable_entry_id' => 31]),
            $this->prep(['lesson_on' => '2026-12-21']), $this->prep(['lesson_on' => '2027-07-04']),
            $this->plan(['subject_id' => 11]), $this->plan(['academic_term_id' => 20]),
            $this->plan(['section_id' => 30, 'subject_id' => 30, 'academic_term_id' => 30]),
            $this->prep(['teacher_id' => 2]), $this->plan(['approved_by' => 3]), $this->plan(['content' => '    ']),
            $this->plan(['timetable_entry_id' => 11])] as $invalid) {
            $this->postJson(self::TEACHER, $invalid)->assertUnprocessable();
        }
        DB::table('teacher_assignments')->where('section_id', 10)->where('teacher_id', 1)->update(['status' => 'ended']);
        $this->assign(1, 10, 10, '2026-12-20');
        $this->getJson(self::TEACHER.'/options')->assertOk()->assertJsonCount(0, 'periods')->assertJsonCount(0, 'plans');
        $this->postJson(self::TEACHER, $this->prep())->assertUnprocessable();
        $this->postJson(self::TEACHER, $this->plan())->assertUnprocessable();
        $this->assertDatabaseCount('jabalia_teaching_submissions', 0);
    }

    public function test_role_membership_and_review_school_are_enforced_and_a_former_teacher_cannot_self_approve(): void
    {
        $this->postJson(self::TEACHER, $this->plan())->assertUnauthorized();
        $id = $this->asUser(1)->postJson(self::TEACHER, $this->plan())->assertCreated()->json('submission.id');
        $this->getJson(self::DIRECTOR)->assertForbidden();
        $this->postJson(self::DIRECTOR."/$id/approve")->assertForbidden();
        $this->asUser(5)->postJson(self::DIRECTOR."/$id/approve")->assertUnauthorized();
        $this->asUser(3)->postJson(self::TEACHER, $this->plan())->assertForbidden();
        $this->getJson(str_replace('/10/', '/30/', self::DIRECTOR))->assertNotFound();
        $otherSchool = str_replace('/10/', '/20/', self::DIRECTOR);
        $this->getJson($otherSchool)->assertOk()->assertJsonCount(0, 'submissions.data');
        $this->postJson($otherSchool."/$id/approve")->assertNotFound();
        $this->getJson(str_replace('/jabalia/', '/other/', self::DIRECTOR))->assertForbidden();
        DB::table('users')->where('id', 1)->update(['role' => 'institution']);
        DB::table('organization_user')->where('user_id', 1)->update(['role' => 'owner']);
        $this->asUser(1)->postJson(self::DIRECTOR."/$id/approve")->assertForbidden();
        $this->assertDatabaseHas('jabalia_teaching_submissions', ['id' => $id, 'approved_at' => null]);
        DB::table('organization_user')->where('user_id', 3)->where('organization_id', 1)->update(['is_active' => false]);
        $this->asUser(3)->postJson(self::DIRECTOR."/$id/approve")->assertUnauthorized();
    }

    public function test_removing_slot_does_not_remove_submitted_work_or_its_period_snapshot(): void
    {
        $id = $this->asUser(1)->postJson(self::TEACHER, $this->prep())->assertCreated()->json('submission.id');
        DB::table('timetable_entries')->where('id', 11)->delete();
        $this->asUser(3)->getJson(self::DIRECTOR)->assertOk()->assertJsonPath('submissions.data.0.id', $id)
            ->assertJsonPath('submissions.data.0.timetable_entry_id', null)
            ->assertJsonPath('submissions.data.0.period_number', 2)->assertJsonPath('submissions.data.0.lesson_on', '2026-12-20');
        $this->postJson(self::DIRECTOR."/$id/approve")->assertOk();
    }
}
