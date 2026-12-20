<?php

namespace App\Http\Controllers;

use App\Support\JabaliaArchiveRetention;
use App\Support\JabaliaBellPeriods;
use App\Support\JabaliaTimetableOverlap;
use App\Support\JabaliaTimetableVersion;
use App\Support\JabaliaTimetableScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InstitutionTimetableController extends Controller
{
    public function index(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        if (!($tenantSchool = $this->schoolWithinTenant($request, $school))) {
            return response()->json(['error' => 'المدرسة غير موجودة'], 404);
        }

        $query = DB::table('timetable_entries as t')
            ->join('sections as s', 's.id', '=', 't.section_id')
            ->join('grades as g', 'g.id', '=', 's.grade_id')
            ->join('subjects as sub', 'sub.id', '=', 't.subject_id')
            ->leftJoin('users as u', 'u.id', '=', 't.teacher_id')
            ->where('t.school_id', $school)
            ->select('t.*', 's.name as section_name', 'g.name as grade_name', 'sub.name as subject_name', 'u.name as teacher_name')
            ->orderBy('t.weekday')->orderBy('t.period_number');

        $today = $organizationSlug === 'jabalia' ? JabaliaTimetableScope::today() : null;
        if ($today !== null) {
            // The director timetable page requests history explicitly. Older
            // schedule consumers should keep receiving one effective schedule.
            if (!$request->boolean('include_history')) {
                $query->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
                    ->whereColumn('y.school_id', 't.school_id')->where('y.is_current', true);
                JabaliaTimetableScope::effectiveOn($query, 't', $today);
            }
        }

        if ($request->filled('weekday')) {
            $query->where('t.weekday', (int) $request->query('weekday'));
        }

        $rows = $query->get();
        if ($today !== null) {
            JabaliaTimetableOverlap::markConfirmedPairs($rows, $school);
            if ($request->boolean('include_history') && JabaliaTimetableOverlap::directorGrant(
                $request->attributes->get('jwt_user'), $request->attributes->get('organization'), $tenantSchool, false
            )) {
                $editableTerms = DB::table('academic_terms as term')
                    ->join('academic_years as y', 'y.id', '=', 'term.academic_year_id')
                    ->where('y.school_id', $school)->where('y.is_current', true)
                    ->where('term.ends_on', '>=', $today)->pluck('term.academic_year_id', 'term.id');
                foreach ($rows as $row) {
                    if ($row->academic_term_id !== null && !(bool) ($row->intentional_teacher_overlap ?? false)
                        && (int) $editableTerms->get($row->academic_term_id) === (int) $row->academic_year_id) {
                        $row->edit_version = JabaliaTimetableVersion::of($row);
                    }
                }
            }
        }

        return response()->json([
            'timetable' => $rows,
            ...($today !== null ? ['today' => $today] : []),
        ]);
    }

    public function store(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        if (!$this->schoolWithinTenant($request, $school)) {
            return response()->json(['error' => 'المدرسة غير موجودة'], 404);
        }

        $data = $request->validate([
            'academic_year_id' => ['required', 'integer'],
            'academic_term_id' => ['nullable', 'integer', 'min:1'],
            'section_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'teacher_id' => ['nullable', 'integer', 'exists:users,id'],
            'weekday' => ['required', 'integer', 'min:1', 'max:7'],
            'period_number' => ['required', 'integer', 'min:1', 'max:20'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:80'],
            'teacher_overlap_confirmation' => ['nullable', 'string', 'max:8192'],
        ]);

        return $this->save($request, $school, $data);
    }

    public function update(Request $request, string $organizationSlug, int $school, int $entry): JsonResponse
    {
        if ($organizationSlug !== 'jabalia' || !$this->schoolWithinTenant($request, $school)) {
            return response()->json(['error' => 'المدرسة غير موجودة'], 404);
        }
        $data = $request->validate([
            'subject_id' => ['required', 'integer'],
            'teacher_id' => ['present', 'nullable', 'integer'],
            'weekday' => ['required', 'integer', 'min:1', 'max:7'],
            'period_number' => ['required', 'integer', 'min:1', 'max:20'],
            'room' => ['present', 'nullable', 'string', 'max:80'],
            'edit_version' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'school_id' => ['prohibited'], 'academic_year_id' => ['prohibited'],
            'academic_term_id' => ['prohibited'], 'section_id' => ['prohibited'],
            'starts_at' => ['prohibited'], 'ends_at' => ['prohibited'],
            'teacher_overlap_confirmation' => ['prohibited'],
        ]);
        $org = $request->attributes->get('organization');
        return DB::transaction(function () use ($request, $school, $entry, $data, $org) {
            $lockedOrg = DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
            $lockedSchool = DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            if (!$lockedOrg || !$lockedSchool || !JabaliaTimetableOverlap::directorGrant(
                $request->attributes->get('jwt_user'), $lockedOrg, $lockedSchool
            )) {
                return response()->json(['error' => 'التعديل متاح لمدير المدرسة المعيّن فقط'], 403);
            }
            $original = DB::table('timetable_entries')->where('school_id', $school)->where('id', $entry)->lockForUpdate()->first();
            if (!$original) {
                return response()->json(['error' => 'الحصة غير موجودة'], 404);
            }
            if (!hash_equals(JabaliaTimetableVersion::of($original), $data['edit_version'])) {
                return response()->json(['code' => 'timetable_edit_stale', 'error' => 'تغيّرت الحصة. حدّث الجدول ثم افتح التعديل من جديد.'], 409);
            }
            $term = DB::table('academic_terms as term')->join('academic_years as y', 'y.id', '=', 'term.academic_year_id')
                ->where('term.id', $original->academic_term_id)->where('y.id', $original->academic_year_id)
                ->where('y.school_id', $school)->where('y.is_current', true)->select('term.*')->lockForUpdate()->first();
            if (!$term || $term->ends_on < JabaliaTimetableScope::today()) {
                return response()->json(['error' => 'يمكن تعديل حصص فصل غير مغلق في السنة الحالية فقط'], 409);
            }
            return $this->save($request, $school, [
                ...$data,
                'academic_year_id' => (int) $original->academic_year_id,
                'academic_term_id' => (int) $original->academic_term_id,
                'section_id' => (int) $original->section_id,
            ], $original, $lockedOrg, $lockedSchool);
        }, 3);
    }

    private function save(
        Request $request, int $school, array $data, ?object $original = null,
        ?object $lockedOrg = null, ?object $lockedSchool = null
    ): JsonResponse
    {
        // A supplied interval must be complete. Older non-Jabalia clients may
        // still omit both times and use a period-number slot instead.
        if (($data['starts_at'] ?? null) === null xor ($data['ends_at'] ?? null) === null) {
            return response()->json(['error' => 'يجب تحديد وقت بداية الحصة ونهايتها معاً'], 422);
        }

        if (!$this->academicYearWithinSchool($school, (int) $data['academic_year_id'])
            || !$this->sectionWithinSchool($school, (int) $data['section_id'])
            || !$this->subjectWithinSchool($school, (int) $data['subject_id'])) {
            return response()->json(['error' => 'بيانات الجدول لا تتبع هذه المدرسة'], 422);
        }

        $sectionYear = DB::table('sections')->where('id', $data['section_id'])->value('academic_year_id');
        if ((int) $sectionYear !== (int) $data['academic_year_id']) {
            return response()->json(['error' => 'الشعبة لا تتبع السنة الدراسية المحددة'], 422);
        }

        if (!empty($data['teacher_id']) && !$this->teacherWithinOrganization($request, (int) $data['teacher_id'])) {
            return response()->json(['error' => 'المعلم لا يتبع هذه المؤسسة'], 422);
        }

        $org = $request->attributes->get('organization');
        $termId = $data['academic_term_id'] ?? null;
        if ($termId !== null && ($org->slug ?? null) !== 'jabalia') {
            return response()->json(['error' => 'الجدول الفصلي غير متاح لهذه المؤسسة'], 422);
        }

        $actor = $request->attributes->get('jwt_user');
        $write = function () use ($org, $school, $data, $termId, $actor, $request, $original, $lockedOrg, $lockedSchool) {
            // Serialize school timetable writes, including independent schools.
            // Organization-level locking also protects shared-teacher slots
            // across multiple schools in the same organization.
            if (!$original) {
                $lockedOrg = ($org->id ?? null) === null ? null
                    : DB::table('organizations')->where('id', $org->id)->lockForUpdate()->first();
                $lockedSchool = DB::table('schools')->where('id', $school)->lockForUpdate()->first();
            }
            $term = null;
            if (($org->slug ?? null) === 'jabalia') {
                $yearTerms = DB::table('academic_terms')->where('academic_year_id', $data['academic_year_id']);
                if ($termId !== null) {
                    $term = (clone $yearTerms)->where('id', $termId)->first();
                    if (!$term) {
                        return response()->json(['error' => 'الفصل الدراسي لا يتبع السنة الدراسية المحددة'], 422);
                    }
                    if ((clone $yearTerms)->where('id', '!=', $termId)
                        ->where('starts_on', '<=', $term->ends_on)->where('ends_on', '>=', $term->starts_on)->exists()) {
                        return response()->json(['error' => 'تواريخ هذا الفصل تتداخل مع فصل دراسي آخر'], 422);
                    }
                } elseif ($yearTerms->exists()) {
                    return response()->json(['error' => 'اختر الفصل الدراسي قبل إضافة حصة'], 422);
                }
            }

            // Timetable settings updates lock the school row. Read settings only
            // after taking that lock, so a concurrent update cannot invalidate
            // the slot between validation and timetable insertion.
            // Jabalia's association-confirmed standard week, with a five-period day.
            // These rules are the initial defaults; configurable institution settings follow.
            if (($org->slug ?? null) === 'jabalia') {
                $settings = JabaliaBellPeriods::resolve($school, $termId === null ? null : (int) $termId)['settings'];
                // ISO weekdays: Sunday=7, Monday=1, ..., Thursday=4.
                $weekday = (int) $data['weekday'];
                $period = (int) $data['period_number'];
                $slot = $settings['periods'][$period - 1] ?? null;
                if (!in_array($weekday, $settings['weekdays'], true) || !$slot) {
                    return response()->json(['error' => 'اليوم أو رقم الحصة خارج إعدادات المدرسة'], 422);
                }
                $start = $slot['starts_at'];
                $end = $slot['ends_at'];
                if ((!empty($data['starts_at']) && $data['starts_at'] !== $start)
                    || (!empty($data['ends_at']) && $data['ends_at'] !== $end)) {
                    return response()->json(['error' => 'وقت الحصة لا يوافق إعدادات المدرسة'], 422);
                }
                $data['starts_at'] = $start;
                $data['ends_at'] = $end;
            }

            // Check the assignment only after acquiring the organization lock.
            // Teacher transfers take the same lock before removing assignments;
            // checking earlier could admit a stale teacher into the timetable.
            $assignment = null;
            if (($org->slug ?? null) === 'jabalia' && !empty($data['teacher_id'])) {
                $assignment = DB::table('teacher_assignments')
                    ->where('section_id', $data['section_id'])
                    ->where('subject_id', $data['subject_id'])
                    ->where('teacher_id', $data['teacher_id'])->where('status', 'active')->lockForUpdate()->first();
                if (!$assignment) {
                    return response()->json(['error' => 'المعلم غير مكلّف بهذه المادة في الشعبة المحددة'], 422);
                }
            }
            if (($org->slug ?? null) === 'jabalia' && \Illuminate\Support\Facades\Schema::hasTable('jabalia_section_subject_quotas')) {
                $quota = DB::table('jabalia_section_subject_quotas')
                    ->where('section_id', $data['section_id'])->where('subject_id', $data['subject_id'])
                    ->value('weekly_periods');
                if ($quota !== null && DB::table('timetable_entries')
                    ->where('section_id', $data['section_id'])
                    ->where('academic_year_id', $data['academic_year_id'])
                    ->where('academic_term_id', $termId)
                    ->where('subject_id', $data['subject_id'])
                    ->when($original, fn ($query) => $query->where('id', '!=', $original->id))->count() >= (int) $quota) {
                    return response()->json(['error' => 'بلغت المادة عدد الحصص الأسبوعية المحدد لهذه الشعبة'], 409);
                }
            }

            if ($original) {
                $candidate = (object) [...(array) $original, ...$data];
                if (JabaliaTimetableVersion::of($candidate) === JabaliaTimetableVersion::of($original)) {
                    return response()->json(['timetable_entry' => $original]);
                }
                // Linked dated work must keep the lesson it was recorded against.
                // Both producers lock this lesson row until their write commits.
                if (DB::table('class_substitutions')->where('timetable_entry_id', $original->id)->exists()
                    || DB::table('jabalia_teaching_submissions')->where('timetable_entry_id', $original->id)->exists()) {
                    return response()->json(['code' => 'timetable_edit_linked', 'error' => 'لا يمكن تعديل حصة مرتبطة ببديل أو بتحضير محفوظ.'], 409);
                }
                JabaliaTimetableOverlap::markConfirmedPairs(collect([$original]), $school);
                if ($original->intentional_teacher_overlap ?? false) {
                    return response()->json(['error' => 'لا يمكن تعديل طرف من تداخل مؤكد بشكل منفرد'], 409);
                }
            }

            // Half-open clock intervals overlap only when existing.start < new.end
            // AND existing.end > new.start. Numbered slots are not comparable
            // across schools with independently configured bell schedules.
            // For pre-existing entries missing one/both times, retain the old
            // same-period rejection so legacy records are not silently ignored.
            $overlappingSlot = function ($query, string $alias = '') use ($data): void {
                $column = fn (string $name) => $alias === '' ? $name : $alias . '.' . $name;
                $start = $data['starts_at'] ?? null;
                $end = $data['ends_at'] ?? null;
                if ($start === null || $end === null) {
                    $query->where($column('period_number'), $data['period_number']);
                    return;
                }

                // Validated H:i strings are normalized to the stored TIME
                // precision, so an end equal to another start is not a clash.
                $startTime = $start . ':00';
                $endTime = $end . ':00';
                $query->where(function ($candidate) use ($column, $data, $startTime, $endTime) {
                    $candidate->where(function ($timed) use ($column, $startTime, $endTime) {
                        $timed->whereNotNull($column('starts_at'))
                            ->whereNotNull($column('ends_at'))
                            ->where($column('starts_at'), '<', $endTime)
                            ->where($column('ends_at'), '>', $startTime);
                    })->orWhere(function ($legacy) use ($column, $data) {
                        $legacy->where($column('period_number'), $data['period_number'])
                            ->where(function ($missing) use ($column) {
                                $missing->whereNull($column('starts_at'))
                                    ->orWhereNull($column('ends_at'));
                            });
                    });
                });
            };

            $schoolClashes = DB::table('timetable_entries')
                ->where('school_id', $school)
                ->when($original, fn ($query) => $query->where('id', '!=', $original->id))
                ->where('academic_year_id', $data['academic_year_id'])
                ->where('academic_term_id', $termId)
                ->where('weekday', $data['weekday'])
                ->where(fn ($query) => $overlappingSlot($query))
                ->where(function ($query) use ($data) {
                    $query->where('section_id', $data['section_id']);
                    if (!empty($data['teacher_id'])) {
                        $query->orWhere('teacher_id', $data['teacher_id']);
                    }
                    if (!empty($data['room'])) {
                        $query->orWhere('room', $data['room']);
                    }
                })
                ->orderBy('id')->limit(2)->get();
            $conflict = $schoolClashes->first();
            $alone = $schoolClashes->count() === 1 && $term !== null && !empty($data['teacher_id'])
                && (int) $conflict->teacher_id === (int) $data['teacher_id']
                && (int) $conflict->section_id !== (int) $data['section_id']
                && (empty($data['room']) || $data['room'] !== $conflict->room)
                && (int) $conflict->period_number === (int) $data['period_number']
                && in_array($conflict->starts_at, [$data['starts_at'], $data['starts_at'].':00'], true)
                && in_array($conflict->ends_at, [$data['ends_at'], $data['ends_at'].':00'], true);

            // Organization lock above serializes shared-teacher schedules
            // across its schools, including differing period configurations.
            if ((!$conflict || $alone) && ($org->id ?? null) !== null && !empty($data['teacher_id'])) {
                $overlapOutsideSchool = DB::table('timetable_entries as other')
                    ->join('schools as other_school', 'other_school.id', '=', 'other.school_id')
                    ->where('other_school.organization_id', $org->id)
                    ->where('other.school_id', '!=', $school)
                    ->where('other.weekday', $data['weekday'])
                    ->where(fn ($query) => $overlappingSlot($query, 'other'))
                    ->where('other.teacher_id', $data['teacher_id'])
                    // IDs are local to each school. Different schools can
                    // still have concurrent terms. A legacy row has no
                    // confirmed semester, so retain its conflict guard.
                    ->when($term !== null, fn ($query) => $query
                        ->leftJoin('academic_terms as other_term', 'other_term.id', '=', 'other.academic_term_id')
                        ->where(fn ($dates) => $dates->whereNull('other.academic_term_id')
                            ->orWhere(fn ($overlap) => $overlap
                                ->where('other_term.starts_on', '<=', $term->ends_on)
                                ->where('other_term.ends_on', '>=', $term->starts_on))))
                    ->select('other.id')
                    ->first();
                if ($overlapOutsideSchool) {
                    $conflict = $overlapOutsideSchool;
                    $alone = false;
                }
            }

            $ticket = $data['teacher_overlap_confirmation'] ?? null;
            $nonce = null;
            $context = null;
            if (!$original && $alone && $lockedOrg && $lockedSchool && $this->teacherWithinOrganization($request, (int) $data['teacher_id'])
                && ($grant = JabaliaTimetableOverlap::directorGrant($actor, $lockedOrg, $lockedSchool))) {
                $otherAssignment = DB::table('teacher_assignments')->where('section_id', $conflict->section_id)
                    ->where('subject_id', $conflict->subject_id)->where('teacher_id', $conflict->teacher_id)
                    ->where('status', 'active')->lockForUpdate()->first();
                if ($otherAssignment) {
                    $context = JabaliaTimetableOverlap::context($grant, $lockedOrg, $school, $term, $data, $conflict);
                    $context['assignment_ids'] = [(int) $assignment->id, (int) $otherAssignment->id];
                    if ($ticket === null) {
                        return JabaliaTimetableOverlap::warning($context);
                    }
                    $nonce = JabaliaTimetableOverlap::acceptedNonce($ticket, $context);
                    if ($nonce === null) {
                        return $this->staleOverlapConfirmation();
                    }
                }
            }

            if ($conflict && $nonce === null) {
                return response()->json([
                    'error' => 'يوجد تعارض في الجدول لهذه الحصة',
                    'conflict_entry_id' => $conflict->id,
                ], 409);
            }

            // A confirmation is never a regular Save, even if the clash disappeared.
            if ($ticket !== null && $nonce === null) {
                return $this->staleOverlapConfirmation();
            }

            $attributes = [
                'school_id' => $school,
                'academic_year_id' => $data['academic_year_id'],
                'academic_term_id' => $termId,
                'section_id' => $data['section_id'],
                'subject_id' => $data['subject_id'],
                'teacher_id' => $data['teacher_id'] ?? null,
                'weekday' => $data['weekday'],
                'period_number' => $data['period_number'],
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'room' => $data['room'] ?? null,
                'updated_at' => now(),
            ];
            if ($original) {
                DB::table('timetable_entries')->where('id', $original->id)->update($attributes);
                $id = $original->id;
            } else {
                $id = DB::table('timetable_entries')->insertGetId([...$attributes, 'created_at' => now()]);
            }

            $entry = DB::table('timetable_entries')->find($id);
            if ($nonce !== null) {
                JabaliaTimetableOverlap::record($nonce, $context, $id);
                $entry->intentional_teacher_overlap = true;
            }

            return response()->json(['timetable_entry' => $entry], $original ? 200 : 201);
        };
        return $original ? $write() : DB::transaction($write, 3);
    }

    private function staleOverlapConfirmation(): JsonResponse
    {
        return response()->json([
            'code' => 'teacher_overlap_confirmation_stale',
            'error' => 'انتهى التأكيد أو تغيّرت بيانات الحصة. راجع الجدول واضغط إضافة مرة أخرى.',
        ], 409);
    }

    public function destroy(Request $request, string $organizationSlug, int $school, int $entry): JsonResponse
    {
        if (!$this->schoolWithinTenant($request, $school)) {
            return response()->json(['error' => 'المدرسة غير موجودة'], 404);
        }

        return DB::transaction(function () use ($request, $school, $entry) {
            $organization = $request->attributes->get('organization');
            // Match the locking order of timetable inserts.
            if (($organization->id ?? null) !== null) {
                DB::table('organizations')->where('id', $organization->id)->lockForUpdate()->first();
            }
            DB::table('schools')->where('id', $school)->lockForUpdate()->first();

            if (($organization->slug ?? null) === config('jabalia.organization_slug') && JabaliaArchiveRetention::timetable($school, $entry)) {
                return response()->json(JabaliaArchiveRetention::ERROR, 409);
            }

            $deleted = DB::table('timetable_entries')
                ->where('id', $entry)->where('school_id', $school)->delete();
            return $deleted
                ? response()->json(['message' => 'تم حذف الحصة من الجدول'])
                : response()->json(['error' => 'الحصة غير موجودة'], 404);
        }, 3);
    }

    private function schoolWithinTenant(Request $request, int $school): ?object
    {
        $organization = $request->attributes->get('organization');
        return DB::table('schools')->where('id', $school)->where('organization_id', $organization->id)->first();
    }

    private function academicYearWithinSchool(int $school, int $id): bool
    {
        return DB::table('academic_years')->where('id', $id)->where('school_id', $school)->exists();
    }

    private function sectionWithinSchool(int $school, int $id): bool
    {
        return DB::table('sections as s')->join('grades as g', 'g.id', '=', 's.grade_id')->where('s.id', $id)->where('g.school_id', $school)->exists();
    }

    private function subjectWithinSchool(int $school, int $id): bool
    {
        return DB::table('subjects')->where('id', $id)->where('school_id', $school)->exists();
    }

    private function teacherWithinOrganization(Request $request, int $teacher): bool
    {
        if ($managed = $request->attributes->get('managed_school')) {
            return DB::table('school_internal_identities as i')->join('users as u', 'u.id', '=', 'i.user_id')
                ->where('i.school_id', $managed)->where('i.user_id', $teacher)->where('i.is_active', true)->where('u.role', 'teacher')->exists()
                || DB::table('teacher_assignments as a')->join('sections as s', 's.id', '=', 'a.section_id')
                    ->join('grades as g', 'g.id', '=', 's.grade_id')->where('g.school_id', $managed)->where('a.teacher_id', $teacher)->where('a.status', 'active')->exists();
        }

        $organization = $request->attributes->get('organization');
        // A disabled internal institution identity must not be schedulable,
        // even when its historical organization membership remains active.
        // Preserve legacy invitation-based teachers without internal identities.
        if (\Illuminate\Support\Facades\Schema::hasTable('institution_internal_identities')
            && DB::table('institution_internal_identities')
                ->where('organization_id', $organization->id)
                ->where('user_id', $teacher)
                ->where('is_active', false)->exists()) {
            return false;
        }
        return DB::table('organization_user')
            ->where('organization_id', $organization->id)
            ->where('user_id', $teacher)
            ->where('is_active', true)
            ->where('role', 'teacher')
            ->exists();
    }
}
