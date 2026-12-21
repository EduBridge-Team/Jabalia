<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class JabaliaExamScheduleTest extends TestCase
{
    private const ROOT = '/api/institutions/jabalia/exam-schedule';

    private const SECRET = 'test-only-exam-schedule-synthetic-key';

    private array $local;

    private array $other;

    private int $org;

    private int $director;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => true]);
        if (DB::getDriverName() === 'pgsql') {
            $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
        } else {
            $this->sqliteFixtureSchema();
        }
        $this->org = DB::table('organizations')->insertGetId(['name' => 'Synthetic education', 'slug' => 'jabalia']);
        $this->local = $this->school('local');
        $this->other = $this->school('other');
        $this->director = $this->person('director', 'institution', $this->local['school']);
    }

    private function sqliteFixtureSchema(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('role');
            $table->string('password');
            $table->string('verification_status');
        });
        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id');
            $table->foreignId('user_id');
            $table->string('role');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('school_management_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id');
            $table->foreignId('user_id');
            $table->string('role');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
        });
        Schema::create('children', fn (Blueprint $table) => $table->id());
        (require database_path('migrations/2026_10_08_140000_create_institution_academic_structure.php'))->up();
        (require database_path('migrations/2026_12_21_000000_create_jabalia_exams.php'))->up();
    }

    private function school(string $name): array
    {
        $school = DB::table('schools')->insertGetId(['organization_id' => $this->org, 'name' => 'Synthetic '.$name, 'slug' => $name]);
        $year = DB::table('academic_years')->insertGetId(['school_id' => $school, 'name' => 'Fixture year', 'starts_on' => '2030-09-01', 'ends_on' => '2031-06-30']);
        $term = DB::table('academic_terms')->insertGetId(['academic_year_id' => $year, 'name' => 'Fixture term', 'starts_on' => '2030-09-01', 'ends_on' => '2031-01-31']);
        $grade = DB::table('grades')->insertGetId(['school_id' => $school, 'name' => 'Fixture grade']);
        $section = DB::table('sections')->insertGetId(['grade_id' => $grade, 'academic_year_id' => $year, 'name' => 'A']);
        $peer = DB::table('sections')->insertGetId(['grade_id' => $grade, 'academic_year_id' => $year, 'name' => 'B']);
        $subject = DB::table('subjects')->insertGetId(['school_id' => $school, 'name' => 'Fixture subject']);

        return compact('school', 'year', 'term', 'section', 'peer', 'subject');
    }

    private function person(string $name, string $role, ?int $school = null, bool $future = false): int
    {
        $user = DB::table('users')->insertGetId([
            'name' => 'Fixture '.$name, 'email' => "$name@example.test", 'role' => $role, 'password' => 'unused', 'verification_status' => 'verified',
        ]);
        DB::table('organization_user')->insert(['organization_id' => $this->org, 'user_id' => $user, 'role' => $role === 'institution' ? 'owner' : $role]);
        if ($school !== null) {
            DB::table('school_management_assignments')->insert([
                'school_id' => $school, 'user_id' => $user, 'role' => 'director', 'starts_at' => $future ? now()->addDay() : now()->subDay(),
            ]);
        }

        return $user;
    }

    private function asUser(?int $user = null): static
    {
        return $this->withToken(AuthCredentials::issue(DB::table('users')->find($user ?? $this->director), self::SECRET));
    }

    private function values(array $overrides = []): array
    {
        return array_replace(['subject_id' => $this->local['subject'], 'exam_date' => '2030-12-05', 'starts_at' => '09:00', 'ends_at' => '10:00'], $overrides);
    }

    private function createPayload(array $overrides = []): array
    {
        return $this->values(['section_id' => $this->local['section'], 'academic_term_id' => $this->local['term'], ...$overrides]);
    }

    private function scheduleUrl(?array $scope = null): string
    {
        $scope ??= $this->local;

        return self::ROOT.'?section_id='.$scope['section'].'&academic_term_id='.$scope['term'];
    }

    public function test_private_director_crud_rejects_stale_edits_and_deletion(): void
    {
        $this->asUser()->getJson(self::ROOT)->assertOk()->assertJsonCount(2, 'sections')->assertJsonCount(1, 'terms')
            ->assertJsonCount(1, 'subjects')->assertJsonPath('subjects.0.id', $this->local['subject']);
        $response = $this->getJson($this->scheduleUrl())->assertOk()->assertJsonCount(0, 'exams');
        $this->assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $this->assertStringContainsString('private', $response->headers->get('cache-control'));
        $id = $this->postJson(self::ROOT, $this->createPayload())->assertCreated()->assertJsonPath('version', 1)->json('id');
        $this->getJson($this->scheduleUrl())->assertOk()->assertJsonPath('exams.0.id', $id)->assertJsonPath('exams.0.subject_name', 'Fixture subject');
        $this->patchJson(self::ROOT.'/'.$id, $this->values(['version' => 1, 'starts_at' => '09:15']))->assertOk()->assertJsonPath('version', 2);
        $this->patchJson(self::ROOT.'/'.$id, $this->values(['version' => 1]))->assertConflict()->assertJsonPath('code', 'exam_stale');
        $this->deleteJson(self::ROOT.'/'.$id, ['version' => 1])->assertConflict()->assertJsonPath('code', 'exam_stale');
        $this->assertDatabaseHas('jabalia_exams', ['id' => $id, 'starts_at' => '09:15:00', 'version' => 2]);
        $this->deleteJson(self::ROOT.'/'.$id, ['version' => 2])->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseEmpty('jabalia_exams');
        if (DB::getDriverName() === 'pgsql') {
            $this->assertDatabaseEmpty('timetable_entries');
            $this->assertDatabaseEmpty('jabalia_term_marks');
        }
    }

    public function test_only_currently_appointed_directors_can_view_or_change_exams_in_their_school(): void
    {
        $this->getJson(self::ROOT)->assertUnauthorized();
        $teacher = $this->person('teacher', 'teacher');
        $parent = $this->person('parent', 'parent');
        $unappointed = $this->person('no-appointment', 'institution');
        $future = $this->person('future', 'institution', $this->other['school'], true);
        foreach ([$teacher, $parent] as $denied) {
            $this->assertContains($this->asUser($denied)->getJson(self::ROOT)->status(), [401, 403]);
            $this->assertContains($this->postJson(self::ROOT, $this->createPayload())->status(), [401, 403]);
        }
        foreach ([$unappointed, $future] as $denied) {
            $this->asUser($denied)->getJson(self::ROOT)->assertNotFound();
            $this->postJson(self::ROOT, $this->createPayload())->assertNotFound();
        }
        $id = $this->asUser()->postJson(self::ROOT, $this->createPayload())->assertCreated()->json('id');
        $this->getJson($this->scheduleUrl($this->other))->assertNotFound();
        $this->postJson(self::ROOT, $this->createPayload(['section_id' => $this->other['section']]))->assertNotFound();
        $this->postJson(self::ROOT, $this->createPayload(['academic_term_id' => $this->other['term']]))->assertNotFound();
        $this->postJson(self::ROOT, $this->createPayload(['subject_id' => $this->other['subject']]))->assertNotFound();
        DB::table('school_management_assignments')->where('user_id', $future)->update(['ends_at' => now()->addDays(2)]);
        $otherDirector = $this->person('other-director', 'institution', $this->other['school']);
        $this->asUser($otherDirector)->getJson($this->scheduleUrl())->assertNotFound();
        $this->getJson($this->scheduleUrl($this->other))->assertOk()->assertJsonCount(0, 'exams');
        $this->patchJson(self::ROOT.'/'.$id, $this->values(['version' => 1]))->assertNotFound();
        $this->deleteJson(self::ROOT.'/'.$id, ['version' => 1])->assertNotFound();
        DB::table('school_management_assignments')->where('user_id', $this->director)->update(['ends_at' => now()]);
        $this->asUser()->getJson(self::ROOT)->assertNotFound();
        $this->deleteJson(self::ROOT.'/'.$id, ['version' => 1])->assertNotFound();
        $this->assertDatabaseCount('jabalia_exams', 1);
    }

    public function test_validates_slots_and_blocks_only_overlaps_for_the_same_class_and_day(): void
    {
        $this->asUser();
        $this->postJson(self::ROOT, $this->createPayload(['exam_date' => '2031-02-01']))->assertUnprocessable()->assertJsonPath('code', 'exam_date_outside_term');
        $this->postJson(self::ROOT, $this->createPayload(['exam_date' => '2030-02-31']))->assertUnprocessable();
        $this->postJson(self::ROOT, $this->createPayload(['ends_at' => '09:00']))->assertUnprocessable();
        $this->postJson(self::ROOT, $this->createPayload(['starts_at' => '24:00']))->assertUnprocessable();
        $this->postJson(self::ROOT, $this->createPayload(['school_id' => $this->other['school']]))->assertUnprocessable();
        $this->postJson(self::ROOT, $this->createPayload())->assertCreated();
        $this->postJson(self::ROOT, $this->createPayload(['starts_at' => '09:59', 'ends_at' => '10:30']))
            ->assertConflict()->assertJsonPath('code', 'exam_overlap');
        $this->postJson(self::ROOT, $this->createPayload(['starts_at' => '08:30', 'ends_at' => '11:00']))->assertConflict();
        $id = $this->postJson(self::ROOT, $this->createPayload(['starts_at' => '10:00', 'ends_at' => '10:30']))->assertCreated()->json('id');
        $this->patchJson(self::ROOT.'/'.$id, $this->values(['starts_at' => '09:59', 'ends_at' => '10:30', 'version' => 1]))->assertConflict();
        $this->postJson(self::ROOT, $this->createPayload(['section_id' => $this->local['peer']]))->assertCreated();
        $this->postJson(self::ROOT, $this->createPayload(['exam_date' => '2030-12-06']))->assertCreated();
        $this->assertDatabaseCount('jabalia_exams', 4);
    }

    public function test_additive_upgrade_and_nonempty_rollback_guard(): void
    {
        $migration = require database_path('migrations/2026_12_21_000000_create_jabalia_exams.php');
        $migration->down();
        $before = DB::table('academic_terms')->orderBy('id')->get()->toArray();
        $migration->up();
        $this->assertEquals($before, DB::table('academic_terms')->orderBy('id')->get()->toArray());
        $this->assertDatabaseEmpty('jabalia_exams');
        $id = $this->asUser()->postJson(self::ROOT, $this->createPayload())->assertCreated()->json('id');
        try {
            $migration->down();
            $this->fail('An exam schedule containing a saved exam must not be dropped.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Refusing to discard', $e->getMessage());
        }
        $this->assertDatabaseHas('jabalia_exams', ['id' => $id, 'version' => 1]);
    }

    public function test_concurrent_first_exam_and_overlapping_insert_use_real_postgresql_lock(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires two PostgreSQL connections.');
        }
        $config = config('database.connections.pgsql');
        $token = AuthCredentials::issue(DB::table('users')->find($this->director), self::SECRET);
        $worker = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $db = $app->make('db');
            $db->statement("SET lock_timeout = '8s'");
            echo 'pid='.$db->selectOne('select pg_backend_pid() as id')->id.PHP_EOL;
            fflush(STDOUT);
            $r = Illuminate\Http\Request::create('/api/institutions/jabalia/exam-schedule', 'POST', [], [], [],
                ['HTTP_AUTHORIZATION'=>'Bearer '.getenv('SYNTHETIC_EXAM_JWT'), 'CONTENT_TYPE'=>'application/json', 'HTTP_ACCEPT'=>'application/json'], $argv[1]);
            $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($r);
            echo json_encode(['status' => $response->getStatusCode(), 'code' => json_decode($response->getContent(), true)['code'] ?? null], JSON_THROW_ON_ERROR).PHP_EOL;
            PHP;
        $process = new Process([PHP_BINARY, '-r', $worker, json_encode($this->createPayload(['starts_at' => '09:30']), JSON_THROW_ON_ERROR)], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '', 'DB_HOST' => $config['host'],
            'DB_PORT' => (string) $config['port'], 'DB_DATABASE' => $config['database'], 'DB_USERNAME' => $config['username'],
            'DB_PASSWORD' => $config['password'], 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'JABALIA_RESTRICT_LOGIN' => 'true',
            'JWT_SECRET' => self::SECRET, 'SYNTHETIC_EXAM_JWT' => $token,
        ], null, 14);
        DB::beginTransaction();
        try {
            $this->asUser()->postJson(self::ROOT, $this->createPayload())->assertCreated();
            $process->start();
            $waiting = false;
            $deadline = microtime(true) + 6;
            while ($process->isRunning() && microtime(true) < $deadline) {
                if (preg_match('/^pid=(\d+)$/m', $process->getOutput(), $match)) {
                    $waiting = DB::selectOne('select pg_backend_pid() = any(pg_blocking_pids(?)) as waiting', [(int) $match[1]])->waiting;
                    if ($waiting) {
                        break;
                    }
                }
                usleep(20000);
            }
            $this->assertTrue($waiting, 'Second HTTP writer did not wait on PostgreSQL: '.$process->getOutput().' '.$process->getErrorOutput());
            DB::commit();
            $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            $lines = explode("\n", trim($process->getOutput()));
            $this->assertSame(['status' => 409, 'code' => 'exam_overlap'], json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR));
            $this->assertDatabaseCount('jabalia_exams', 1);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $process->stop(0.1);
        }
    }
}
