<?php

namespace Tests\Feature;

use App\Support\AuthCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JabaliaHealthNoteTest extends TestCase
{
    private const SECRET = 'test-only-health-note-key-for-synthetic-records';

    private const PATH = '/api/institutions/jabalia/health-notes';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const MIGRATIONS = [
        '2026_10_08_140000_create_institution_academic_structure',
        '2026_11_08_090000_add_teacher_assignment_lifecycle',
        '2026_12_22_000000_create_jabalia_health_notes',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00', 'Asia/Hebron'));
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => true, 'jabalia.health_notes.enabled' => true,
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        Storage::fake('local');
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
        // 1 teacher, 3 and 4 directors of schools 10 and 20, 5 an institution member without an appointment, 6 a parent.
        foreach ([1 => 'teacher', 3 => 'institution', 4 => 'institution', 5 => 'institution', 6 => 'parent'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'role' => $role, 'name' => "Fixture user $id", 'email' => "user$id@example.test", 'verification_status' => 'verified']);
            DB::table('organization_user')->insert(['organization_id' => 1, 'user_id' => $id,
                'role' => $role === 'institution' ? 'owner' : $role]);
        }
        foreach ([10 => 1, 20 => 1] as $school => $org) {
            DB::table('schools')->insert(['id' => $school, 'organization_id' => $org, 'name' => "Fixture school $school"]);
            DB::table('academic_years')->insert(['id' => $school, 'school_id' => $school, 'name' => '2026/27',
                'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'is_current' => true]);
            DB::table('grades')->insert(['id' => $school, 'school_id' => $school, 'name' => "Grade $school"]);
            DB::table('sections')->insert(['id' => $school, 'grade_id' => $school, 'academic_year_id' => $school, 'name' => 'A']);
        }
        foreach ([10 => 10, 11 => 10, 20 => 20] as $child => $section) {
            DB::table('children')->insert(['id' => $child, 'organization_id' => 1, 'name' => "Synthetic student $child"]);
            DB::table('student_enrollments')->insert(['id' => $child, 'child_id' => $child, 'section_id' => $section,
                'status' => 'active', 'enrolled_on' => '2026-10-01']);
        }
        DB::table('school_management_assignments')->insert([
            ['school_id' => 10, 'user_id' => 3, 'role' => 'director', 'starts_at' => '2026-09-01 00:00:00'],
            ['school_id' => 20, 'user_id' => 4, 'role' => 'director', 'starts_at' => '2026-09-01 00:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('jabalia_health_note_attachments')->delete();
        DB::table('jabalia_health_notes')->delete();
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

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('scan.png', base64_decode(self::PNG));
    }

    private function pdf(string $extra = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('report.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog $extra >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }

    private function create(int $student, string $body): array
    {
        return $this->postJson(self::PATH, ['student_id' => $student, 'body' => $body])->assertCreated()->json();
    }

    public function test_feature_is_off_unless_enabled(): void
    {
        config(['jabalia.health_notes.enabled' => false]);
        $this->asUser(3)->getJson(self::PATH)->assertNotFound();
        $this->postJson(self::PATH, ['student_id' => 10, 'body' => 'Synthetic note'])->assertNotFound();
        $this->assertDatabaseCount('jabalia_health_notes', 0);
    }

    public function test_director_creates_edits_and_deletes_notes_with_a_content_free_ledger(): void
    {
        $this->asUser(3)->getJson(self::PATH)->assertOk()->assertJsonCount(2, 'students')
            ->assertJsonPath('students.0.notes_count', 0)->assertJsonPath('notes', null)
            ->assertJsonMissing(['name' => 'Synthetic student 20']);
        $body = 'Synthetic: uses an inhaler before sport.';
        $created = $this->create(10, $body);
        $this->assertSame(['note_id' => $created['note_id'], 'version' => 1], $created);

        $list = $this->getJson(self::PATH.'?student_id=10')->assertOk()->assertJsonCount(1, 'notes')
            ->assertJsonPath('notes.0.body', $body)->assertJsonPath('notes.0.needs_review', false)
            ->assertJsonPath('students.0.notes_count', 1);
        $this->assertStringContainsString('no-store', $list->headers->get('Cache-Control'));

        $note = $created['note_id'];
        $this->patchJson(self::PATH."/$note", ['body' => 'Synthetic: updated', 'version' => 1])->assertOk()->assertJsonPath('version', 2);
        $this->patchJson(self::PATH."/$note", ['body' => 'Synthetic: stale edit', 'version' => 1])->assertStatus(409);
        $this->deleteJson(self::PATH."/$note", ['version' => 1])->assertStatus(409);
        $this->deleteJson(self::PATH."/$note", ['version' => 2])->assertOk();
        $this->assertDatabaseCount('jabalia_health_notes', 0);

        $this->assertSame(['created', 'updated', 'deleted'], DB::table('jabalia_health_note_events')->orderBy('id')->pluck('action')->all());
        $ledger = json_encode(DB::table('jabalia_health_note_events')->get());
        $this->assertStringNotContainsString('Synthetic', $ledger);
        $this->assertStringNotContainsString('inhaler', $ledger);
    }

    public function test_only_the_appointed_director_of_the_students_school_has_access(): void
    {
        $note = $this->asUser(3)->create(10, 'Synthetic note for school 10')['note_id'];

        $this->asUser(4)->getJson(self::PATH.'?student_id=10')->assertNotFound();
        $this->postJson(self::PATH, ['student_id' => 10, 'body' => 'Synthetic cross-school'])->assertNotFound();
        $this->patchJson(self::PATH."/$note", ['body' => 'Synthetic cross-school', 'version' => 1])->assertNotFound();
        $this->deleteJson(self::PATH."/$note", ['version' => 1])->assertNotFound();
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(1, 'students')->assertJsonMissing(['name' => 'Synthetic student 10']);

        $this->asUser(1)->getJson(self::PATH)->assertForbidden();
        $this->postJson(self::PATH, ['student_id' => 10, 'body' => 'Synthetic teacher'])->assertForbidden();
        $this->asUser(5)->getJson(self::PATH)->assertNotFound();
        $this->asUser(6)->getJson(self::PATH)->assertUnauthorized();
        $this->asUser(3)->getJson('/api/institutions/other/health-notes')->assertForbidden();
        $this->postJson(self::PATH, ['student_id' => 10, 'body' => 'Synthetic', 'school_id' => 20])->assertUnprocessable();
        $this->postJson(self::PATH, ['student_id' => 10, 'body' => str_repeat('x', 2001)])->assertUnprocessable();

        DB::table('school_management_assignments')->where('user_id', 3)->update(['ends_at' => now()]);
        $this->asUser(3)->getJson(self::PATH.'?student_id=10')->assertNotFound();
        $this->assertDatabaseCount('jabalia_health_notes', 1);
    }

    public function test_attachments_accept_only_inert_pdf_and_images_and_download_privately(): void
    {
        $note = $this->asUser(3)->create(10, 'Synthetic note with files')['note_id'];
        $url = self::PATH."/$note/attachments";

        $png = $this->post($url, ['file' => $this->png()], ['Accept' => 'application/json'])->assertCreated()->json('attachment_id');
        $this->post($url, ['file' => $this->pdf()], ['Accept' => 'application/json'])->assertCreated();
        $this->post($url, ['file' => $this->pdf('/OpenAction << /S /JavaScript /JS (app.alert(1)) >>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('fake.pdf', 'not really a pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('broken.png', "\x89PNG\r\n\x1A\nbroken")], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertCount(2, Storage::disk('local')->allFiles('jabalia-health-notes'));

        $download = $this->get("$url/$png")->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString("health-note-$note-$png.png", $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', $download->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
        $this->asUser(4)->get("$url/$png")->assertNotFound();

        foreach (range(1, 3) as $i) {
            $this->asUser(3)->post($url, ['file' => $this->png()], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->post($url, ['file' => $this->png()], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertCount(5, Storage::disk('local')->allFiles('jabalia-health-notes'));

        $this->deleteJson("$url/$png")->assertOk();
        $this->assertCount(4, Storage::disk('local')->allFiles('jabalia-health-notes'));
        $this->deleteJson(self::PATH."/$note", ['version' => 1])->assertOk();
        $this->assertCount(0, Storage::disk('local')->allFiles('jabalia-health-notes'));
        $this->assertDatabaseCount('jabalia_health_note_attachments', 0);
        $this->assertSame(1, DB::table('jabalia_health_note_events')->where('action', 'attachment_downloaded')->count());
    }

    public function test_restored_notes_stay_locked_until_reconciled_against_later_edits_and_deletions(): void
    {
        $this->asUser(3);
        $deleted = $this->create(10, 'Synthetic note deleted after the backup')['note_id'];
        $edited = $this->create(10, 'Synthetic note edited after the backup')['note_id'];
        $kept = $this->create(11, 'Synthetic note unchanged since the backup')['note_id'];
        $this->post(self::PATH."/$deleted/attachments", ['file' => $this->png()], ['Accept' => 'application/json'])->assertCreated();
        $this->post(self::PATH."/$kept/attachments", ['file' => $this->png()], ['Accept' => 'application/json'])->assertCreated();

        // Simulated health backup: note rows, attachment rows and files.
        $notes = DB::table('jabalia_health_notes')->get()->map(fn ($row) => (array) $row)->all();
        $files = DB::table('jabalia_health_note_attachments')->get()->map(fn ($row) => (array) $row)->all();
        $bytes = collect($files)->mapWithKeys(fn ($row) => [$row['storage_path'] => Storage::disk('local')->get($row['storage_path'])]);

        $this->deleteJson(self::PATH."/$deleted", ['version' => 1])->assertOk();
        $this->patchJson(self::PATH."/$edited", ['body' => 'Synthetic later edit', 'version' => 1])->assertOk();
        $this->create(11, 'Synthetic note written after the backup');

        // Simulated restore: the backup's rows and files return and the dump locks the notes.
        DB::table('jabalia_health_note_attachments')->delete();
        DB::table('jabalia_health_notes')->delete();
        DB::table('jabalia_health_notes')->insert($notes);
        DB::table('jabalia_health_note_attachments')->insert($files);
        foreach ($bytes as $path => $content) {
            Storage::disk('local')->put($path, $content);
        }
        Storage::disk('local')->put('jabalia-health-notes/orphan.png', base64_decode(self::PNG));
        DB::table('jabalia_health_note_guard')->update(['locked' => true, 'locked_reason' => 'restored_backup', 'locked_at' => now()]);

        $this->getJson(self::PATH)->assertStatus(423);
        $this->postJson(self::PATH, ['student_id' => 10, 'body' => 'Synthetic while locked'])->assertStatus(423);
        $this->patchJson(self::PATH."/$kept", ['body' => 'Synthetic while locked', 'version' => 1])->assertStatus(423);

        $this->artisan('jabalia:health-notes:reconcile --status')->assertSuccessful();
        $this->assertTrue((bool) DB::table('jabalia_health_note_guard')->value('locked'));
        $this->artisan('jabalia:health-notes:reconcile')->assertSuccessful()
            ->expectsOutputToContain('Reconciled');

        $this->assertDatabaseMissing('jabalia_health_notes', ['id' => $deleted]);
        $this->assertTrue((bool) DB::table('jabalia_health_notes')->where('id', $edited)->value('needs_review'));
        $this->assertFalse((bool) DB::table('jabalia_health_notes')->where('id', $kept)->value('needs_review'));
        $this->assertSame([$kept], DB::table('jabalia_health_note_attachments')->pluck('note_id')->all());
        $this->assertCount(1, Storage::disk('local')->allFiles('jabalia-health-notes'));
        $this->assertFalse((bool) DB::table('jabalia_health_note_guard')->value('locked'));

        $this->getJson(self::PATH.'?student_id=10')->assertOk()->assertJsonCount(1, 'notes')
            ->assertJsonPath('notes.0.needs_review', true);
        $this->patchJson(self::PATH."/$edited", ['body' => 'Synthetic reviewed text', 'version' => 1])->assertOk();
        $this->assertFalse((bool) DB::table('jabalia_health_notes')->where('id', $edited)->value('needs_review'));
    }
}
