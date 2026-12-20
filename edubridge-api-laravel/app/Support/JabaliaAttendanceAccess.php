<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class JabaliaAttendanceAccess
{
    public const TEACHER_HISTORY_DAYS = 30;

    public static function today(): string
    {
        return CarbonImmutable::today('Asia/Hebron')->toDateString();
    }

    public static function firstTeacherDate(): string
    {
        return CarbonImmutable::today('Asia/Hebron')->subDays(self::TEACHER_HISTORY_DAYS)->toDateString();
    }

    public static function correctionDay(object $roll): bool
    {
        $date = (string) $roll->attendance_date;
        return $roll->period_number === null && $date <= self::today()
            && ($roll->status === 'closed' || ($roll->status === 'open' && $date < self::today()));
    }

    public static function director(Request $request, string $slug, int $school, bool $lock = false): bool
    {
        $org = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        if ($slug !== 'jabalia' || ($org->slug ?? null) !== $slug
            || ($actor->role ?? null) !== JabaliaAccountPolicy::DIRECTOR_ROLE || !($actor->id ?? null)) {
            return false;
        }
        $member = DB::table('organization_user')->where('organization_id', $org->id)
            ->where('user_id', $actor->id)->where('is_active', true)->whereIn('role', config('jabalia.director_membership_roles'));
        if (!($lock ? $member->lockForUpdate() : $member)->first()) return false;
        $appointed = SchoolAdministration::directorSchool($request, $lock);
        if (!$appointed || (int) $appointed->id !== $school || (int) $appointed->organization_id !== (int) $org->id) return false;
        return DB::table('school_management_assignments')->where('school_id', $school)->where('user_id', $actor->id)
            ->where('role', 'director')->whereNull('ends_at')->where('starts_at', '<=', now())->exists();
    }
}
