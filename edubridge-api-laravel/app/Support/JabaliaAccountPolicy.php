<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Jabalia sign-in policy: the school director and teachers only.
 *
 * - director: users.role = institution with an active owner/admin/school_admin
 *   membership in the active Jabalia organization.
 * - teacher: users.role = teacher with an active teacher membership.
 *
 * Every other role (parent, student, specialist, admin, ministry, school,
 * school_director, staff) is refused at login and on every token use. Accounts
 * are never deleted or modified by this policy; they simply cannot sign in.
 */
final class JabaliaAccountPolicy
{
    public const DIRECTOR_ROLE = 'institution';
    public const TEACHER_ROLE = 'teacher';

    public static function enforced(): bool
    {
        return (bool) config('jabalia.restrict_login', true);
    }

    /** @return list<string> */
    public static function loginRoles(): array
    {
        return [self::DIRECTOR_ROLE, self::TEACHER_ROLE];
    }

    /**
     * Returns null when the account may authenticate, otherwise a stable
     * refusal code. Membership is read from the database on every call.
     */
    public static function refusal(object $account): ?string
    {
        if (!self::enforced()) {
            return null;
        }

        $role = is_string($account->role ?? null) ? $account->role : '';
        if (!in_array($role, self::loginRoles(), true)) {
            return 'ROLE_NOT_PERMITTED';
        }

        $membershipRoles = $role === self::DIRECTOR_ROLE
            ? (array) config('jabalia.director_membership_roles', ['owner', 'admin', 'school_admin'])
            : [self::TEACHER_ROLE];

        $isMember = DB::table('organization_user as ou')
            ->join('organizations as o', 'o.id', '=', 'ou.organization_id')
            ->where('o.slug', (string) config('jabalia.organization_slug', 'jabalia'))
            ->where('o.is_active', true)
            ->where('ou.user_id', (int) ($account->id ?? 0))
            ->where('ou.is_active', true)
            ->whereIn('ou.role', $membershipRoles)
            ->exists();

        return $isMember ? null : 'MEMBERSHIP_INACTIVE';
    }

    /**
     * The school has exactly one director account. Returns true when another
     * institution-role user already exists, so no second director is created.
     */
    public static function directorExists(): bool
    {
        return DB::table('users')->where('role', self::DIRECTOR_ROLE)->exists();
    }
}
