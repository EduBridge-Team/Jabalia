<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAccountPolicy;
use App\Support\JabaliaStudentRoster;
use App\Support\SchoolAdministration;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;

class JabaliaStudentRosterController extends Controller
{
    private const PREVIEW_TTL = 600;

    private function director(Request $request, string $slug, int $school, bool $lock = false): array
    {
        $organization = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        abort_unless($slug === config('jabalia.organization_slug') && ($organization->slug ?? null) === $slug
            && ($actor->role ?? null) === JabaliaAccountPolicy::DIRECTOR_ROLE && ($actor->id ?? null), 403);
        $scope = SchoolAdministration::directorSchool($request, $lock);
        $member = DB::table('organization_user')->where('organization_id', $organization->id)->where('user_id', $actor->id)
            ->where('is_active', true)->whereIn('role', ['owner', 'admin', 'school_admin']);
        abort_unless(($lock ? $member->lockForUpdate() : $member)->first(), 403);
        abort_unless((int) ($scope->id ?? 0) === $school && (int) $scope->organization_id === (int) $organization->id
            && DB::table('school_management_assignments')->where('school_id', $school)->where('user_id', $actor->id)
                ->where('role', 'director')->whereNull('ends_at')->where('starts_at', '<=', now())->exists(), 403);

        return [(int) $organization->id, (int) $actor->id];
    }

    public function preview(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        [$organization, $actor] = $this->director($request, $organizationSlug, $school);
        $data = $request->validate([
            'year_id' => ['required', 'integer', 'min:1'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:row,national_id,section_id'],
            'rows.*.row' => ['required', 'integer', 'min:2', 'max:101', 'distinct'],
            'rows.*.national_id' => ['required', 'string', 'regex:/\A[0-9]{1,30}\z/'],
            'rows.*.section_id' => ['required', 'integer', 'min:1'],
        ]);
        $year = JabaliaStudentRoster::currentYear($school, (int) $data['year_id']);
        abort_unless($year, 422, 'اختر السنة الدراسية الحالية في هذه المدرسة.');

        try {
            $results = JabaliaStudentRoster::inspect($organization, $school, $year, $data['rows']);
        } catch (QueryException) {
            // Database exception messages can contain bound national IDs. Do not echo or log them.
            return response()->json(['error' => 'تعذرت معاينة الكشف.'], 503, ['Cache-Control' => 'private, no-store']);
        }

        $sources = array_column($data['rows'], null, 'row');
        $eligible = [];
        foreach ($results as $result) {
            if ($result['status'] === 'eligible') {
                $eligible[] = $sources[$result['row']] + [
                    'child_id' => $result['child_id'], 'approval_id' => $result['approval_id'], 'approval_version' => $result['approval_version'],
                ];
            }
        }
        $ticket = $eligible ? Crypt::encryptString(json_encode([
            'purpose' => 'jabalia-student-roster-v1', 'organization' => $organization, 'actor' => $actor,
            'school' => $school, 'year' => (int) $year->id, 'expires' => now()->getTimestamp() + self::PREVIEW_TTL, 'rows' => $eligible,
        ], JSON_THROW_ON_ERROR)) : null;

        return $this->response(['rows' => array_map(fn ($result) => ['row' => $result['row'], 'status' => $result['status']], $results), 'preview_token' => $ticket]);
    }

    public function approve(Request $request, string $organizationSlug, int $school): JsonResponse
    {
        $this->director($request, $organizationSlug, $school);
        $data = $request->validate(['preview_token' => ['required', 'string', 'max:44000']]);
        try {
            $ticket = json_decode(Crypt::decryptString($data['preview_token']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(422, 'أعد معاينة الكشف قبل الاعتماد.');
        }
        abort_unless(is_array($ticket) && ($ticket['purpose'] ?? null) === 'jabalia-student-roster-v1', 422, 'أعد معاينة الكشف قبل الاعتماد.');

        try {
            return DB::transaction(function () use ($request, $organizationSlug, $school, $ticket) {
                // The verified identity, admissions and capacity reads form one serializable operation.
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
                }
                [$organization, $actor] = $this->director($request, $organizationSlug, $school, true);
                abort_unless($ticket['organization'] === $organization && $ticket['school'] === $school && $ticket['actor'] === $actor, 403);
                abort_unless($ticket['expires'] > now()->getTimestamp(), 409, 'انتهت صلاحية المعاينة. أعد معاينة الكشف.');
                $year = JabaliaStudentRoster::currentYear($school, $ticket['year'], true);
                abort_unless($year, 409, 'تغيّرت السنة الدراسية. أعد معاينة الكشف.');
                $rows = $ticket['rows'];
                // Match the lock order used by the ordinary enrollment path.
                DB::table('children')->whereIn('id', array_column($rows, 'child_id'))->orderBy('id')->lockForUpdate()->get(['id']);
                DB::table('sections')->whereIn('id', array_column($rows, 'section_id'))->orderBy('id')->lockForUpdate()->get(['id']);
                $checked = JabaliaStudentRoster::inspect($organization, $school, $year, $rows, true);
                $results = [];
                foreach ($checked as $index => $result) {
                    $row = $rows[$index];
                    abort_unless(($result['child_id'] ?? null) === $row['child_id'], 409, 'تغيّر الكشف. أعد المعاينة قبل الاعتماد.');
                    if ($result['status'] === 'already_present') {
                        $results[] = ['row' => $row['row'], 'status' => 'already_present'];

                        continue;
                    }
                    abort_unless($result['status'] === 'eligible' && $result['approval_id'] === $row['approval_id']
                        && $result['approval_version'] === $row['approval_version'], 409, 'تغيّر الكشف. أعد المعاينة قبل الاعتماد.');
                    DB::table('student_enrollments')->insert([
                        'section_id' => $row['section_id'], 'child_id' => $row['child_id'], 'status' => 'active',
                        'enrolled_on' => CarbonImmutable::today('Asia/Hebron')->toDateString(), 'left_on' => null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $results[] = ['row' => $row['row'], 'status' => 'imported'];
                }

                return $this->response(['rows' => $results]);
            }, 3);
        } catch (QueryException) {
            // Database exception messages may include personal values. Report only an opaque conflict.
            return $this->response(['error' => 'لم يُعتمد الكشف. أعد المعاينة قبل المحاولة.'], 409);
        }
    }

    private function response(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'private, no-store']);
    }
}
