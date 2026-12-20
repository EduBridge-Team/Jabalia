<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

class JabaliaPostgresOrganizationLockTest extends TestCase
{
    public function test_saved_lesson_edit_and_substitution_serialize_in_both_orders(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL.');
        }
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-20 12:00:00', 'Asia/Hebron'));
        [$org, $school, $year, $term, $section, $subject, $users] = $this->lessonWriterFixture();
        $entry = DB::table('timetable_entries')->insertGetId([
            'school_id' => $school, 'academic_year_id' => $year, 'academic_term_id' => $term, 'section_id' => $section,
            'subject_id' => $subject, 'teacher_id' => $users['regular'], 'weekday' => 7, 'period_number' => 1,
            'starts_at' => '08:30', 'ends_at' => '09:10', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $organization = DB::table('organizations')->find($org);
        $parentRequest = function (array $data) use ($organization, $users) {
            $request = \Illuminate\Http\Request::create('/', 'POST', $data);
            $request->attributes->set('organization', $organization);
            $request->attributes->set('jwt_user', (object) ['id' => $users['director'], 'role' => 'institution']);
            return $request;
        };
        $substitution = ['class_date' => '2026-12-20', 'substitute_teacher_id' => $users['substitute']];
        $edit = ['subject_id' => $subject, 'teacher_id' => $users['regular'], 'weekday' => 7, 'period_number' => 1,
            'room' => 'First edit', 'edit_version' => \App\Support\JabaliaTimetableVersion::of(DB::table('timetable_entries')->find($entry))];

        // Parent owns the write lock; child reads the old recurrence before
        // blocking inside the real substitution controller. Only then edit it.
        DB::beginTransaction();
        $child = null;
        try {
            DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            $child = $this->waitingLessonWriter('substitute', $org, $school, $entry, $users['director'], $substitution);
            $response = app(\App\Http\Controllers\InstitutionTimetableController::class)->update($parentRequest($edit), 'jabalia', $school, $entry);
            $this->assertSame(200, $response->status());
            DB::commit();
            $this->assertWaitingLessonResult($child, 'substitution_lesson_changed');
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
            $child?->stop(0.1);
        }
        $this->assertSame(0, DB::table('class_substitutions')->count());
        $row = DB::table('timetable_entries')->find($entry);
        $this->assertSame('First edit', $row->room);

        // Reverse the order: the real substitute writer commits while the
        // edit is waiting. The new dependent row must stop the edit.
        $edit = [...$edit, 'room' => 'Blocked edit', 'edit_version' => \App\Support\JabaliaTimetableVersion::of($row)];
        DB::beginTransaction();
        $child = null;
        try {
            $response = app(\App\Http\Controllers\InstitutionSubstitutionController::class)->assign($parentRequest($substitution), 'jabalia', $school, $entry);
            $this->assertSame(201, $response->status());
            $child = $this->waitingLessonWriter('edit', $org, $school, $entry, $users['director'], $edit);
            DB::commit();
            $this->assertWaitingLessonResult($child, 'timetable_edit_linked');
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
            $child?->stop(0.1);
        }
        $this->assertSame('First edit', DB::table('timetable_entries')->find($entry)->room);
        $this->assertDatabaseHas('class_substitutions', [
            'timetable_entry_id' => $entry, 'original_teacher_id' => $users['regular'],
            'substitute_teacher_id' => $users['substitute'], 'class_date' => '2026-12-20',
        ]);
    }

    public function test_semester_bell_settings_and_lesson_writes_serialize_in_both_orders(): void
    {
        if (DB::getDriverName() !== 'pgsql') $this->markTestSkipped('Requires PostgreSQL.');
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-20 12:00:00', 'Asia/Hebron'));
        [$org, $school, $year, $term, $section, $subject, $users] = $this->lessonWriterFixture();
        $scope = DB::table('organizations')->find($org);
        $request = function (array $data) use ($scope, $users) {
            $request = \Illuminate\Http\Request::create('/', 'POST', $data);
            $request->attributes->set('organization', $scope);
            $request->attributes->set('jwt_user', (object) ['id' => $users['director'], 'role' => 'institution']);
            return $request;
        };
        $bell = app(\App\Http\Controllers\JabaliaTimetableSettingsController::class);
        $timetable = app(\App\Http\Controllers\InstitutionTimetableController::class);
        $template = $bell::defaults();
        $first = $template['periods'];
        $first[0]['starts_at'] = '08:20';
        $original = ['academic_year_id' => $year, 'academic_term_id' => $term, 'section_id' => $section,
            'subject_id' => $subject, 'weekday' => 7, 'period_number' => 1, 'starts_at' => '08:30', 'ends_at' => '09:10'];
        $version = static fn () => \App\Support\JabaliaBellPeriods::version(\App\Support\JabaliaBellPeriods::resolve($school, $term));
        DB::beginTransaction();
        $child = null;
        try {
            $this->assertSame(200, $bell->updateTerm($request(['periods' => $first, 'version' => $version()]), 'jabalia', $school, $term)->status());
            $child = $this->waitingLessonWriter('lesson', $org, $school, $term, $users['director'], $original);
            DB::commit();
            $this->assertWaitingLessonResult($child, null, 422);
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
            $child?->stop(0.1);
        }
        $this->assertSame(0, DB::table('timetable_entries')->count());
        $second = $first;
        $second[0]['starts_at'] = '08:10';
        DB::beginTransaction();
        $child = null;
        try {
            $new = [...$original, 'starts_at' => '08:20'];
            $this->assertSame(201, $timetable->store($request($new), 'jabalia', $school)->status());
            $child = $this->waitingLessonWriter('bells', $org, $school, $term, $users['director'], ['periods' => $second, 'version' => $version()]);
            DB::commit();
            $this->assertWaitingLessonResult($child, 'semester_bells_saved_slots');
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
            $child?->stop(0.1);
        }
        $this->assertSame('08:20', substr(DB::table('timetable_entries')->value('starts_at'), 0, 5));
        $this->assertSame('08:20', \App\Support\JabaliaBellPeriods::resolve($school, $term)['settings']['periods'][0]['starts_at']);
        $this->assertSame($template, $bell::forSchool($school));
    }

    public function test_term_bell_migration_adds_no_settings_or_changes_to_existing_rows(): void
    {
        if (DB::getDriverName() !== 'pgsql') $this->markTestSkipped('Requires PostgreSQL.');
        Artisan::call('migrate:fresh', ['--force' => true]);
        $path = 'database/migrations/2026_12_20_030000_create_jabalia_term_bell_periods.php';
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--step' => 1, '--force' => true]));
        [, $school, $year, $term, $section, $subject] = $this->lessonWriterFixture();
        $settings = \App\Http\Controllers\JabaliaTimetableSettingsController::defaults();
        DB::table('jabalia_school_timetable_settings')->insert(['school_id' => $school, 'weekdays' => json_encode($settings['weekdays']), 'periods' => json_encode($settings['periods'])]);
        $id = DB::table('timetable_entries')->insertGetId(['school_id' => $school, 'academic_year_id' => $year,
            'academic_term_id' => $term, 'section_id' => $section, 'subject_id' => $subject, 'weekday' => 7, 'period_number' => 1,
            'starts_at' => '08:30', 'ends_at' => '09:10']);
        DB::table('class_substitutions')->insert(['timetable_entry_id' => $id, 'class_date' => '2026-12-20']);
        $tables = ['timetable_entries', 'academic_terms', 'class_substitutions', 'jabalia_school_timetable_settings'];
        $snapshot = static fn () => array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toArray(), $tables);
        $before = $snapshot();
        $this->assertSame(0, Artisan::call('migrate', ['--path' => $path, '--force' => true]));
        $this->assertEquals($before, $snapshot());
        $this->assertDatabaseCount('jabalia_term_bell_periods', 0);
        DB::table('jabalia_term_bell_periods')->insert(['academic_term_id' => $term, 'periods' => json_encode($settings['periods'])]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Retain saved term bell periods');
        (require base_path($path))->down();
    }

    private function lessonWriterFixture(): array
    {
        $org = DB::table('organizations')->insertGetId(['name' => 'Synthetic school', 'slug' => 'jabalia', 'is_active' => true]);
        $school = DB::table('schools')->insertGetId(['organization_id' => $org, 'name' => 'Synthetic school', 'slug' => 'fixture', 'is_active' => true]);
        $year = DB::table('academic_years')->insertGetId([
            'school_id' => $school, 'name' => '2026/27', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'is_current' => true,
        ]);
        $term = DB::table('academic_terms')->insertGetId([
            'academic_year_id' => $year, 'name' => 'First term', 'position' => 1, 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-19',
        ]);
        $grade = DB::table('grades')->insertGetId(['school_id' => $school, 'name' => 'Fixture grade']);
        $section = DB::table('sections')->insertGetId(['grade_id' => $grade, 'academic_year_id' => $year, 'name' => 'A']);
        $subject = DB::table('subjects')->insertGetId(['school_id' => $school, 'name' => 'Fixture subject']);
        $users = [];
        foreach (['director' => 'institution', 'regular' => 'teacher', 'substitute' => 'teacher'] as $name => $role) {
            $users[$name] = DB::table('users')->insertGetId([
                'name' => 'Fixture '.$name, 'email' => $name.'-fixture@example.test', 'password' => 'unused', 'role' => $role,
            ]);
            DB::table('organization_user')->insert([
                'organization_id' => $org, 'user_id' => $users[$name], 'role' => $role === 'institution' ? 'owner' : 'teacher', 'is_active' => true,
            ]);
        }
        DB::table('school_management_assignments')->insert([
            'school_id' => $school, 'user_id' => $users['director'], 'role' => 'director', 'starts_at' => now()->subDay(),
        ]);
        DB::table('teacher_assignments')->insert(['section_id' => $section, 'subject_id' => $subject, 'teacher_id' => $users['regular']]);
        return [$org, $school, $year, $term, $section, $subject, $users];
    }

    private function waitingLessonWriter(string $action, int $org, int $school, int $entry, int $actor, array $body): \Symfony\Component\Process\Process
    {
        $config = config('database.connections.pgsql');
        $worker = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            Carbon\Carbon::setTestNow(Carbon\CarbonImmutable::parse('2026-12-20 12:00:00', 'Asia/Hebron'));
            Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse('2026-12-20 12:00:00', 'Asia/Hebron'));
            [$action, $org, $school, $entry, $actor, $body] = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
            $db = $app->make('db');
            $db->statement("SET lock_timeout = '8s'");
            $request = Illuminate\Http\Request::create('/', 'POST', $body);
            $request->attributes->set('organization', $db->table('organizations')->find($org));
            $request->attributes->set('jwt_user', (object) ['id' => $actor, 'role' => 'institution']);
            echo 'pid='.$db->selectOne('select pg_backend_pid() as id')->id.PHP_EOL;
            fflush(STDOUT);
            $timetable = $app->make(App\Http\Controllers\InstitutionTimetableController::class);
            $response = match ($action) {
                'edit' => $timetable->update($request, 'jabalia', $school, $entry),
                'lesson' => $timetable->store($request, 'jabalia', $school),
                'bells' => $app->make(App\Http\Controllers\JabaliaTimetableSettingsController::class)
                    ->updateTerm($request, 'jabalia', $school, $entry),
                default => $app->make(App\Http\Controllers\InstitutionSubstitutionController::class)
                    ->assign($request, 'jabalia', $school, $entry),
            };
            echo json_encode(['status' => $response->status(), 'code' => $response->getData(true)['code'] ?? null], JSON_THROW_ON_ERROR).PHP_EOL;
            PHP;
        $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-r', $worker, json_encode([
            $action, $org, $school, $entry, $actor, $body,
        ], JSON_THROW_ON_ERROR)], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '',
            'DB_HOST' => $config['host'], 'DB_PORT' => (string) $config['port'], 'DB_DATABASE' => $config['database'],
            'DB_USERNAME' => $config['username'], 'DB_PASSWORD' => $config['password'],
        ], null, 12);
        $process->start();
        $deadline = microtime(true) + 5;
        try {
            do {
                if (preg_match('/^pid=(\d+)$/m', $process->getOutput(), $match)) {
                    $blocked = DB::selectOne('select pg_backend_pid() = any(pg_blocking_pids(?)) as waiting', [(int) $match[1]]);
                    if ($blocked->waiting) return $process;
                }
                if (!$process->isRunning()) break;
                usleep(20000);
            } while (microtime(true) < $deadline);
            $this->fail('The real second writer did not wait on the parent PostgreSQL transaction: '.$process->getErrorOutput());
        } catch (\Throwable $e) {
            $process->stop(0.1);
            throw $e;
        }
    }

    private function assertWaitingLessonResult(\Symfony\Component\Process\Process $process, ?string $code, int $status = 409): void
    {
        $this->assertSame(0, $process->wait(), $process->getErrorOutput());
        $lines = explode("\n", trim($process->getOutput()));
        $this->assertSame(['status' => $status, 'code' => $code], json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_semester_migration_preserves_legacy_slots_and_substitution_links(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        $path = 'database/migrations/2026_12_19_200000_scope_timetable_entries_to_academic_terms.php';
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--step' => 1, '--force' => true]));

        $school = DB::table('schools')->insertGetId(['name' => 'Semester fixture', 'slug' => 'semester-fixture']);
        $year = DB::table('academic_years')->insertGetId([
            'school_id' => $school, 'name' => '2026/27', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30',
        ]);
        $grade = DB::table('grades')->insertGetId(['school_id' => $school, 'name' => 'Test grade']);
        $section = DB::table('sections')->insertGetId(['grade_id' => $grade, 'academic_year_id' => $year, 'name' => 'A']);
        $subject = DB::table('subjects')->insertGetId(['school_id' => $school, 'name' => 'Test subject']);
        $slot = ['school_id' => $school, 'academic_year_id' => $year, 'section_id' => $section,
            'subject_id' => $subject, 'weekday' => 1, 'period_number' => 1];
        $legacy = DB::table('timetable_entries')->insertGetId($slot);
        DB::table('class_substitutions')->insert(['timetable_entry_id' => $legacy, 'class_date' => '2026-10-05']);

        $this->assertSame(0, Artisan::call('migrate', ['--path' => $path, '--force' => true]));
        $this->assertNull(DB::table('timetable_entries')->find($legacy)->academic_term_id);
        $this->assertSame($legacy, DB::table('class_substitutions')->value('timetable_entry_id'));
        $terms = [];
        foreach ([['2026-09-01', '2027-01-19'], ['2027-01-20', '2027-06-15']] as $i => [$starts, $ends]) {
            $terms[] = DB::table('academic_terms')->insertGetId([
                'academic_year_id' => $year, 'name' => 'Term '.($i + 1), 'position' => $i + 1,
                'starts_on' => $starts, 'ends_on' => $ends,
            ]);
        }
        foreach ($terms as $term) {
            DB::table('timetable_entries')->insert([...$slot, 'academic_term_id' => $term]);
        }
        foreach ([null, ...$terms] as $term) {
            try {
                DB::table('timetable_entries')->insert([...$slot, 'academic_term_id' => $term]);
                $this->fail('A repeated slot in the same scope was accepted.');
            } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
                $this->assertSame('23505', $exception->getCode());
            }
        }
        $this->assertSame(3, DB::table('timetable_entries')->count());
    }

    public function test_two_postgres_connections_serialize_jabalia_organization_writes(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-specific row locking test.');
        }

        // CI runs this only against its disposable migrated PostgreSQL database.
        Artisan::call('migrate:fresh', ['--force' => true]);
        $organizationId = DB::table('organizations')->insertGetId([
            'name' => 'Jabalia lock integration', 'slug' => 'jabalia-lock-test',
        ]);

        $config = config('database.connections.pgsql');
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s',
            $config['host'] ?? '127.0.0.1', $config['port'] ?? 5432, $config['database']);
        $second = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        DB::beginTransaction();
        try {
            // This is the row lock shared by timetable writes and teacher transfers.
            DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->first();

            $second->beginTransaction();
            try {
                $second->exec("SET LOCAL lock_timeout = '250ms'");
                try {
                    $statement = $second->prepare('SELECT id FROM organizations WHERE id = ? FOR UPDATE');
                    $statement->execute([$organizationId]);
                    $this->fail('A concurrent writer bypassed the organization row lock.');
                } catch (PDOException $exception) {
                    $this->assertSame('55P03', $exception->getCode(), 'Expected PostgreSQL lock_not_available.');
                }
            } finally {
                if ($second->inTransaction()) $second->rollBack();
            }
        } finally {
            DB::rollBack();
        }

        // After the first transaction releases the lock, a second writer proceeds.
        $second->beginTransaction();
        try {
            $statement = $second->prepare('SELECT id FROM organizations WHERE id = ? FOR UPDATE');
            $statement->execute([$organizationId]);
            $this->assertSame($organizationId, (int) $statement->fetchColumn());
        } finally {
            $second->rollBack();
        }
    }
    public function test_transfer_assignment_removal_is_visible_to_waiting_timetable_writer(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        $organizationId = DB::table('organizations')->insertGetId([
            'name' => 'Jabalia concurrency', 'slug' => 'jabalia',
        ]);
        $teacherId = DB::table('users')->insertGetId([
            'name' => 'Concurrency teacher', 'email' => 'jabalia-lock-teacher@example.org',
            'password' => 'unused', 'role' => 'teacher',
        ]);
        $schoolId = DB::table('schools')->insertGetId([
            'organization_id' => $organizationId, 'name' => 'Source school', 'slug' => 'source',
        ]);
        $yearId = DB::table('academic_years')->insertGetId([
            'school_id' => $schoolId, 'name' => '2026/27',
            'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30',
        ]);
        $gradeId = DB::table('grades')->insertGetId([
            'school_id' => $schoolId, 'name' => 'Grade 2',
        ]);
        $sectionId = DB::table('sections')->insertGetId([
            'grade_id' => $gradeId, 'academic_year_id' => $yearId, 'name' => 'A',
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'school_id' => $schoolId, 'name' => 'Arabic',
        ]);
        DB::table('teacher_assignments')->insert([
            'teacher_id' => $teacherId, 'section_id' => $sectionId, 'subject_id' => $subjectId,
        ]);

        $config = config('database.connections.pgsql');
        $second = new PDO(sprintf('pgsql:host=%s;port=%s;dbname=%s',
            $config['host'] ?? '127.0.0.1', $config['port'] ?? 5432, $config['database']),
            $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        // Transfer transaction owns the organization lock while removing the assignment.
        DB::beginTransaction();
        try {
            DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->first();
            DB::table('teacher_assignments')->where('teacher_id', $teacherId)->where('status', 'active')->update([
                'status' => 'ended', 'ends_on' => '2026-10-30', 'updated_at' => now(),
            ]);

            // The timetable writer cannot acquire the same lock while transfer is pending.
            $second->beginTransaction();
            try {
                $second->exec("SET LOCAL lock_timeout = '250ms'");
                try {
                    $lock = $second->prepare('SELECT id FROM organizations WHERE id = ? FOR UPDATE');
                    $lock->execute([$organizationId]);
                    $this->fail('Timetable writer bypassed transfer lock.');
                } catch (PDOException $exception) {
                    $this->assertSame('55P03', $exception->getCode());
                }
            } finally {
                if ($second->inTransaction()) $second->rollBack();
            }
            DB::commit();
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) DB::rollBack();
            throw $exception;
        }

        // Exercise the actual Laravel timetable controller against migrated PostgreSQL
        // after the transfer commits, not just a raw SQL existence check.
        DB::table('organization_user')->insert([
            'organization_id' => $organizationId, 'user_id' => $teacherId,
            'role' => 'teacher', 'is_active' => true,
        ]);
        $request = \Illuminate\Http\Request::create('/api/timetable', 'POST', [
            'academic_year_id' => $yearId, 'section_id' => $sectionId,
            'subject_id' => $subjectId, 'teacher_id' => $teacherId,
            'weekday' => 1, 'period_number' => 2,
        ]);
        $request->attributes->set('organization', (object) [
            'id' => $organizationId, 'slug' => 'jabalia',
        ]);
        $response = app(\App\Http\Controllers\InstitutionTimetableController::class)
            ->store($request, 'jabalia', $schoolId);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, DB::table('timetable_entries')->where('school_id', $schoolId)->count());

        // Once transfer commits, the waiting writer can lock but sees no assignment.
        $second->beginTransaction();
        try {
            $lock = $second->prepare('SELECT id FROM organizations WHERE id = ? FOR UPDATE');
            $lock->execute([$organizationId]);
            $assignment = $second->prepare(
                'SELECT COUNT(*) FROM teacher_assignments WHERE teacher_id = ? AND section_id = ? AND subject_id = ? AND status = ?'
            );
            $assignment->execute([$teacherId, $sectionId, $subjectId, 'active']);
            $this->assertSame(0, (int) $assignment->fetchColumn());
            $history = $second->prepare('SELECT COUNT(*) FROM teacher_assignments WHERE teacher_id = ? AND status = ?');
            $history->execute([$teacherId, 'ended']);
            $this->assertSame(1, (int) $history->fetchColumn());

            // The removed lifetime unique key must allow a new active assignment
            // to coexist with the retained ended row.
            $insert = $second->prepare(
                'INSERT INTO teacher_assignments (teacher_id, section_id, subject_id, status, starts_on) VALUES (?, ?, ?, ?, ?)'
            );
            $insert->execute([$teacherId, $sectionId, $subjectId, 'active', '2026-11-01']);
            $active = $second->prepare('SELECT COUNT(*) FROM teacher_assignments WHERE teacher_id = ? AND status = ?');
            $active->execute([$teacherId, 'active']);
            $this->assertSame(1, (int) $active->fetchColumn());
        } finally {
            $second->rollBack();
        }
    }


    public function test_timetable_settings_writer_cannot_bypass_school_lock(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        $organizationId = DB::table('organizations')->insertGetId([
            'name' => 'Jabalia settings concurrency', 'slug' => 'jabalia',
        ]);
        $schoolId = DB::table('schools')->insertGetId([
            'organization_id' => $organizationId, 'name' => 'Lock test school', 'slug' => 'lock-school',
        ]);

        $config = config('database.connections.pgsql');
        $second = new PDO(sprintf('pgsql:host=%s;port=%s;dbname=%s',
            $config['host'] ?? '127.0.0.1', $config['port'] ?? 5432, $config['database']),
            $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        // A timetable insertion locks the school before reading settings.
        // Settings updates must wait for that lock before validating existing lessons.
        DB::beginTransaction();
        try {
            DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->first();
            DB::table('schools')->where('id', $schoolId)->lockForUpdate()->first();

            $second->beginTransaction();
            try {
                $second->exec("SET LOCAL lock_timeout = '250ms'");
                try {
                    $lock = $second->prepare('SELECT id FROM schools WHERE id = ? FOR UPDATE');
                    $lock->execute([$schoolId]);
                    $this->fail('Settings update bypassed the timetable school lock.');
                } catch (PDOException $exception) {
                    $this->assertSame('55P03', $exception->getCode());
                }
            } finally {
                if ($second->inTransaction()) $second->rollBack();
            }
        } finally {
            DB::rollBack();
        }

        $second->beginTransaction();
        try {
            $lock = $second->prepare('SELECT id FROM schools WHERE id = ? FOR UPDATE');
            $lock->execute([$schoolId]);
            $this->assertSame($schoolId, (int) $lock->fetchColumn());
        } finally {
            $second->rollBack();
        }
    }

}
