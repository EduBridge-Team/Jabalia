<?php

namespace Tests\Feature;

use App\Http\Middleware\JwtAuth;
use App\Support\AuthCredentials;
use App\Support\JabaliaAccountPolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ADR 0001: only the Jabalia director (institution) and teachers sign in.
 */
class JabaliaAccountPolicyTest extends TestCase
{
    private const SECRET = 'jabalia-account-policy-test-secret-32-bytes-min';
    private const PASSWORD = 'correct-horse-battery';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.jwt.secret' => self::SECRET,
            'jabalia.restrict_login' => true,
        ]);

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('role');
            $t->string('password_hash'); $t->timestamp('email_verified_at')->nullable();
            $t->unsignedBigInteger('session_version')->default(0);
        });
        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('slug'); $t->boolean('is_active')->default(true);
        });
        Schema::create('organization_user', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id');
            $t->string('role'); $t->boolean('is_active')->default(true);
        });

        DB::table('organizations')->insert([
            ['id' => 1, 'slug' => 'jabalia', 'is_active' => true],
            ['id' => 2, 'slug' => 'other', 'is_active' => true],
        ]);

        $hash = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $users = [
            [1, 'director', 'institution'],
            [2, 'teacher', 'teacher'],
            [3, 'parent', 'parent'],
            [4, 'admin', 'admin'],
            [5, 'specialist', 'specialist'],
            [6, 'student', 'student'],
            [7, 'schooldirector', 'school_director'],
            [8, 'inactive-teacher', 'teacher'],
            [9, 'other-org-teacher', 'teacher'],
            [10, 'teacher-as-owner', 'teacher'],
        ];
        foreach ($users as [$id, $name, $role]) {
            DB::table('users')->insert([
                'id' => $id, 'name' => $name, 'email' => "$name@example.test", 'role' => $role,
                'password_hash' => $hash, 'email_verified_at' => now(),
            ]);
        }
        DB::table('organization_user')->insert([
            ['organization_id' => 1, 'user_id' => 1, 'role' => 'owner', 'is_active' => true],
            ['organization_id' => 1, 'user_id' => 2, 'role' => 'teacher', 'is_active' => true],
            ['organization_id' => 1, 'user_id' => 3, 'role' => 'teacher', 'is_active' => true],
            ['organization_id' => 1, 'user_id' => 8, 'role' => 'teacher', 'is_active' => false],
            ['organization_id' => 2, 'user_id' => 9, 'role' => 'teacher', 'is_active' => true],
            // A teacher-role user must never gain access through an admin membership.
            ['organization_id' => 1, 'user_id' => 10, 'role' => 'owner', 'is_active' => true],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['organization_user', 'organizations', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    private function login(string $name, string $password = self::PASSWORD)
    {
        return $this->postJson('/api/auth/login', ['email' => "$name@example.test", 'password' => $password]);
    }

    public function test_director_and_teacher_can_sign_in(): void
    {
        $this->login('director')->assertOk()->assertJsonPath('user.role', 'institution');
        $this->login('teacher')->assertOk()->assertJsonPath('user.role', 'teacher');
    }

    public function test_every_other_role_is_refused_after_password_check(): void
    {
        foreach (['parent', 'admin', 'specialist', 'student', 'schooldirector'] as $name) {
            $this->login($name)->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_NOT_PERMITTED');
        }
        // A wrong password still answers 401, revealing nothing about the role.
        $this->login('admin', 'wrong-password')->assertStatus(401);
    }

    public function test_teacher_needs_an_active_jabalia_teacher_membership(): void
    {
        $this->login('inactive-teacher')->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_NOT_PERMITTED');
        $this->login('other-org-teacher')->assertStatus(403);
        $this->assertSame('MEMBERSHIP_INACTIVE', JabaliaAccountPolicy::refusal(DB::table('users')->find(10)));
    }

    public function test_issued_tokens_stop_working_when_access_is_withdrawn(): void
    {
        $teacher = DB::table('users')->find(2);
        $token = AuthCredentials::issue($teacher, self::SECRET);
        $check = function () use ($token) {
            $request = Request::create('/api/me', 'GET');
            $request->headers->set('Authorization', 'Bearer ' . $token);
            return (new JwtAuth())->handle($request, fn () => response()->json(['ok' => true]))->getStatusCode();
        };

        $this->assertSame(200, $check());
        DB::table('organization_user')->where('user_id', 2)->update(['is_active' => false]);
        $this->assertSame(401, $check());

        // Existing accounts of other roles keep their data but cannot use old tokens.
        $parentToken = AuthCredentials::issue(DB::table('users')->find(3), self::SECRET);
        $request = Request::create('/api/me', 'GET');
        $request->headers->set('Authorization', 'Bearer ' . $parentToken);
        $this->assertSame(401, (new JwtAuth())->handle($request, fn () => response()->json(['ok' => true]))->getStatusCode());
        $this->assertNotNull(DB::table('users')->find(3));
    }

    public function test_public_registration_is_closed(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Someone', 'email' => 'new@example.test', 'password' => 'long-enough-pass', 'role' => 'teacher',
        ])->assertStatus(403);
        $this->assertFalse(DB::table('users')->where('email', 'new@example.test')->exists());
    }

    public function test_a_second_director_account_cannot_be_created(): void
    {
        $this->assertTrue(JabaliaAccountPolicy::directorExists());

        $request = Request::create('/api/users', 'POST', [
            'name' => 'Second director', 'email' => 'second@example.test', 'password' => 'long-enough-pass',
            'password_confirmation' => 'long-enough-pass', 'role' => 'institution',
        ]);
        $request->attributes->set('jwt_user', (object) ['id' => 4, 'role' => 'admin']);
        $response = app(\App\Http\Controllers\UserController::class)->store($request);
        $this->assertSame(409, $response->getStatusCode());

        $request = Request::create('/api/users', 'POST', [
            'name' => 'Ministry', 'email' => 'ministry@example.test', 'password' => 'long-enough-pass',
            'password_confirmation' => 'long-enough-pass', 'role' => 'ministry',
        ]);
        $request->attributes->set('jwt_user', (object) ['id' => 4, 'role' => 'admin']);
        $this->assertSame(422, app(\App\Http\Controllers\UserController::class)->store($request)->getStatusCode());
        $this->assertSame(1, DB::table('users')->where('role', 'institution')->count());
    }

    public function test_noor_endpoints_answer_404_before_any_controller(): void
    {
        config(['jabalia.disabled_features' => ['noor']]);
        $request = Request::create('/api/assistant/chat', 'POST');
        $response = (new \App\Http\Middleware\JabaliaDisabledFeature())->handle($request, fn () => response()->json(['reached' => true]), 'noor');
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('FEATURE_DISABLED', $response->getData(true)['code']);

        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/assistant/') || str_contains($route->uri(), 'noor-plan'));
        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            $this->assertContains('jabalia.disabled:noor', $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_policy_is_inert_when_disabled(): void
    {
        config(['jabalia.restrict_login' => false]);
        $this->assertNull(JabaliaAccountPolicy::refusal(DB::table('users')->find(3)));
    }
}
