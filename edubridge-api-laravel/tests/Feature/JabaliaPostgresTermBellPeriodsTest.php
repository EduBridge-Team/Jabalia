<?php

namespace Tests\Feature;

use App\Http\Controllers\JabaliaTimetableSettingsController;
use App\Support\AuthCredentials;
use App\Support\JabaliaBellPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JabaliaPostgresTermBellPeriodsTest extends TestCase
{
    private const SECRET = 'synthetic-test-jabalia-bell-periods-only';
    private int $org;
    private int $school;
    private int $year;
    private int $term;
    private int $future;
    private int $closed;
    private int $director;
    private int $peer;
    private int $section;
    private int $subject;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') $this->markTestSkipped('Requires migrated PostgreSQL.');
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'Asia/Hebron'));
        config(['services.jwt.secret' => self::SECRET, 'jabalia.restrict_login' => true]);
        $this->org = DB::table('organizations')->insertGetId(['slug' => 'jabalia', 'name' => 'Synthetic organization', 'is_active' => true]);
        $this->school = $this->school('fixture-main');
        $this->year = $this->year($this->school, true);
        $this->term = $this->term($this->year, 2, '2026-11-01', '2027-02-01');
        $this->future = $this->term($this->year, 3, '2027-02-02', '2027-06-10');
        $this->closed = $this->term($this->year, 1, '2026-09-01', '2026-10-31');
        $this->director = $this->owner('director');
        $this->peer = $this->owner('unappointed');
        DB::table('school_management_assignments')->insert([
            'school_id' => $this->school, 'user_id' => $this->director, 'role' => 'director', 'starts_at' => now()->subDay(),
        ]);
        $grade = DB::table('grades')->insertGetId(['school_id' => $this->school, 'name' => 'Synthetic grade']);
        $this->section = DB::table('sections')->insertGetId(['grade_id' => $grade, 'academic_year_id' => $this->year, 'name' => 'A']);
        $this->subject = DB::table('subjects')->insertGetId(['school_id' => $this->school, 'name' => 'Synthetic subject']);
    }

    private function school(string $slug): int
    {
        return DB::table('schools')->insertGetId(['organization_id' => $this->org, 'slug' => $slug, 'name' => 'Synthetic campus', 'is_active' => true]);
    }

    private function year(int $school, bool $current, string $start = '2026-09-01', string $end = '2027-06-30'): int
    {
        return DB::table('academic_years')->insertGetId(['school_id' => $school, 'name' => substr($start, 0, 4),
            'starts_on' => $start, 'ends_on' => $end, 'is_current' => $current]);
    }

    private function term(int $year, int $pos, string $start, string $end): int
    {
        return DB::table('academic_terms')->insertGetId(['academic_year_id' => $year, 'name' => "Synthetic term $pos", 'position' => $pos,
            'starts_on' => $start, 'ends_on' => $end]);
    }

    private function owner(string $name): int
    {
        $id = DB::table('users')->insertGetId(['name' => 'Synthetic '.$name, 'email' => $name.'@example.test',
            'role' => 'institution', 'password' => 'unused', 'verification_status' => 'verified']);
        DB::table('organization_user')->insert(['organization_id' => $this->org, 'user_id' => $id, 'role' => 'owner', 'is_active' => true]);
        return $id;
    }

    private function auth(?int $actor = null): self
    {
        return $this->withToken(AuthCredentials::issue(DB::table('users')->find($actor ?? $this->director), self::SECRET));
    }

    private function root(): string
    {
        return '/api/institutions/jabalia/schools/'.$this->school;
    }

    private function url(int $term): string
    {
        return $this->root().'/timetable-settings/terms/'.$term;
    }

    private function save(int $term, array $periods): \Illuminate\Testing\TestResponse
    {
        $version = JabaliaBellPeriods::version(JabaliaBellPeriods::resolve($this->school, $term));
        return $this->putJson($this->url($term), ['periods' => $periods, 'version' => $version]);
    }

    private function row(int $term, int $period = 1, int $weekday = 7): array
    {
        return ['academic_year_id' => $this->year, 'academic_term_id' => $term, 'section_id' => $this->section,
            'subject_id' => $this->subject, 'weekday' => $weekday, 'period_number' => $period];
    }

    public function test_director_prepares_future_term_using_own_slots_and_leaves_current_and_archived_rows_unchanged(): void
    {
        $base = JabaliaTimetableSettingsController::defaults();
        foreach ([$this->closed, $this->term] as $term) {
            DB::table('timetable_entries')->insert(['school_id' => $this->school, ...$this->row($term), 'starts_at' => '08:30', 'ends_at' => '09:10']);
        }
        $before = DB::table('timetable_entries')->orderBy('id')->get();
        $this->getJson($this->url($this->future))->assertUnauthorized();
        $this->auth()->getJson($this->url($this->future))->assertOk()->assertJsonPath('source', 'school')->assertJsonPath('can_edit', true);
        $this->getJson($this->url($this->closed))->assertOk()->assertJsonPath('can_edit', false);
        $this->assertDatabaseCount(JabaliaBellPeriods::TABLE, 0);
        $this->save($this->closed, $base['periods'])->assertConflict();
        $later = [...$base['periods'], ['starts_at' => '12:15', 'ends_at' => '12:45']];
        $later[0]['starts_at'] = '08:15';
        $saved = $this->save($this->future, $later)->assertOk()->assertJsonPath('source', 'semester')->assertJsonCount(6, 'settings.periods');
        $this->assertEquals($before, DB::table('timetable_entries')->orderBy('id')->get());
        $this->getJson($this->root().'/timetable-settings')->assertExactJson($base);
        $this->getJson($this->url($this->term))->assertOk()->assertJsonPath('settings.periods.0.starts_at', '08:30');
        $newId = $this->postJson($this->root().'/timetable', $this->row($this->future, 6))
            ->assertCreated()->json('timetable_entry.id');
        $this->assertSame('12:15', substr(DB::table('timetable_entries')->find($newId)->starts_at, 0, 5));
        $this->postJson($this->root().'/timetable', $this->row($this->term, 6))->assertUnprocessable();
        $this->getJson($this->root().'/timetable')->assertJsonCount(1, 'timetable')->assertJsonPath('timetable.0.academic_term_id', $this->term);
        $version = $this->getJson($this->root().'/timetable?include_history=1')->assertOk()->json('timetable');
        $entry = collect($version)->firstWhere('id', $newId);
        $this->patchJson($this->root().'/timetable/'.$newId, ['edit_version' => $entry['edit_version'], 'subject_id' => $this->subject,
            'teacher_id' => null, 'weekday' => 7, 'period_number' => 1, 'room' => null])->assertOk();
        $this->assertSame('08:15', substr(DB::table('timetable_entries')->find($newId)->starts_at, 0, 5));
        $this->save($this->future, $base['periods'])->assertConflict()->assertJsonPath('code', 'semester_bells_saved_slots');
        $this->assertSame(0, Artisan::call('jabalia:audit-timetable', ['--json' => true]));
        $audit = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $audit['schools'][0]['mismatched_clock_times']);
        $this->assertSame($saved->json('settings.weekdays'), $base['weekdays']);
    }

    public function test_quota_and_scope_blocks_are_non_destructive_and_future_year_can_prepare(): void
    {
        $this->auth();
        $base = JabaliaTimetableSettingsController::defaults();
        $quota = $this->root().'/subject-quotas';
        $payload = ['section_id' => $this->section, 'subject_id' => $this->subject, 'weekly_periods' => 12];
        $this->putJson($quota, $payload)->assertOk();
        $short = array_slice($base['periods'], 0, 2);
        $this->save($this->future, $short)->assertConflict()->assertJsonPath('code', 'semester_bells_quota_capacity');
        $this->putJson($quota, [...$payload, 'weekly_periods' => 10])->assertOk();
        $this->save($this->future, $short)->assertOk();
        $this->putJson($quota, $payload)->assertUnprocessable()->assertJsonPath('capacity', 10);
        $outdated = JabaliaBellPeriods::version(['source' => 'school', 'settings' => $base]);
        $this->putJson($this->url($this->future), ['periods' => $short, 'version' => $outdated])->assertConflict()
            ->assertJsonPath('code', 'semester_bells_stale');
        $this->putJson($this->url($this->future), ['periods' => $short, 'version' => $outdated, 'weekdays' => [1]])->assertUnprocessable();
        $bad = [...$short, ['starts_at' => '08:00', 'ends_at' => '09:00']];
        $this->save($this->term, $bad)->assertUnprocessable();
        $elsewhere = $this->term($this->year($this->school('fixture-other'), true), 1, '2026-09-01', '2027-02-01');
        $this->getJson($this->url($elsewhere))->assertNotFound();
        $this->save($elsewhere, $short)->assertNotFound();
        $later = $this->term($this->year($this->school, false, '2027-09-01', '2028-06-10'), 1, '2027-09-01', '2028-01-20');
        $this->getJson($this->url($later))->assertOk()->assertJsonPath('can_edit', true);
        $this->save($later, $short)->assertOk();
        $this->auth($this->peer)->getJson($this->url($this->term))->assertOk()->assertJsonPath('can_edit', false);
        $this->save($this->term, $short)->assertForbidden();
        $this->assertDatabaseCount(JabaliaBellPeriods::TABLE, 2);
        $this->assertDatabaseCount('timetable_entries', 0);
    }
}
