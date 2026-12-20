<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class JabaliaTimetableOverlap
{
    public const TABLE = 'jabalia_timetable_overlap_events';

    private const PURPOSE = 'jabalia.teacher-overlap.v1';

    public static function directorGrant(?object $actor, object $org, object $school, bool $lock = true): ?array
    {
        if (($actor->role ?? null) !== JabaliaAccountPolicy::DIRECTOR_ROLE || !($actor->id ?? null)
            || ($org->slug ?? null) !== 'jabalia' || !($org->is_active ?? false) || !($school->is_active ?? false)
            || (int) $school->organization_id !== (int) $org->id || !Schema::hasTable(self::TABLE)) {
            return null;
        }

        $membership = DB::table('organization_user')->where('organization_id', $org->id)
            ->where('user_id', $actor->id)->where('is_active', true)
            ->whereIn('role', config('jabalia.director_membership_roles'))
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $appointment = DB::table('school_management_assignments')->where('school_id', $school->id)
            ->where('user_id', $actor->id)->where('role', 'director')->where('starts_at', '<=', now())
            ->whereNull('ends_at')->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $membership && $appointment ? [
            'actor_id' => (int) $actor->id,
            'membership_id' => (int) $membership->id,
            'appointment_id' => (int) $appointment->id,
        ] : null;
    }

    public static function context(array $grant, object $org, int $school, object $term, array $lesson, object $other): array
    {
        $slots = static fn ($slot) => [
            'section_id' => (int) $slot['section_id'],
            'subject_id' => (int) $slot['subject_id'],
            'teacher_id' => (int) $slot['teacher_id'],
            'weekday' => (int) $slot['weekday'],
            'period_number' => (int) $slot['period_number'],
            'starts_at' => substr($slot['starts_at'], 0, 5),
            'ends_at' => substr($slot['ends_at'], 0, 5),
            'room' => $slot['room'] ?? null,
        ];

        return [
            'grant' => $grant,
            'organization_id' => (int) $org->id,
            'school_id' => $school,
            'year_id' => (int) $lesson['academic_year_id'],
            'term_id' => (int) $term->id,
            'term_dates' => [$term->starts_on, $term->ends_on],
            'lesson' => $slots($lesson),
            'other' => ['id' => (int) $other->id, 'updated_at' => $other->updated_at, ...$slots((array) $other)],
        ];
    }

    private static function describe(array $slot): array
    {
        $section = DB::table('sections as section')->join('grades as grade', 'grade.id', '=', 'section.grade_id')
            ->where('section.id', $slot['section_id'])->first(['section.name as section', 'grade.name as grade']);

        return [
            'grade_name' => $section->grade,
            'section_name' => $section->section,
            'subject_name' => DB::table('subjects')->where('id', $slot['subject_id'])->value('name'),
        ];
    }

    public static function warning(array $context): JsonResponse
    {
        $lesson = $context['lesson'];
        $ticket = Crypt::encryptString(json_encode([
            'purpose' => self::PURPOSE,
            'nonce' => (string) Str::uuid(),
            'expires_at' => now()->addMinutes(5)->timestamp,
            'context' => $context,
        ], JSON_THROW_ON_ERROR));

        return response()->json([
            'code' => 'teacher_overlap_confirmation_required',
            'error' => 'المعلم مكلّف بحصة أخرى في الموعد نفسه.',
            'conflict_entry_id' => $context['other']['id'],
            'confirmation' => $ticket,
            'overlap' => [
                'teacher_name' => DB::table('users')->where('id', $lesson['teacher_id'])->value('name'),
                'weekday' => $lesson['weekday'],
                'period_number' => $lesson['period_number'],
                'starts_at' => $lesson['starts_at'],
                'ends_at' => $lesson['ends_at'],
                'existing' => self::describe($context['other']),
                'requested' => self::describe($lesson),
            ],
        ], 409, ['Cache-Control' => 'no-store']);
    }

    public static function acceptedNonce(string $ticket, array $context): ?string
    {
        try {
            $claims = json_decode(Crypt::decryptString($ticket), true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }
        if (($claims['purpose'] ?? null) !== self::PURPOSE
            || ($claims['expires_at'] ?? 0) <= now()->timestamp
            || ($claims['context'] ?? null) !== $context
            || !is_string($claims['nonce'] ?? null)
            || DB::table(self::TABLE)->where('confirmation_nonce', $claims['nonce'])->exists()) {
            return null;
        }

        return $claims['nonce'];
    }

    public static function record(string $nonce, array $context, int $createdEntry): void
    {
        DB::table(self::TABLE)->insert([
            'confirmation_nonce' => $nonce,
            'organization_id' => $context['organization_id'],
            'school_id' => $context['school_id'],
            'academic_term_id' => $context['term_id'],
            'actor_id' => $context['grant']['actor_id'],
            'teacher_id' => $context['lesson']['teacher_id'],
            'existing_entry_id' => $context['other']['id'],
            'created_entry_id' => $createdEntry,
            'confirmed_at' => now(),
        ]);
    }

    public static function markConfirmedPairs(Collection $rows, int $school): void
    {
        if ($rows->isEmpty() || !Schema::hasTable(self::TABLE)) {
            return;
        }
        $ids = DB::table(self::TABLE.' as event')->where('event.school_id', $school)
            ->join('timetable_entries as first', 'first.id', '=', 'event.existing_entry_id')
            ->join('timetable_entries as second', 'second.id', '=', 'event.created_entry_id')
            ->whereColumn('first.school_id', 'event.school_id')->whereColumn('second.school_id', 'event.school_id')
            ->whereColumn('first.academic_term_id', 'event.academic_term_id')->whereColumn('second.academic_term_id', 'event.academic_term_id')
            ->whereColumn('first.teacher_id', 'event.teacher_id')->whereColumn('second.teacher_id', 'event.teacher_id')
            ->whereColumn('first.weekday', 'second.weekday')->whereColumn('first.period_number', 'second.period_number')
            ->whereColumn('first.starts_at', 'second.starts_at')->whereColumn('first.ends_at', 'second.ends_at')
            ->get(['first.id as first_id', 'second.id as second_id'])
            ->flatMap(fn ($row) => [$row->first_id, $row->second_id])->flip();

        foreach ($rows as $row) {
            if ($ids->has($row->id)) {
                $row->intentional_teacher_overlap = true;
            }
        }
    }
}
