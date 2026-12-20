<?php

namespace App\Http\Controllers;

use App\Support\JabaliaBellPeriods;
use App\Support\JabaliaTimetableOverlap;
use App\Support\JabaliaTimetableScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class JabaliaTimetableSettingsController extends Controller
{
    public static function defaults(): array
    {
        return ['weekdays' => [7, 1, 2, 3, 4], 'periods' => [
            ['starts_at' => '08:30', 'ends_at' => '09:10'],
            ['starts_at' => '09:10', 'ends_at' => '09:50'],
            ['starts_at' => '09:50', 'ends_at' => '10:30'],
            ['starts_at' => '10:40', 'ends_at' => '11:20'],
            ['starts_at' => '11:20', 'ends_at' => '12:00'],
        ]];
    }

    public static function forSchool(int $school): array
    {
        // Legacy isolated fixtures may not migrate the Jabalia-specific settings table.
        if (!Schema::hasTable('jabalia_school_timetable_settings')) return self::defaults();
        $record = DB::table('jabalia_school_timetable_settings')->where('school_id', $school)->first();
        return $record ? [
            'weekdays' => json_decode($record->weekdays, true),
            'periods' => json_decode($record->periods, true),
        ] : self::defaults();
    }

    private function authorized(Request $request, string $organizationSlug, int $school): bool
    {
        $org = $request->attributes->get('organization');
        return $organizationSlug === 'jabalia' && ($org->slug ?? null) === 'jabalia'
            && DB::table('schools')->where('id', $school)->where('organization_id', $org->id)->exists();
    }

    public function show(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        if (!$this->authorized($request, $organizationSlug, $school))
            return response()->json(['error' => 'المدرسة غير موجودة'], 404);
        return response()->json(self::forSchool($school));
    }

    public function showTerm(Request $request, string $organizationSlug, int $school, int $term): JsonResponse
    {
        if (!$this->authorized($request, $organizationSlug, $school)
            || !($target = JabaliaBellPeriods::term($school, $term)->first())) {
            return response()->json(['error' => 'الفصل الدراسي غير موجود'], 404);
        }
        $organization = $request->attributes->get('organization');
        $campus = DB::table('schools')->find($school);
        $canEdit = $campus && JabaliaBellPeriods::editable($target) && Schema::hasTable(JabaliaBellPeriods::TABLE)
            && (bool) JabaliaTimetableOverlap::directorGrant($request->attributes->get('jwt_user'), $organization, $campus, false);
        return response()->json($this->termResponse($school, $term, $canEdit));
    }

    public function updateTerm(Request $request, string $organizationSlug, int $school, int $term): JsonResponse
    {
        if (!$this->authorized($request, $organizationSlug, $school)) {
            return response()->json(['error' => 'المدرسة غير موجودة'], 404);
        }
        $data = $request->validate([
            ...$this->periodRules(),
            'version' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'weekdays' => ['prohibited'],
        ]);
        if (!$this->ordered($data['periods'])) {
            return response()->json(['error' => 'أوقات الحصص غير مرتبة أو متداخلة'], 422);
        }
        if (!Schema::hasTable(JabaliaBellPeriods::TABLE)) {
            return response()->json(['error' => 'إعدادات الفصل الدراسي غير متاحة بعد'], 503);
        }
        $organization = $request->attributes->get('organization');
        return DB::transaction(function () use ($request, $school, $term, $data, $organization) {
            $org = DB::table('organizations')->where('id', $organization->id)->lockForUpdate()->first();
            $campus = DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            if (!$org || !$campus || !JabaliaTimetableOverlap::directorGrant($request->attributes->get('jwt_user'), $org, $campus)) {
                return response()->json(['error' => 'تعديل أوقات الفصل متاح لمدير المدرسة المعيّن فقط'], 403);
            }
            $target = JabaliaBellPeriods::term($school, $term)->lockForUpdate()->first();
            if (!$target) return response()->json(['error' => 'الفصل الدراسي غير موجود'], 404);
            if (!JabaliaBellPeriods::editable($target)) {
                return response()->json(['error' => 'أوقات الفصول السابقة متاحة للقراءة فقط'], 409);
            }
            $resolved = JabaliaBellPeriods::resolve($school, $term);
            if (!hash_equals(JabaliaBellPeriods::version($resolved), $data['version'])) {
                return response()->json(['code' => 'semester_bells_stale', 'error' => 'تغيّرت إعدادات الدوام. حدّث الصفحة قبل المحاولة مجدداً.'], 409);
            }
            // Days remain school-wide for daily roll and consecutive-absence alerts.
            $settings = ['weekdays' => $resolved['settings']['weekdays'], 'periods' => $data['periods']];
            foreach (DB::table('timetable_entries')->where('school_id', $school)->where('academic_term_id', $term)
                ->cursor() as $entry) {
                if (!JabaliaBellPeriods::preservesSlot($entry, $settings)) {
                    return response()->json(['code' => 'semester_bells_saved_slots', 'error' => 'لا يمكن تغيير أو حذف وقت حصة مستخدمة في جدول هذا الفصل.'], 409);
                }
            }
            $capacity = count($settings['weekdays']) * count($settings['periods']);
            if (JabaliaBellPeriods::maxQuota($school, (int) $target->academic_year_id) > $capacity) {
                return response()->json(['code' => 'semester_bells_quota_capacity', 'error' => 'عدد الفترات الجديد لا يكفي للنصاب الأسبوعي المحفوظ.'], 409);
            }
            DB::table(JabaliaBellPeriods::TABLE)->upsert([
                ['academic_term_id' => $term, 'periods' => json_encode($data['periods'], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now()],
            ], ['academic_term_id'], ['periods', 'updated_at']);
            return response()->json($this->termResponse($school, $term, true));
        }, 3);
    }

    private function termResponse(int $school, int $term, bool $canEdit): array
    {
        $resolved = JabaliaBellPeriods::resolve($school, $term);
        return [...$resolved, 'term_id' => $term, 'can_edit' => $canEdit, 'version' => JabaliaBellPeriods::version($resolved)];
    }

    private function periodRules(): array
    {
        return [
            'periods' => ['required', 'array', 'list', 'min:1', 'max:10'],
            'periods.*' => ['required', 'array:starts_at,ends_at'],
            'periods.*.starts_at' => ['required', 'date_format:H:i'],
            'periods.*.ends_at' => ['required', 'date_format:H:i'],
        ];
    }

    private function ordered(array $periods): bool
    {
        $previous = null;
        foreach ($periods as $period) {
            if ($period['ends_at'] <= $period['starts_at']
                || ($previous !== null && $period['starts_at'] < $previous)) return false;
            $previous = $period['ends_at'];
        }
        return true;
    }

    public function update(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        if (!$this->authorized($request, $organizationSlug, $school))
            return response()->json(['error' => 'المدرسة غير موجودة'], 404);

        $data = $request->validate([
            'weekdays' => ['required', 'array', 'list', 'min:1', 'max:7'],
            'weekdays.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            ...$this->periodRules(),
        ]);
        if (!$this->ordered($data['periods'])) {
            return response()->json(['error' => 'أوقات الحصص غير مرتبة أو متداخلة'], 422);
        }
        $data['weekdays'] = array_map('intval', $data['weekdays']);

        return DB::transaction(function () use ($school, $data) {
            DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            $customized = Schema::hasTable(JabaliaBellPeriods::TABLE);
            $ownTimes = $customized ? DB::table(JabaliaBellPeriods::TABLE.' as bell')
                ->join('academic_terms as term', 'term.id', '=', 'bell.academic_term_id')
                ->join('academic_years as y', 'y.id', '=', 'term.academic_year_id')
                ->where('y.school_id', $school)->pluck('bell.academic_term_id')->flip() : collect();
            $existing = DB::table('timetable_entries')->where('school_id', $school)->get();
            foreach ($existing as $entry) {
                if (!JabaliaBellPeriods::preservesSlot($entry, $data, $ownTimes->has($entry->academic_term_id ?? null))) {
                    return response()->json(['error' => 'توجد حصص حالية تتعارض مع المواعيد الجديدة؛ عدّل الجدول أولًا'], 409);
                }
            }
            if ($ownTimes->isNotEmpty()) {
                $years = DB::table('academic_years')->where('school_id', $school)
                    ->where('ends_on', '>=', JabaliaTimetableScope::today())->pluck('id');
                foreach ($years as $year) {
                    $capacity = JabaliaBellPeriods::quotaCapacity((int) $year, $data, onlyIfCustomized: true);
                    if ($capacity !== null && JabaliaBellPeriods::maxQuota($school, (int) $year) > $capacity) {
                        return response()->json(['error' => 'أوقات الدوام لا تكفي للنصاب المحفوظ في أحد الفصول'], 409);
                    }
                }
            }

            DB::table('jabalia_school_timetable_settings')->updateOrInsert(
                ['school_id' => $school],
                ['weekdays' => json_encode($data['weekdays']),
                 'periods' => json_encode($data['periods']),
                 'updated_at' => now()]
            );
            return response()->json(['settings' => $data]);
        });
    }
}
