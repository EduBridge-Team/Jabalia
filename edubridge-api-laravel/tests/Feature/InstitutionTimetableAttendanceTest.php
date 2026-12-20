<?php

namespace Tests\Feature;

use App\Http\Controllers\InstitutionAttendanceController;
use App\Http\Controllers\InstitutionTimetableController;
use App\Http\Controllers\InstitutionSubstitutionController;
use App\Support\JabaliaTimetableVersion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InstitutionTimetableAttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-20 12:00:00', 'Asia/Hebron'));

        Schema::create('organizations', function (Blueprint $t) { $t->id(); $t->string('slug'); $t->boolean('is_active')->default(true); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('organization_user', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id'); $t->string('role'); $t->boolean('is_active')->default(true); });
        Schema::create('institution_internal_identities', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id');
            $t->string('username'); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('schools', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->string('name'); });
        Schema::create('academic_years', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('school_id'); $t->string('name'); $t->boolean('is_current')->default(true); $t->date('ends_on')->nullable(); });
        Schema::create('grades', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('school_id'); $t->string('name'); });
        Schema::create('sections', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('grade_id'); $t->unsignedBigInteger('academic_year_id'); $t->string('name'); });
        Schema::create('subjects', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('school_id'); $t->string('name'); });
        Schema::create('children', function (Blueprint $t) { $t->id(); $t->string('name'); $t->unsignedBigInteger('organization_id'); });
        Schema::create('student_enrollments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('child_id'); $t->unsignedBigInteger('section_id'); $t->string('status')->default('active'); });
        Schema::create('child_parent', function (Blueprint $t) { $t->unsignedBigInteger('child_id'); $t->unsignedBigInteger('parent_id'); });
        Schema::create('notifications', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('title')->nullable(); $t->string('message'); $t->string('type')->nullable(); $t->boolean('is_read')->default(false); $t->timestamp('created_at')->nullable(); });
        Schema::create('attendance_sessions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('section_id'); $t->unsignedBigInteger('subject_id')->nullable(); $t->unsignedBigInteger('teacher_id')->nullable(); $t->date('attendance_date'); $t->unsignedTinyInteger('period_number')->nullable(); $t->string('status')->default('open'); $t->text('notes')->nullable(); $t->timestamps(); });
        Schema::create('attendance_records', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('attendance_session_id'); $t->unsignedBigInteger('child_id'); $t->string('status'); $t->text('note')->nullable(); $t->unsignedBigInteger('marked_by')->nullable(); $t->timestamp('marked_at')->nullable(); $t->timestamps(); });
        Schema::create('jabalia_attendance_change_events', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('attendance_session_id'); $t->unsignedBigInteger('child_id');
            $t->string('previous_status')->nullable(); $t->string('new_status');
            $t->unsignedBigInteger('actor_id')->nullable(); $t->timestamp('created_at');
        });
        Schema::create('jabalia_school_closure_days', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('school_id'); $t->date('closed_on');
            $t->string('reason'); $t->timestamps();
        });
        Schema::create('teacher_assignments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('section_id'); $t->unsignedBigInteger('subject_id'); $t->unsignedBigInteger('teacher_id'); $t->string('status')->default('active'); $t->date('starts_on')->nullable(); $t->date('ends_on')->nullable(); });
        Schema::create('academic_terms', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('academic_year_id'); $t->date('starts_on'); $t->date('ends_on');
        });
        Schema::create('timetable_entries', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('academic_term_id')->nullable(); $t->unsignedBigInteger('school_id'); $t->unsignedBigInteger('academic_year_id'); $t->unsignedBigInteger('section_id'); $t->unsignedBigInteger('subject_id'); $t->unsignedBigInteger('teacher_id')->nullable(); $t->unsignedTinyInteger('weekday'); $t->unsignedTinyInteger('period_number'); $t->time('starts_at')->nullable(); $t->time('ends_at')->nullable(); $t->string('room')->nullable(); $t->timestamps(); });
        Schema::create('teacher_absences', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('school_id'); $t->unsignedBigInteger('teacher_id');
            $t->date('absence_date'); $t->text('reason')->nullable(); $t->string('status');
            $t->unsignedBigInteger('reported_by')->nullable(); $t->timestamps();
        });
        Schema::create('class_substitutions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('timetable_entry_id'); $t->date('class_date');
            $t->unsignedBigInteger('original_teacher_id')->nullable();
            $t->unsignedBigInteger('substitute_teacher_id'); $t->string('status');
            $t->text('notes')->nullable(); $t->unsignedBigInteger('assigned_by')->nullable(); $t->timestamps();
        });
        Schema::create('jabalia_school_timetable_settings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('school_id')->unique();
            $t->json('weekdays'); $t->json('periods'); $t->timestamps();
        });

        DB::table('organizations')->insert(['id' => 1, 'slug' => 'jabalia', 'is_active' => true]);
        DB::table('users')->insert([['id' => 10, 'name' => 'Teacher'], ['id' => 20, 'name' => 'Parent'], ['id' => 30, 'name' => 'Admin']]);
        DB::table('organization_user')->insert(['organization_id' => 1, 'user_id' => 10, 'role' => 'teacher', 'is_active' => true]);
        DB::table('schools')->insert(['id' => 1, 'organization_id' => 1, 'name' => 'School']);
        DB::table('academic_years')->insert(['id' => 1, 'school_id' => 1, 'name' => '2026/2027']);
        DB::table('grades')->insert(['id' => 1, 'school_id' => 1, 'name' => 'Grade 4']);
        DB::table('sections')->insert([['id' => 1, 'grade_id' => 1, 'academic_year_id' => 1, 'name' => 'A'], ['id' => 2, 'grade_id' => 1, 'academic_year_id' => 1, 'name' => 'B']]);
        DB::table('subjects')->insert(['id' => 1, 'school_id' => 1, 'name' => 'Science']);
        DB::table('teacher_assignments')->insert([['section_id'=>1, 'subject_id'=>1, 'teacher_id'=>10], ['section_id'=>2, 'subject_id'=>1, 'teacher_id'=>10]]);
        DB::table('children')->insert(['id' => 1, 'name' => 'Student', 'organization_id' => 1]);
        DB::table('student_enrollments')->insert(['child_id' => 1, 'section_id' => 1, 'status' => 'active']);
        DB::table('child_parent')->insert(['child_id' => 1, 'parent_id' => 20]);
    }

    protected function tearDown(): void
    {
        foreach (['jabalia_teaching_submissions','jabalia_section_subject_quotas','jabalia_timetable_overlap_events','school_management_assignments','class_substitutions','teacher_absences','jabalia_school_timetable_settings','jabalia_attendance_change_events','jabalia_school_closure_days','teacher_assignments','timetable_entries','academic_terms','attendance_records','attendance_sessions','notifications','child_parent','student_enrollments','children','subjects','sections','grades','academic_years','schools','institution_internal_identities','organization_user','users','organizations'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_teacher_conflict_is_rejected(): void
    {
        $controller = app(InstitutionTimetableController::class);
        $first = $controller->store($this->tenantRequest(['academic_year_id'=>1,'section_id'=>1,'subject_id'=>1,'teacher_id'=>10,'weekday'=>1,'period_number'=>2]), 'jabalia', 1);
        $this->assertSame(201, $first->getStatusCode());

        $second = $controller->store($this->tenantRequest(['academic_year_id'=>1,'section_id'=>2,'subject_id'=>1,'teacher_id'=>10,'weekday'=>1,'period_number'=>2]), 'jabalia', 1);
        $this->assertSame(409, $second->getStatusCode());
    }

    public function test_director_confirms_one_exact_teacher_overlap_and_both_lessons_are_marked(): void
    {
        $this->enableTeacherOverlap();
        $this->assertSame(201, $this->saveTermLesson(1)->status());
        $warning = $this->saveTermLesson(2);
        $this->assertSame(409, $warning->status());
        $detail = $warning->getData(true);
        $this->assertSame('teacher_overlap_confirmation_required', $detail['code']);
        $this->assertSame('Teacher', $detail['overlap']['teacher_name']);
        $this->assertSame('A', $detail['overlap']['existing']['section_name']);
        $this->assertSame('B', $detail['overlap']['requested']['section_name']);
        $this->assertSame('09:50', $detail['overlap']['starts_at']);
        $this->assertSame(1, DB::table('timetable_entries')->count());
        $this->assertSame(0, DB::table('jabalia_timetable_overlap_events')->count());
        $competingTicket = $this->saveTermLesson(4)->getData(true)['confirmation'];

        $accepted = $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $detail['confirmation']]);
        $this->assertSame(201, $accepted->status());
        $this->assertTrue($accepted->getData(true)['timetable_entry']['intentional_teacher_overlap']);
        $this->assertDatabaseHas('jabalia_timetable_overlap_events', [
            'actor_id' => 30, 'school_id' => 1, 'academic_term_id' => 11, 'teacher_id' => 10,
            'existing_entry_id' => $detail['conflict_entry_id'],
            'created_entry_id' => $accepted->getData(true)['timetable_entry']['id'],
        ]);

        $controller = app(InstitutionTimetableController::class);
        $request = $this->directorOverlapRequest([]);
        $request->query->set('include_history', '1');
        $this->assertSame([true, true], array_column($controller->index($request, 'jabalia', 1)->getData(true)['timetable'], 'intentional_teacher_overlap'));
        $this->assertSame(409, $this->saveTermLesson(4)->status());
        $this->assertArrayNotHasKey('confirmation', $this->saveTermLesson(4)->getData(true));
        $this->assertSame(409, $this->saveTermLesson(4, ['teacher_overlap_confirmation' => $competingTicket])->status());
        $this->assertSame(409, $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $detail['confirmation']])->status());
        $this->assertSame(2, DB::table('timetable_entries')->count());

        $controller->destroy($request, 'jabalia', 1, $accepted->getData(true)['timetable_entry']['id']);
        $this->assertArrayNotHasKey('intentional_teacher_overlap', $controller->index($request, 'jabalia', 1)->getData(true)['timetable'][0]);
        $this->assertSame('teacher_overlap_confirmation_stale', $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $detail['confirmation']])->getData(true)['code']);
        $this->assertSame(1, DB::table('jabalia_timetable_overlap_events')->count());
    }

    public function test_teacher_overlap_confirmation_fails_closed_if_director_request_or_conflict_changes(): void
    {
        $this->enableTeacherOverlap();
        $this->assertSame(201, $this->saveTermLesson(1)->status());
        $token = $this->saveTermLesson(2)->getData(true)['confirmation'];
        $this->assertSame(409, $this->saveTermLesson(2, ['teacher_overlap_confirmation' => 'invalid'])->status());
        $this->assertSame(409, $this->saveTermLesson(4, ['teacher_overlap_confirmation' => $token])->status());
        $this->assertSame(409, $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $token, 'period_number' => 4])->status());
        $this->assertSame(409, $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $token, 'room' => 'A new room'])->status());
        $this->grantOverlapDirector(20);
        $this->assertSame(409, $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $token], 20)->status());

        DB::table('school_management_assignments')->where('user_id', 30)->update(['ends_at' => now()]);
        $revoked = $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $token]);
        $this->assertSame(409, $revoked->status());
        $this->assertArrayNotHasKey('confirmation', $revoked->getData(true));
        $this->assertArrayNotHasKey('confirmation', $this->saveTermLesson(2)->getData(true));
        $this->assertSame(1, DB::table('timetable_entries')->count());
        $this->assertSame(0, DB::table('jabalia_timetable_overlap_events')->count());

        $replacement = $this->saveTermLesson(2, [], 20)->getData(true)['confirmation'];
        DB::table('timetable_entries')->delete();
        $this->assertSame('teacher_overlap_confirmation_stale', $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $replacement], 20)->getData(true)['code']);
        $this->assertSame(0, DB::table('timetable_entries')->count());
    }

    public function test_teacher_overlap_does_not_relax_room_partial_or_assignment_checks(): void
    {
        $this->enableTeacherOverlap();
        $this->assertSame(201, $this->saveTermLesson(1, ['room' => 'A-01'])->status());
        foreach ([
            $this->saveTermLesson(1),
            $this->saveTermLesson(2, ['room' => 'A-01']),
        ] as $blocked) {
            $this->assertSame(409, $blocked->status());
            $this->assertArrayNotHasKey('confirmation', $blocked->getData(true));
        }
        $token = $this->saveTermLesson(2)->getData(true)['confirmation'];
        $this->travel(6)->minutes();
        $this->assertSame('teacher_overlap_confirmation_stale', $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $token])->getData(true)['code']);
        $this->travelBack();

        DB::table('timetable_entries')->update(['starts_at' => '09:55:00']);
        $blocked = $this->saveTermLesson(2);
        $this->assertSame(409, $blocked->status());
        $this->assertArrayNotHasKey('confirmation', $blocked->getData(true));
        DB::table('teacher_assignments')->where('section_id', 2)->update(['status' => 'ended']);
        $this->assertSame(422, $this->saveTermLesson(2)->status());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_teacher_overlap_cannot_waive_a_simultaneous_cross_school_conflict(): void
    {
        $this->enableTeacherOverlap();
        $this->addSecondJabaliaSchoolWithTeacher();
        $this->assertSame(201, $this->saveTermLesson(1)->status());
        $token = $this->saveTermLesson(2)->getData(true)['confirmation'];
        $other = (array) DB::table('timetable_entries')->first();
        unset($other['id']);
        DB::table('timetable_entries')->insert(array_replace($other, [
            'school_id' => 2, 'academic_year_id' => 2, 'academic_term_id' => null,
            'section_id' => 3, 'subject_id' => 2,
        ]));

        $blocked = $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $token]);
        $this->assertSame(409, $blocked->status());
        $this->assertArrayNotHasKey('confirmation', $blocked->getData(true));
        $this->assertArrayNotHasKey('confirmation', $this->saveTermLesson(2)->getData(true));
        $this->assertSame(0, DB::table('jabalia_timetable_overlap_events')->count());
    }

    public function test_teacher_overlap_confirmation_works_through_the_authenticated_director_route(): void
    {
        $this->enableTeacherOverlap();
        $secret = 'local-test-only-overlap-signing-key-32-plus-bytes';
        config(['services.jwt.secret' => $secret, 'jabalia.restrict_login' => true]);
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('teacher');
            $t->string('verification_status')->default('verified');
        });
        DB::table('users')->where('id', 30)->update(['role' => 'institution']);
        $url = '/api/institutions/jabalia/schools/1/timetable';
        $lesson = ['academic_year_id' => 1, 'academic_term_id' => 11, 'section_id' => 1,
            'subject_id' => 1, 'teacher_id' => 10, 'weekday' => 7, 'period_number' => 3];

        $this->postJson($url, $lesson)->assertUnauthorized();
        $this->withToken(\App\Support\AuthCredentials::issue(DB::table('users')->find(10), $secret))
            ->postJson($url, $lesson)->assertForbidden();
        $item = $this->withToken(\App\Support\AuthCredentials::issue(DB::table('users')->find(30), $secret))
            ->postJson($url, $lesson)->assertCreated()->json('timetable_entry.id');
        $version = $this->getJson($url.'?include_history=1')->assertOk()->json('timetable.0.edit_version');
        $patch = ['subject_id' => 1, 'teacher_id' => 10, 'weekday' => 7, 'period_number' => 3,
            'room' => 'Synthetic room', 'edit_version' => $version];
        $this->patchJson($url.'/'.$item, [...$patch, 'section_id' => 2])->assertUnprocessable();
        $this->patchJson($url.'/'.$item, $patch)->assertOk()->assertJsonPath('timetable_entry.id', $item);
        $lesson['section_id'] = 2;
        $warning = $this->postJson($url, $lesson)->assertConflict()
            ->assertJsonPath('code', 'teacher_overlap_confirmation_required');
        $this->postJson($url, [...$lesson, 'teacher_overlap_confirmation' => $warning->json('confirmation')])
            ->assertCreated()->assertJsonPath('timetable_entry.intentional_teacher_overlap', true);
    }

    public function test_appointed_director_updates_same_lesson_and_rejects_stale_state_even_in_same_second(): void
    {
        $entry = $this->editFixture();
        Schema::create('jabalia_section_subject_quotas', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('section_id'); $t->unsignedBigInteger('subject_id'); $t->integer('weekly_periods');
        });
        DB::table('jabalia_section_subject_quotas')->insert(['section_id' => 1, 'subject_id' => 1, 'weekly_periods' => 1]);
        $index = $this->directorOverlapRequest([]);
        $index->attributes->set('organization', DB::table('organizations')->find(1));
        $index->query->set('include_history', '1');
        $listed = app(InstitutionTimetableController::class)->index($index, 'jabalia', 1)->getData(true)['timetable'][0];
        $this->assertSame(JabaliaTimetableVersion::of($entry), $listed['edit_version']);
        $index->attributes->set('jwt_user', (object) ['id' => 20, 'role' => 'institution']);
        $this->assertArrayNotHasKey('edit_version', app(InstitutionTimetableController::class)->index($index, 'jabalia', 1)->getData(true)['timetable'][0]);

        $edit = $this->editLesson($entry, ['period_number' => 2, 'room' => 'Room 2']);
        $this->assertSame(200, $edit->status());
        $stored = DB::table('timetable_entries')->find($entry->id);
        $this->assertSame(1, DB::table('timetable_entries')->count());
        $this->assertSame($entry->id, $stored->id);
        $this->assertSame($entry->academic_term_id, $stored->academic_term_id);
        $this->assertSame($entry->section_id, $stored->section_id);
        $this->assertSame($entry->created_at, $stored->created_at);
        $this->assertSame($entry->updated_at, $stored->updated_at);
        $this->assertSame('09:10', substr($stored->starts_at, 0, 5));
        $this->assertSame(2, (int) $stored->period_number);
        $this->assertSame('timetable_edit_stale', $this->editLesson($entry, ['room' => 'Old edit'])->getData(true)['code']);
        $this->assertSame('Room 2', DB::table('timetable_entries')->find($entry->id)->room);
    }

    public function test_edit_refuses_unauthorized_archived_and_legacy_lessons(): void
    {
        $entry = $this->editFixture();
        $this->assertSame(403, $this->editLesson($entry, ['room' => 'No'], 20)->status());
        $this->assertSame(404, $this->editLesson($entry, [], 30, 'other')->status());
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-20 12:00:00', 'Asia/Hebron'));
        $this->assertSame(409, $this->editLesson($entry, ['room' => 'No'])->status());
        DB::table('timetable_entries')->where('id', $entry->id)->update(['academic_term_id' => null]);
        $legacy = DB::table('timetable_entries')->find($entry->id);
        $this->assertSame(409, $this->editLesson($legacy, ['room' => 'No'])->status());
        $this->assertNull(DB::table('timetable_entries')->find($entry->id)->room);
    }

    public function test_edit_refuses_substitutions_and_submitted_prep_without_breaking_links(): void
    {
        $entry = $this->editFixture();
        DB::table('class_substitutions')->insert([
            'timetable_entry_id' => $entry->id, 'substitute_teacher_id' => 20,
            'class_date' => '2026-12-20', 'status' => 'assigned', 'notes' => 'fixture',
        ]);
        $this->assertSame('timetable_edit_linked', $this->editLesson($entry, ['room' => 'Other'])->getData(true)['code']);
        $this->assertDatabaseHas('class_substitutions', ['timetable_entry_id' => $entry->id, 'notes' => 'fixture']);
        DB::table('class_substitutions')->delete();
        DB::table('jabalia_teaching_submissions')->insert([
            'timetable_entry_id' => $entry->id, 'organization_id' => 1, 'school_id' => 1,
            'teacher_id' => 10, 'section_id' => 1, 'subject_id' => 1, 'kind' => 'lesson_prep',
            'title' => 'Synthetic linked prep', 'content' => 'Keep',
        ]);
        $this->assertSame('timetable_edit_linked', $this->editLesson($entry, ['room' => 'Other'])->getData(true)['code']);
        $this->assertDatabaseHas('jabalia_teaching_submissions', ['timetable_entry_id' => $entry->id, 'content' => 'Keep']);
        $this->assertNull(DB::table('timetable_entries')->find($entry->id)->room);
    }

    public function test_edit_keeps_assignment_conflicts_slot_rules_and_confirmed_pairs(): void
    {
        $entry = $this->editFixture();
        $other = $this->saveTermLesson(2, ['weekday' => 1, 'room' => 'Room 1', 'teacher_id' => null]);
        $this->assertSame(201, $other->status());
        $this->assertSame(409, $this->editLesson($entry, ['weekday' => 1, 'room' => 'Room 1'])->status());
        $this->assertSame(422, $this->editLesson($entry, ['weekday' => 5])->status());
        $this->assertSame(422, $this->editLesson($entry, ['period_number' => 6])->status());
        DB::table('subjects')->insert(['id' => 2, 'school_id' => 1, 'name' => 'Synthetic second subject']);
        $this->assertSame(422, $this->editLesson($entry, ['subject_id' => 2])->status());
        $warning = $this->saveTermLesson(2)->getData(true)['confirmation'];
        $this->assertSame(201, $this->saveTermLesson(2, ['teacher_overlap_confirmation' => $warning])->status());
        $this->assertSame(409, $this->editLesson($entry, ['period_number' => 2])->status());
        $this->assertSame(3, DB::table('timetable_entries')->count());
        $this->assertSame(1, DB::table('jabalia_timetable_overlap_events')->count());
    }

    private function editFixture(): object
    {
        $this->enableTeacherOverlap();
        $created = $this->saveTermLesson(1);
        $this->assertSame(201, $created->status());
        return DB::table('timetable_entries')->find($created->getData(true)['timetable_entry']['id']);
    }

    private function editLesson(object $entry, array $changes, int $actor = 30, string $slug = 'jabalia'): \Illuminate\Http\JsonResponse
    {
        $request = $this->directorOverlapRequest(array_replace([
            'subject_id' => $entry->subject_id, 'teacher_id' => $entry->teacher_id,
            'weekday' => $entry->weekday, 'period_number' => $entry->period_number,
            'room' => $entry->room, 'edit_version' => JabaliaTimetableVersion::of($entry),
        ], $changes), $actor);
        return app(InstitutionTimetableController::class)->update($request, $slug, 1, $entry->id);
    }

    private function enableTeacherOverlap(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Schema::table('schools', fn (Blueprint $t) => $t->boolean('is_active')->default(true));
        Schema::create('school_management_assignments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('school_id'); $t->unsignedBigInteger('user_id');
            $t->string('role'); $t->timestamp('starts_at'); $t->timestamp('ends_at')->nullable();
        });
        (require database_path('migrations/2026_12_20_000000_create_jabalia_timetable_overlap_events.php'))->up();
        (require database_path('migrations/2026_12_19_210000_create_jabalia_teaching_submissions.php'))->up();
        $this->addTimetableTerms();
        DB::table('sections')->insert(['id' => 4, 'grade_id' => 1, 'academic_year_id' => 1, 'name' => 'C']);
        DB::table('teacher_assignments')->insert(['section_id' => 4, 'subject_id' => 1, 'teacher_id' => 10]);
        $this->grantOverlapDirector(30);
    }

    private function grantOverlapDirector(int $actor): void
    {
        DB::table('organization_user')->insert(['organization_id' => 1, 'user_id' => $actor, 'role' => 'owner', 'is_active' => true]);
        DB::table('school_management_assignments')->insert([
            'school_id' => 1, 'user_id' => $actor, 'role' => 'director', 'starts_at' => now()->subDay(),
        ]);
    }

    private function directorOverlapRequest(array $payload, int $actor = 30): Request
    {
        $request = $this->tenantRequest($payload);
        $request->attributes->set('jwt_user', (object) ['id' => $actor, 'role' => 'institution']);

        return $request;
    }

    private function saveTermLesson(int $section, array $extra = [], int $actor = 30): \Illuminate\Http\JsonResponse
    {
        return app(InstitutionTimetableController::class)->store($this->directorOverlapRequest(array_replace([
            'academic_year_id' => 1, 'academic_term_id' => 11, 'section_id' => $section,
            'subject_id' => 1, 'teacher_id' => 10, 'weekday' => 7, 'period_number' => 3,
        ], $extra), $actor), 'jabalia', 1);
    }

    public function test_teacher_assignment_is_checked_after_organization_lock(): void
    {
        // Emulate the state after a completed transfer ended the assignment.
        // The timetable writer must reject it rather than create a stale lesson.
        DB::table('teacher_assignments')->where('teacher_id', 10)->update(['status' => 'ended', 'ends_on' => '2026-10-30']);

        $response = app(InstitutionTimetableController::class)->store(
            $this->tenantRequest([
                'academic_year_id'=>1, 'section_id'=>1, 'subject_id'=>1,
                'teacher_id'=>10, 'weekday'=>1, 'period_number'=>2,
            ]), 'jabalia', 1
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, DB::table('timetable_entries')->count());
    }

    public function test_teacher_without_matching_assignment_cannot_be_scheduled(): void
    {
        DB::table('teacher_assignments')->where('section_id', 2)->update(['status' => 'ended', 'ends_on' => '2026-10-30']);
        $response = app(InstitutionTimetableController::class)->store(
            $this->tenantRequest(['academic_year_id'=>1,'section_id'=>2,'subject_id'=>1,
                'teacher_id'=>10,'weekday'=>1,'period_number'=>2]), 'jabalia', 1);
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, DB::table('timetable_entries')->count());
    }

    public function test_jabalia_notifies_only_on_fourth_consecutive_school_day(): void
    {
        $controller = app(InstitutionAttendanceController::class);
        foreach (['2026-10-04','2026-10-05','2026-10-06','2026-10-07'] as $index => $date) {
            $sessionId = DB::table('attendance_sessions')->insertGetId([
                'section_id'=>1,'attendance_date'=>$date,'period_number'=>null,'status'=>'open',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('attendance_records')->insert([
                'attendance_session_id'=>$sessionId,'child_id'=>1,'status'=>'present',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $request = $this->tenantRequest(['records'=>[['child_id'=>1,'status'=>'absent']]]);
            $this->assertSame(200, $controller->mark($request,'jabalia',1,$sessionId)->getStatusCode());
            $this->assertSame($index === 3 ? 1 : 0, DB::table('notifications')
                ->where('type','school_attendance_consecutive')->count());
            $this->assertSame(0, DB::table('notifications')->where('type','school_attendance')->count());
        }
        $lastSession = DB::table('attendance_sessions')->where('attendance_date','2026-10-07')->value('id');
        $this->assertSame(200, $controller->mark($this->tenantRequest([
            'records'=>[['child_id'=>1,'status'=>'absent']],
        ]),'jabalia',1,$lastSession)->getStatusCode());
        $this->assertSame(1, DB::table('notifications')->where('type','school_attendance_consecutive')->count());
    }

    public function test_recorded_school_closure_does_not_break_four_open_day_absence_streak(): void
    {
        // The association's Tuesday closure is configured, not inferred.
        DB::table('jabalia_school_closure_days')->insert([
            'organization_id' => 1, 'school_id' => 1,
            'closed_on' => '2026-10-06', 'reason' => 'Confirmed closure',
        ]);
        $controller = app(InstitutionAttendanceController::class);
        foreach (['2026-10-04', '2026-10-05', '2026-10-07', '2026-10-08'] as $index => $date) {
            $sessionId = DB::table('attendance_sessions')->insertGetId([
                'section_id' => 1, 'attendance_date' => $date,
                'period_number' => null, 'status' => 'open',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('attendance_records')->insert([
                'attendance_session_id' => $sessionId, 'child_id' => 1,
                'status' => 'present', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->assertSame(200, $controller->mark($this->tenantRequest([
                'records' => [['child_id' => 1, 'status' => 'absent']],
            ]), 'jabalia', 1, $sessionId)->status());
            $this->assertSame($index === 3 ? 1 : 0,
                DB::table('notifications')->where('type', 'school_attendance_consecutive')->count());
        }
    }

    public function test_closed_day_rejects_attendance_session_without_adding_child_records(): void
    {
        DB::table('jabalia_school_closure_days')->insert([
            'organization_id' => 1, 'school_id' => 1,
            'closed_on' => '2026-11-12', 'reason' => 'Approved closure',
        ]);
        $response = app(InstitutionAttendanceController::class)->store(
            $this->tenantRequest([
                'section_id' => 1, 'attendance_date' => '2026-11-12',
            ]), 'jabalia', 1
        );
        $this->assertSame(409, $response->status());
        $this->assertSame(0, DB::table('attendance_sessions')->count());
        $this->assertSame(0, DB::table('attendance_records')->count());
    }

    public function test_missing_daily_roll_breaks_absence_streak(): void
    {
        $controller = app(InstitutionAttendanceController::class);
        foreach (['2026-10-04','2026-10-05','2026-10-07','2026-10-08'] as $date) {
            $sessionId = DB::table('attendance_sessions')->insertGetId([
                'section_id'=>1,'attendance_date'=>$date,'period_number'=>null,'status'=>'open',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('attendance_records')->insert([
                'attendance_session_id'=>$sessionId,'child_id'=>1,'status'=>'present',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $this->assertSame(200, $controller->mark($this->tenantRequest([
                'records'=>[['child_id'=>1,'status'=>'absent']],
            ]),'jabalia',1,$sessionId)->getStatusCode());
        }
        $this->assertSame(0, DB::table('notifications')->where('type','school_attendance_consecutive')->count());
    }


    public function test_teacher_cannot_be_booked_in_two_jabalia_schools_same_period(): void
    {
        DB::table('schools')->insert(['id'=>2,'organization_id'=>1,'name'=>'Second school']);
        DB::table('academic_years')->insert(['id'=>2,'school_id'=>2,'name'=>'2026/2027']);
        DB::table('grades')->insert(['id'=>2,'school_id'=>2,'name'=>'Grade 5']);
        DB::table('sections')->insert(['id'=>3,'grade_id'=>2,'academic_year_id'=>2,'name'=>'C']);
        DB::table('subjects')->insert(['id'=>2,'school_id'=>2,'name'=>'Science']);
        DB::table('teacher_assignments')->insert(['section_id'=>3,'subject_id'=>2,'teacher_id'=>10]);

        $controller = app(InstitutionTimetableController::class);
        $first = $controller->store($this->tenantRequest([
            'academic_year_id'=>1,'section_id'=>1,'subject_id'=>1,
            'teacher_id'=>10,'weekday'=>1,'period_number'=>2,
        ]), 'jabalia', 1);
        $this->assertSame(201, $first->getStatusCode());

        $second = $controller->store($this->tenantRequest([
            'academic_year_id'=>2,'section_id'=>3,'subject_id'=>2,
            'teacher_id'=>10,'weekday'=>1,'period_number'=>2,
        ]), 'jabalia', 2);
        $this->assertSame(409, $second->getStatusCode());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_deleting_timetable_entry_allows_rebooking_the_same_slot(): void
    {
        $controller = app(InstitutionTimetableController::class);
        $payload = ['academic_year_id'=>1,'section_id'=>1,'subject_id'=>1,
            'teacher_id'=>10,'weekday'=>1,'period_number'=>2];
        $this->assertSame(201, $controller->store($this->tenantRequest($payload), 'jabalia', 1)->getStatusCode());

        $entryId = DB::table('timetable_entries')->value('id');
        $this->assertSame(200, $controller->destroy($this->tenantRequest([]), 'jabalia', 1, $entryId)->getStatusCode());
        $this->assertSame(0, DB::table('timetable_entries')->count());
        $this->assertSame(201, $controller->store($this->tenantRequest($payload), 'jabalia', 1)->getStatusCode());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_timetable_delete_is_scoped_to_its_school_and_is_idempotently_not_found(): void
    {
        $controller = app(InstitutionTimetableController::class);
        $this->assertSame(201, $controller->store($this->tenantRequest([
            'academic_year_id'=>1,'section_id'=>1,'subject_id'=>1,
            'teacher_id'=>10,'weekday'=>1,'period_number'=>2,
        ]), 'jabalia', 1)->getStatusCode());

        $entryId = DB::table('timetable_entries')->value('id');
        DB::table('schools')->insert(['id'=>2,'organization_id'=>1,'name'=>'Other school']);
        $this->assertSame(404, $controller->destroy($this->tenantRequest([]), 'jabalia', 2, $entryId)->getStatusCode());
        $this->assertSame(1, DB::table('timetable_entries')->count());
        $this->assertSame(200, $controller->destroy($this->tenantRequest([]), 'jabalia', 1, $entryId)->getStatusCode());
        $this->assertSame(404, $controller->destroy($this->tenantRequest([]), 'jabalia', 1, $entryId)->getStatusCode());
    }

    public function test_timetable_delete_rejects_school_outside_organization(): void
    {
        $controller = app(InstitutionTimetableController::class);
        DB::table('organizations')->insert(['id'=>2,'slug'=>'other','is_active'=>true]);
        DB::table('schools')->insert(['id'=>3,'organization_id'=>2,'name'=>'Foreign school']);
        $this->assertSame(404, $controller->destroy($this->tenantRequest([]), 'jabalia', 3, 999)->getStatusCode());
    }

    public function test_non_jabalia_organization_rejects_teacher_booking_in_two_schools_same_slot(): void
    {
        DB::table('organizations')->insert(['id' => 2, 'slug' => 'demo', 'is_active' => true]);
        DB::table('organization_user')->insert(['organization_id' => 2, 'user_id' => 10, 'role' => 'teacher', 'is_active' => true]);
        DB::table('schools')->insert([
            ['id' => 3, 'organization_id' => 2, 'name' => 'Demo A'],
            ['id' => 4, 'organization_id' => 2, 'name' => 'Demo B'],
        ]);
        DB::table('academic_years')->insert([
            ['id' => 3, 'school_id' => 3, 'name' => '2026/2027'],
            ['id' => 4, 'school_id' => 4, 'name' => '2026/2027'],
        ]);
        DB::table('grades')->insert([
            ['id' => 3, 'school_id' => 3, 'name' => 'Grade A'],
            ['id' => 4, 'school_id' => 4, 'name' => 'Grade B'],
        ]);
        DB::table('sections')->insert([
            ['id' => 3, 'grade_id' => 3, 'academic_year_id' => 3, 'name' => 'A'],
            ['id' => 4, 'grade_id' => 4, 'academic_year_id' => 4, 'name' => 'B'],
        ]);
        DB::table('subjects')->insert([
            ['id' => 3, 'school_id' => 3, 'name' => 'English'],
            ['id' => 4, 'school_id' => 4, 'name' => 'English'],
        ]);
        $request = fn (int $year, int $section, int $subject) =>
            tap(Request::create('/', 'POST', [
                'academic_year_id' => $year, 'section_id' => $section,
                'subject_id' => $subject, 'teacher_id' => 10,
                'weekday' => 1, 'period_number' => 2,
            ]), fn ($request) => $request->attributes->set('organization', (object) ['id' => 2, 'slug' => 'demo']));
        $controller = app(InstitutionTimetableController::class);
        $this->assertSame(201, $controller->store($request(3, 3, 3), 'demo', 3)->getStatusCode());
        $this->assertSame(409, $controller->store($request(4, 4, 4), 'demo', 4)->getStatusCode());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_independent_school_can_write_and_reject_duplicate_timetable_slot(): void
    {
        DB::table('schools')->insert(['id' => 5, 'organization_id' => null, 'name' => 'Independent']);
        DB::table('academic_years')->insert(['id' => 5, 'school_id' => 5, 'name' => '2026/2027']);
        DB::table('grades')->insert(['id' => 5, 'school_id' => 5, 'name' => 'Grade']);
        DB::table('sections')->insert(['id' => 5, 'grade_id' => 5, 'academic_year_id' => 5, 'name' => 'A']);
        DB::table('subjects')->insert(['id' => 5, 'school_id' => 5, 'name' => 'Arabic']);
        $request = fn () => tap(Request::create('/', 'POST', [
            'academic_year_id' => 5, 'section_id' => 5,
            'subject_id' => 5, 'weekday' => 1, 'period_number' => 2,
        ]), fn ($request) => $request->attributes->set('organization', (object) ['id' => null, 'slug' => null]));
        $controller = app(InstitutionTimetableController::class);
        $this->assertSame(201, $controller->store($request(), '', 5)->getStatusCode());
        $this->assertSame(409, $controller->store($request(), '', 5)->getStatusCode());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_only_fourth_not_fifth_or_sixth_school_absence_notifies_guardian(): void
    {
        $controller = app(InstitutionAttendanceController::class);
        foreach (['2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07', '2026-10-08', '2026-10-11'] as $index => $date) {
            $id = DB::table('attendance_sessions')->insertGetId([
                'section_id'=>1, 'attendance_date'=>$date, 'period_number'=>null,
                'status'=>'open', 'created_at'=>now(), 'updated_at'=>now(),
            ]);
            DB::table('attendance_records')->insert([
                'attendance_session_id'=>$id, 'child_id'=>1, 'status'=>'present',
                'created_at'=>now(), 'updated_at'=>now(),
            ]);
            $this->assertSame(200, $controller->mark($this->tenantRequest([
                'records'=>[['child_id'=>1, 'status'=>'absent']],
            ]), 'jabalia', 1, $id)->status());
            $this->assertSame($index >= 3 ? 1 : 0,
                DB::table('notifications')->where('type','school_attendance_consecutive')->count(),
                "Unexpected notification on day index {$index}");
        }
        $this->assertSame(6, DB::table('jabalia_attendance_change_events')->count());
    }

    public function test_attendance_change_history_is_append_only_and_repeat_saves_are_idempotent(): void
    {
        $sessionId = DB::table('attendance_sessions')->insertGetId([
            'section_id'=>1,'attendance_date'=>'2026-10-07','period_number'=>null,
            'status'=>'open','created_at'=>now()->subDay(),'updated_at'=>now()->subDay(),
        ]);
        $created = now()->subDay();
        DB::table('attendance_records')->insert([
            'attendance_session_id'=>$sessionId, 'child_id'=>1,
            'status'=>'present', 'note'=>null, 'created_at'=>$created, 'updated_at'=>$created,
        ]);
        $controller = app(InstitutionAttendanceController::class);
        $save = fn ($status, $close = false) => $controller->mark(
            $this->tenantRequest(['records'=>[['child_id'=>1,'status'=>$status]],'close_session'=>$close]),
            'jabalia', 1, $sessionId
        );
        $this->assertSame(200, $save('absent')->status());
        $this->assertSame(200, $save('absent')->status());
        $this->assertSame(200, $save('present')->status());
        $this->assertSame(200, $save('present', true)->status());
        $this->assertSame(409, $save('absent')->status());
        $this->assertSame(2, DB::table('jabalia_attendance_change_events')->count());
        $history = DB::table('jabalia_attendance_change_events')->orderBy('id')->get();
        $this->assertSame(['present','absent'], $history->pluck('previous_status')->all());
        $this->assertSame(['absent','present'], $history->pluck('new_status')->all());
        $this->assertSame([30,30], $history->pluck('actor_id')->all());
        $this->assertSame((string) $created->toDateTimeString(),
            (string) \Carbon\Carbon::parse(DB::table('attendance_records')->value('created_at'))->toDateTimeString());
        $view = $this->tenantRequest([]);
        $view->attributes->set('jwt_user', (object)['id'=>30,'role'=>'institution']);
        $result = $controller->changeHistory($view, 'jabalia', 1, $sessionId)->getData(true);
        $this->assertCount(2, $result['events']['data']);
        $this->assertArrayNotHasKey('child_name', $result['events']['data'][0]);
        $this->assertArrayNotHasKey('note', $result['events']['data'][0]);
    }

    public function test_attendance_history_does_not_cross_schools_or_roles(): void
    {
        $sessionId = DB::table('attendance_sessions')->insertGetId([
            'section_id'=>1,'attendance_date'=>'2026-10-07','period_number'=>null,
            'status'=>'open','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('attendance_records')->insert([
            'attendance_session_id'=>$sessionId, 'child_id'=>1,
            'status'=>'present', 'created_at'=>now(),'updated_at'=>now(),
        ]);
        $controller = app(InstitutionAttendanceController::class);
        $this->assertSame(200, $controller->mark($this->tenantRequest([
            'records'=>[['child_id'=>1,'status'=>'absent']],
        ]), 'jabalia', 1, $sessionId)->status());
        $view = $this->tenantRequest([]);
        $view->attributes->set('jwt_user', (object)['id'=>30,'role'=>'institution']);
        $this->assertSame(404, $controller->changeHistory($view, 'jabalia', 2, $sessionId)->status());
        $view->attributes->set('jwt_user', (object)['id'=>20,'role'=>'parent']);
        $this->assertSame(404, $controller->changeHistory($view, 'jabalia', 1, $sessionId)->status());
        $view->attributes->set('organization', (object)['id'=>2,'slug'=>'other']);
        $this->assertSame(404, $controller->changeHistory($view, 'other', 1, $sessionId)->status());
    }

    public function test_daily_only_attendance_controls_streak_alerts(): void
    {
        $controller = app(InstitutionAttendanceController::class);
        foreach (['2026-10-04','2026-10-05','2026-10-06'] as $date) {
            $id = DB::table('attendance_sessions')->insertGetId([
                'section_id'=>1,'attendance_date'=>$date,'period_number'=>null,
                'status'=>'open','created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('attendance_records')->insert([
                'attendance_session_id'=>$id,'child_id'=>1,'status'=>'present',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $controller->mark($this->tenantRequest(['records'=>[['child_id'=>1,'status'=>'absent']]]),
                'jabalia', 1, $id);
        }
        $period = DB::table('attendance_sessions')->insertGetId([
            'section_id'=>1,'attendance_date'=>'2026-10-07','period_number'=>2,
            'status'=>'open','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('attendance_records')->insert([
            'attendance_session_id'=>$period,'child_id'=>1,'status'=>'present',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->assertSame(200, $controller->mark($this->tenantRequest([
            'records'=>[['child_id'=>1,'status'=>'absent']],
        ]),'jabalia',1,$period)->status());
        $this->assertSame(0, DB::table('notifications')->where('type','school_attendance_consecutive')->count());
    }

    public function test_jabalia_report_counts_verified_daily_roll_only_and_never_implicit_present(): void
    {
        $controller = app(InstitutionAttendanceController::class);
        // A newly opened daily register contains a default present placeholder,
        // not a verified record. It must not be counted in a Jabalia report.
        $daily = DB::table('attendance_sessions')->insertGetId([
            'section_id' => 1, 'attendance_date' => '2026-10-04',
            'period_number' => null, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('attendance_records')->insert([
            'attendance_session_id' => $daily, 'child_id' => 1, 'status' => 'present',
            'marked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lesson = DB::table('attendance_sessions')->insertGetId([
            'section_id' => 1, 'attendance_date' => '2026-10-04',
            'period_number' => 2, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('attendance_records')->insert([
            'attendance_session_id' => $lesson, 'child_id' => 1, 'status' => 'absent',
            'marked_by' => 30, 'marked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $absence = DB::table('attendance_sessions')->insertGetId([
            'section_id' => 1, 'attendance_date' => '2026-10-05',
            'period_number' => null, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('attendance_records')->insert([
            'attendance_session_id' => $absence, 'child_id' => 1, 'status' => 'present',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(200, $controller->mark($this->tenantRequest([
            'records' => [['child_id' => 1, 'status' => 'absent']],
        ]), 'jabalia', 1, $absence)->status());

        $request = $this->tenantRequest(['from' => '2026-10-04', 'to' => '2026-10-05']);
        $report = $controller->report($request, 'jabalia', 1)->getData(true);
        $this->assertTrue($report['daily_recorded_only']);
        $this->assertSame(['present' => 0, 'absent' => 1, 'late' => 0, 'excused' => 0], $report['summary']);
        $this->assertCount(1, $report['students']);
        $this->assertSame(1, (int) $report['students'][0]['total_sessions']);
        $this->assertSame(0, (int) $report['students'][0]['present_count']);

        // Explicitly save unchanged present placeholder: this certifies the roll.
        $createdAt = DB::table('attendance_records')->where('attendance_session_id', $daily)->value('created_at');
        $this->assertSame(200, $controller->mark($this->tenantRequest([
            'records' => [['child_id' => 1, 'status' => 'present']],
        ]), 'jabalia', 1, $daily)->status());
        $row = DB::table('attendance_records')->where('attendance_session_id', $daily)->first();
        $this->assertNotNull($row->marked_at);
        $this->assertSame(30, (int) $row->marked_by);
        $this->assertSame($createdAt, $row->created_at);
        $this->assertSame(1, DB::table('jabalia_attendance_change_events')->count());

        $updated = $controller->report($request, 'jabalia', 1)->getData(true);
        $this->assertSame(['present' => 1, 'absent' => 1, 'late' => 0, 'excused' => 0], $updated['summary']);
        $this->assertSame(2, (int) $updated['students'][0]['total_sessions']);
        $this->assertEquals(50, $updated['students'][0]['attendance_rate']);

        // A second identical save is idempotent, including the audit trail.
        $markedAt = $row->marked_at;
        $this->assertSame(200, $controller->mark($this->tenantRequest([
            'records' => [['child_id' => 1, 'status' => 'present']],
        ]), 'jabalia', 1, $daily)->status());
        $this->assertSame($markedAt,
            DB::table('attendance_records')->where('attendance_session_id', $daily)->value('marked_at'));
        $this->assertSame(1, DB::table('jabalia_attendance_change_events')->count());
    }

    public function test_non_jabalia_reports_keep_existing_lesson_based_semantics(): void
    {
        DB::table('organizations')->insert(['id' => 2, 'slug' => 'other', 'is_active' => true]);
        DB::table('schools')->where('id', 1)->update(['organization_id' => 2]);
        DB::table('children')->where('id', 1)->update(['organization_id' => 2]);
        $daily = DB::table('attendance_sessions')->insertGetId([
            'section_id' => 1, 'attendance_date' => '2026-10-04',
            'period_number' => null, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lesson = DB::table('attendance_sessions')->insertGetId([
            'section_id' => 1, 'attendance_date' => '2026-10-04',
            'period_number' => 1, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([$daily, $lesson] as $id) {
            DB::table('attendance_records')->insert([
                'attendance_session_id' => $id, 'child_id' => 1, 'status' => 'present',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $request = $this->tenantRequest(['from' => '2026-10-04', 'to' => '2026-10-04']);
        $request->attributes->set('organization', (object) ['id' => 2, 'slug' => 'other']);
        $response = app(InstitutionAttendanceController::class)->report($request, 'other', 1);
        $this->assertSame(200, $response->status());
        $data = $response->getData(true);
        $this->assertFalse($data['daily_recorded_only']);
        $this->assertSame(2, $data['summary']['present']);
    }

    private function addSecondJabaliaSchoolWithTeacher(): void
    {
        DB::table('schools')->insert(['id' => 2, 'organization_id' => 1, 'name' => 'Second school']);
        DB::table('academic_years')->insert(['id' => 2, 'school_id' => 2, 'name' => '2026/2027']);
        DB::table('grades')->insert(['id' => 2, 'school_id' => 2, 'name' => 'Grade 5']);
        DB::table('sections')->insert(['id' => 3, 'grade_id' => 2, 'academic_year_id' => 2, 'name' => 'C']);
        DB::table('subjects')->insert(['id' => 2, 'school_id' => 2, 'name' => 'Science']);
        DB::table('teacher_assignments')->insert([
            'section_id' => 3, 'subject_id' => 2, 'teacher_id' => 10,
        ]);
    }

    private function setSecondJabaliaSchoolPeriods(array $periods): void
    {
        DB::table('jabalia_school_timetable_settings')->insert([
            'school_id' => 2, 'weekdays' => json_encode([7, 1, 2, 3, 4]),
            'periods' => json_encode($periods),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function saveJabaliaTimetable(int $school, int $year, int $section, int $subject, int $period, array $extra = []): \Illuminate\Http\JsonResponse
    {
        return app(InstitutionTimetableController::class)->store($this->tenantRequest(array_merge([
            'academic_year_id' => $year, 'section_id' => $section,
            'subject_id' => $subject, 'teacher_id' => 10,
            'weekday' => 1, 'period_number' => $period,
        ], $extra)), 'jabalia', $school);
    }

    public function test_semester_slots_are_independent_and_do_not_overwrite_legacy_or_earlier_rows(): void
    {
        $legacy = $this->saveJabaliaTimetable(1, 1, 1, 1, 1);
        $this->assertSame(201, $legacy->status());
        $this->addTimetableTerms();
        $first = $this->saveJabaliaTimetable(1, 1, 1, 1, 1, ['academic_term_id' => 11]);
        $second = $this->saveJabaliaTimetable(1, 1, 1, 1, 1, ['academic_term_id' => 12]);
        $this->assertSame(201, $first->status());
        $this->assertSame(201, $second->status());
        $this->assertSame(409, $this->saveJabaliaTimetable(1, 1, 2, 1, 1, ['academic_term_id' => 12])->status());
        $this->assertSame(422, $this->saveJabaliaTimetable(1, 1, 1, 1, 2)->status());
        $this->assertSame(422, $this->saveJabaliaTimetable(1, 1, 1, 1, 2, ['academic_term_id' => 999])->status());

        $controller = app(InstitutionTimetableController::class);
        $request = $this->tenantRequest([]);
        $request->query->set('include_history', '1');
        $history = $controller->index($request, 'jabalia', 1)->getData(true)['timetable'];
        $this->assertEqualsCanonicalizing([null, 11, 12], array_column($history, 'academic_term_id'));
        $id = $second->getData(true)['timetable_entry']['id'];
        $this->assertSame(200, $controller->destroy($this->tenantRequest([]), 'jabalia', 1, $id)->status());
        $this->assertSame([null, 11], DB::table('timetable_entries')->orderBy('id')->pluck('academic_term_id')->all());
    }

    public function test_shared_teacher_conflict_uses_dates_across_school_specific_semester_ids(): void
    {
        $this->addSecondJabaliaSchoolWithTeacher();
        $this->addTimetableTerms();
        DB::table('academic_terms')->insert([
            ['id' => 21, 'academic_year_id' => 2, 'starts_on' => '2026-10-01', 'ends_on' => '2027-01-19'],
            ['id' => 22, 'academic_year_id' => 2, 'starts_on' => '2027-01-20', 'ends_on' => '2027-06-20'],
        ]);
        $this->assertSame(201, $this->saveJabaliaTimetable(1, 1, 1, 1, 1, ['academic_term_id' => 11])->status());
        $this->assertSame(422, $this->saveJabaliaTimetable(1, 1, 1, 1, 2, ['academic_term_id' => 21])->status());
        $this->assertSame(409, $this->saveJabaliaTimetable(2, 2, 3, 2, 1, ['academic_term_id' => 21])->status());
        $this->assertSame(201, $this->saveJabaliaTimetable(2, 2, 3, 2, 1, ['academic_term_id' => 22])->status());
    }

    public function test_substitution_lookup_uses_the_semester_for_the_requested_class_date(): void
    {
        $this->addTimetableTerms();
        $first = $this->saveJabaliaTimetable(1, 1, 1, 1, 1, ['academic_term_id' => 11])->getData(true)['timetable_entry']['id'];
        $second = $this->saveJabaliaTimetable(1, 1, 1, 1, 1, ['academic_term_id' => 12])->getData(true)['timetable_entry']['id'];
        $controller = app(InstitutionSubstitutionController::class);
        $absence = $controller->reportAbsence($this->tenantRequest(['teacher_id'=>10, 'absence_date'=>'2027-02-01']), 'jabalia', 1);
        $this->assertSame([$second], array_column($absence->getData(true)['affected_classes'], 'id'));
        $request = $this->tenantRequest([]);
        $request->query->set('date', '2027-02-01');
        $this->assertSame(404, $controller->availableTeachers($request, 'jabalia', 1, $first)->status());
        $this->assertSame(200, $controller->availableTeachers($request, 'jabalia', 1, $second)->status());
    }

    private function addTimetableTerms(): void
    {
        DB::table('academic_terms')->insert([
            ['id' => 11, 'academic_year_id' => 1, 'starts_on' => '2026-09-01', 'ends_on' => '2027-01-19'],
            ['id' => 12, 'academic_year_id' => 1, 'starts_on' => '2027-01-20', 'ends_on' => '2027-06-15'],
        ]);
    }

    public function test_teacher_overlap_across_schools_is_rejected_even_if_period_numbers_differ(): void
    {
        $this->addSecondJabaliaSchoolWithTeacher();
        $this->setSecondJabaliaSchoolPeriods([
            ['starts_at' => '09:30', 'ends_at' => '10:10'],
        ]);
        $this->assertSame(201, $this->saveJabaliaTimetable(1, 1, 1, 1, 2)->status());

        $response = $this->saveJabaliaTimetable(2, 2, 3, 2, 1);
        $this->assertSame(409, $response->status());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_teacher_can_teach_adjacent_intervals_across_schools(): void
    {
        $this->addSecondJabaliaSchoolWithTeacher();
        $this->setSecondJabaliaSchoolPeriods([
            ['starts_at' => '09:50', 'ends_at' => '10:30'],
        ]);
        $this->assertSame(201, $this->saveJabaliaTimetable(1, 1, 1, 1, 2)->status());
        $this->assertSame(201, $this->saveJabaliaTimetable(2, 2, 3, 2, 1)->status());
        $this->assertSame(2, DB::table('timetable_entries')->count());
    }

    public function test_same_period_number_across_schools_does_not_clash_if_times_are_disjoint(): void
    {
        $this->addSecondJabaliaSchoolWithTeacher();
        $this->setSecondJabaliaSchoolPeriods([
            ['starts_at' => '10:00', 'ends_at' => '10:30'],
            ['starts_at' => '10:40', 'ends_at' => '11:20'],
        ]);
        $this->assertSame(201, $this->saveJabaliaTimetable(1, 1, 1, 1, 2)->status());
        $this->assertSame(201, $this->saveJabaliaTimetable(2, 2, 3, 2, 2)->status());
    }

    public function test_same_school_room_overlap_is_rejected_across_different_period_numbers(): void
    {
        // A legacy entry with clock times that no longer match default slot
        // numbers must still block a conflicting room.
        DB::table('timetable_entries')->insert([
            'school_id' => 1, 'academic_year_id' => 1,
            'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => null, 'weekday' => 1, 'period_number' => 1,
            'starts_at' => '09:20', 'ends_at' => '09:40', 'room' => 'Lab',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $response = $this->saveJabaliaTimetable(1, 1, 2, 1, 2, ['room' => 'Lab']);
        $this->assertSame(409, $response->status());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_same_section_overlap_is_rejected_across_different_period_numbers(): void
    {
        DB::table('timetable_entries')->insert([
            'school_id' => 1, 'academic_year_id' => 1,
            'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => null, 'weekday' => 1, 'period_number' => 1,
            'starts_at' => '09:20', 'ends_at' => '09:40',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(409, $this->saveJabaliaTimetable(1, 1, 1, 1, 2)->status());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_partial_legacy_time_keeps_same_number_conflict_guard(): void
    {
        DB::table('timetable_entries')->insert([
            'school_id' => 1, 'academic_year_id' => 1,
            'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => 10, 'weekday' => 1, 'period_number' => 2,
            'starts_at' => '09:10', 'ends_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(409, $this->saveJabaliaTimetable(1, 1, 2, 1, 2)->status());
    }

    public function test_non_jabalia_partial_interval_is_rejected(): void
    {
        DB::table('organizations')->insert(['id' => 2, 'slug' => 'demo', 'is_active' => true]);
        DB::table('organization_user')->insert([
            'organization_id' => 2, 'user_id' => 10, 'role' => 'teacher', 'is_active' => true,
        ]);
        DB::table('schools')->insert(['id' => 3, 'organization_id' => 2, 'name' => 'Demo']);
        DB::table('academic_years')->insert(['id' => 3, 'school_id' => 3, 'name' => '2026/2027']);
        DB::table('grades')->insert(['id' => 3, 'school_id' => 3, 'name' => 'Grade']);
        DB::table('sections')->insert(['id' => 4, 'grade_id' => 3, 'academic_year_id' => 3, 'name' => 'A']);
        DB::table('subjects')->insert(['id' => 3, 'school_id' => 3, 'name' => 'Math']);
        $request = $this->tenantRequest([
            'academic_year_id' => 3, 'section_id' => 4,
            'subject_id' => 3, 'weekday' => 1, 'period_number' => 1,
            'starts_at' => '10:00',
        ]);
        $request->attributes->set('organization', (object) ['id' => 2, 'slug' => 'demo']);
        $response = app(InstitutionTimetableController::class)->store($request, 'demo', 3);
        $this->assertSame(422, $response->status());
        $this->assertSame(0, DB::table('timetable_entries')->count());
    }


    public function test_jabalia_sunday_absence_matches_iso_timetable_entries(): void
    {
        DB::table('timetable_entries')->insert([
            'school_id' => 1, 'academic_year_id' => 1, 'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => 10, 'weekday' => 7, 'period_number' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $controller = app(\App\Http\Controllers\InstitutionSubstitutionController::class);
        $response = $controller->reportAbsence($this->tenantRequest([
            'teacher_id' => 10, 'absence_date' => '2026-10-04',
        ]), 'jabalia', 1);
        $this->assertSame(201, $response->status());
        $this->assertCount(1, $response->getData(true)['affected_classes']);

        $monday = $controller->reportAbsence($this->tenantRequest([
            'teacher_id' => 10, 'absence_date' => '2026-10-05',
        ]), 'jabalia', 1);
        $this->assertSame(201, $monday->status());
        $this->assertCount(0, $monday->getData(true)['affected_classes']);
    }

    public function test_jabalia_sunday_substitute_accepts_matching_day_and_rejects_monday(): void
    {
        DB::table('users')->insert(['id' => 40, 'name' => 'Substitute']);
        DB::table('organization_user')->insert([
            'organization_id' => 1, 'user_id' => 40, 'role' => 'teacher', 'is_active' => true,
        ]);
        $entryId = DB::table('timetable_entries')->insertGetId([
            'school_id' => 1, 'academic_year_id' => 1, 'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => 10, 'weekday' => 7, 'period_number' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $controller = app(\App\Http\Controllers\InstitutionSubstitutionController::class);
        $wrong = $controller->assign($this->tenantRequest([
            'class_date' => '2026-10-05', 'substitute_teacher_id' => 40,
        ]), 'jabalia', 1, $entryId);
        $this->assertSame(422, $wrong->status());
        $this->assertSame(0, DB::table('class_substitutions')->count());

        $correct = $controller->assign($this->tenantRequest([
            'class_date' => '2026-10-04', 'substitute_teacher_id' => 40,
        ]), 'jabalia', 1, $entryId);
        $this->assertSame(201, $correct->status());
        $this->assertSame(1, DB::table('class_substitutions')->count());
    }

    public function test_other_institutions_keep_legacy_sunday_weekday_one_for_absence(): void
    {
        DB::table('organizations')->insert(['id' => 2, 'slug' => 'demo', 'is_active' => true]);
        DB::table('organization_user')->insert([
            'organization_id' => 2, 'user_id' => 10, 'role' => 'teacher', 'is_active' => true,
        ]);
        DB::table('schools')->insert(['id' => 2, 'organization_id' => 2, 'name' => 'Demo']);
        DB::table('timetable_entries')->insert([
            'school_id' => 2, 'academic_year_id' => 1, 'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => 10, 'weekday' => 1, 'period_number' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = $this->tenantRequest([
            'teacher_id' => 10, 'absence_date' => '2026-10-04',
        ]);
        $request->attributes->set('organization', (object) ['id' => 2, 'slug' => 'demo']);
        $response = app(\App\Http\Controllers\InstitutionSubstitutionController::class)
            ->reportAbsence($request, 'demo', 2);
        $this->assertSame(201, $response->status());
        $this->assertCount(1, $response->getData(true)['affected_classes']);
    }


    public function test_disabled_jabalia_internal_teacher_cannot_be_added_to_timetable(): void
    {
        DB::table('institution_internal_identities')->insert([
            'organization_id' => 1, 'user_id' => 10,
            'username' => 'teacher10', 'is_active' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $result = app(InstitutionTimetableController::class)->store($this->tenantRequest([
            'academic_year_id' => 1, 'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => 10, 'weekday' => 7, 'period_number' => 1,
        ]), 'jabalia', 1);
        $this->assertSame(422, $result->status());
        $this->assertSame(0, DB::table('timetable_entries')->count());

        // Authorized reactivation restores scheduling without altering old history.
        DB::table('institution_internal_identities')->where('user_id', 10)
            ->update(['is_active' => true]);
        $result = app(InstitutionTimetableController::class)->store($this->tenantRequest([
            'academic_year_id' => 1, 'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => 10, 'weekday' => 7, 'period_number' => 1,
        ]), 'jabalia', 1);
        $this->assertSame(201, $result->status());
        $this->assertSame(1, DB::table('timetable_entries')->count());
    }

    public function test_disabled_jabalia_internal_teacher_cannot_be_assigned_as_substitute(): void
    {
        DB::table('users')->insert(['id' => 40, 'name' => 'Replacement']);
        DB::table('organization_user')->insert([
            'organization_id' => 1, 'user_id' => 40,
            'role' => 'teacher', 'is_active' => true,
        ]);
        DB::table('institution_internal_identities')->insert([
            'organization_id' => 1, 'user_id' => 40,
            'username' => 'replacement', 'is_active' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $entryId = DB::table('timetable_entries')->insertGetId([
            'school_id' => 1, 'academic_year_id' => 1, 'section_id' => 1,
            'subject_id' => 1, 'teacher_id' => 10, 'weekday' => 7,
            'period_number' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = $this->tenantRequest([
            'class_date' => '2026-10-04', 'substitute_teacher_id' => 40,
        ]);
        $result = app(\App\Http\Controllers\InstitutionSubstitutionController::class)
            ->assign($request, 'jabalia', 1, $entryId);
        $this->assertSame(422, $result->status());
        $this->assertSame(0, DB::table('class_substitutions')->count());
    }

    public function test_available_substitutes_hide_disabled_internal_teachers_but_keep_invited_teachers(): void
    {
        DB::table('users')->insert([
            ['id' => 40, 'name' => 'Disabled internal teacher'],
            ['id' => 50, 'name' => 'Invited teacher'],
        ]);
        DB::table('organization_user')->insert([
            ['organization_id' => 1, 'user_id' => 40, 'role' => 'teacher', 'is_active' => true],
            ['organization_id' => 1, 'user_id' => 50, 'role' => 'teacher', 'is_active' => true],
        ]);
        DB::table('institution_internal_identities')->insert([
            'organization_id' => 1, 'user_id' => 40, 'username' => 'disabled40',
            'is_active' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $entryId = DB::table('timetable_entries')->insertGetId([
            'school_id' => 1, 'academic_year_id' => 1, 'section_id' => 1,
            'subject_id' => 1, 'teacher_id' => 10, 'weekday' => 7,
            'period_number' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $request = Request::create('/?date=2026-10-04', 'GET');
        $request->attributes->set('organization', (object) ['id' => 1, 'slug' => 'jabalia']);
        $controller = app(\App\Http\Controllers\InstitutionSubstitutionController::class);
        $response = $controller->availableTeachers($request, 'jabalia', 1, $entryId);
        $this->assertSame(200, $response->status());
        $this->assertSame([50], array_column($response->getData(true)['available_teachers'], 'id'));

        DB::table('institution_internal_identities')->where('user_id', 40)->update(['is_active' => true]);
        $reactivated = $controller->availableTeachers($request, 'jabalia', 1, $entryId);
        $this->assertSame(200, $reactivated->status());
        $this->assertSame([40, 50], array_column($reactivated->getData(true)['available_teachers'], 'id'));
    }

    public function test_legacy_invited_teacher_without_internal_identity_remains_schedulable(): void
    {
        $result = app(InstitutionTimetableController::class)->store($this->tenantRequest([
            'academic_year_id' => 1, 'section_id' => 1, 'subject_id' => 1,
            'teacher_id' => 10, 'weekday' => 7, 'period_number' => 1,
        ]), 'jabalia', 1);
        $this->assertSame(201, $result->status());
    }

    private function tenantRequest(array $payload): Request
    {
        $request = Request::create('/', 'POST', $payload);
        $request->attributes->set('organization', (object) ['id' => 1, 'slug' => 'jabalia']);
        $request->attributes->set('jwt_user', (object) ['id' => 30, 'role' => 'admin']);
        return $request;
    }
}
