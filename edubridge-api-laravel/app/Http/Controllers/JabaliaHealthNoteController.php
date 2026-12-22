<?php

namespace App\Http\Controllers;

use App\Support\JabaliaAccountPolicy;
use App\Support\JabaliaHealthNotes;
use App\Support\SchoolAdministration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Director-only student health notes (docs/JABALIA_HEALTH_NOTES.md).
 *
 * Only the currently appointed director of the Jabalia school may create,
 * read, edit or remove notes and their attachments. Teachers, families and
 * other directors are refused. Admission medical files are separate and
 * unaffected. Every write and attachment download is recorded in the
 * content-free ledger, inside the same transaction.
 */
class JabaliaHealthNoteController extends Controller
{
    private const LOCKED = 'الملاحظات الصحية مقفلة بعد استعادة نسخة احتياطية حتى تكتمل المطابقة.';

    private const STORE_FAILED = 'تعذّر حفظ الملاحظة الصحية.';

    private const STALE = 'تغيّرت الملاحظة منذ فتحها. حدّث الصفحة ثم أعد المحاولة.';

    private function reply(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }

    /** @return array{0:int,1:int,2:object} organization, actor, school */
    private function director(Request $request, string $slug, bool $lock = false): array
    {
        abort_unless(JabaliaHealthNotes::enabled(), 404);
        $tenant = $request->attributes->get('organization');
        $actor = $request->attributes->get('jwt_user');
        abort_unless($slug === config('jabalia.organization_slug') && ($tenant->slug ?? null) === $slug
            && ($actor->role ?? null) === JabaliaAccountPolicy::DIRECTOR_ROLE && ($actor->id ?? null), 403);

        $org = DB::table('organizations')->where('id', $tenant->id)->where('slug', $slug)->where('is_active', true);
        abort_unless(($lock ? $org->lockForUpdate() : $org)->first(), 403);
        $membership = DB::table('organization_user')->where('organization_id', $tenant->id)->where('user_id', $actor->id)
            ->where('is_active', true)->whereIn('role', config('jabalia.director_membership_roles'));
        abort_unless(($lock ? $membership->lockForUpdate() : $membership)->first(), 403);

        $school = SchoolAdministration::directorSchool($request, $lock);
        abort_unless($school && (int) $school->organization_id === (int) $tenant->id
            && DB::table('school_management_assignments')->where('school_id', $school->id)->where('user_id', $actor->id)
                ->where('role', 'director')->whereNull('ends_at')->where('starts_at', '<=', now())->exists(), 404);

        $guard = JabaliaHealthNotes::guard($lock);
        abort_if(!$guard || $guard->locked, Response::HTTP_LOCKED, self::LOCKED);

        return [(int) $tenant->id, (int) $actor->id, $school];
    }

    /** Students who have ever been enrolled in the director's school. */
    private function students(int $org, int $school): Builder
    {
        return DB::table('children as child')->where('child.organization_id', $org)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('student_enrollments as enrollment')
                ->join('sections as section', 'section.id', '=', 'enrollment.section_id')
                ->join('grades as grade', 'grade.id', '=', 'section.grade_id')
                ->whereColumn('enrollment.child_id', 'child.id')->where('grade.school_id', $school));
    }

    private function note(int $org, int $school, int $note, bool $lock = false): ?object
    {
        $query = DB::table('jabalia_health_notes')->where('id', $note)
            ->where('organization_id', $org)->where('school_id', $school);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function body(Request $request): string
    {
        $max = (int) config('jabalia.health_notes.max_body_length', 2000);
        $data = $request->validate([
            'body' => ['required', 'string', "max:$max"],
        ]);
        $body = trim(str_replace("\r\n", "\n", $data['body']));
        abort_if(mb_strlen($body) < 2, 422, 'اكتب نص الملاحظة الصحية.');

        return $body;
    }

    /** Run a write, hiding database errors whose bindings may hold private text. */
    private function write(callable $callback): JsonResponse
    {
        try {
            return DB::transaction($callback, 3);
        } catch (QueryException) {
            return $this->reply(['error' => self::STORE_FAILED], 503);
        }
    }

    public function index(Request $request, string $organizationSlug): JsonResponse
    {
        [$org, , $school] = $this->director($request, $organizationSlug);
        $filters = $request->validate(['student_id' => ['nullable', 'integer', 'min:1']]);

        $active = DB::table('student_enrollments as enrollment')
            ->join('sections as section', 'section.id', '=', 'enrollment.section_id')
            ->join('grades as grade', 'grade.id', '=', 'section.grade_id')
            ->where('grade.school_id', $school->id)->where('enrollment.status', 'active')->whereNull('enrollment.left_on')
            ->select('enrollment.child_id');
        $counts = DB::table('jabalia_health_notes')->where('organization_id', $org)->where('school_id', $school->id)
            ->groupBy('child_id')->selectRaw('child_id, count(*) as notes_count, max(case when needs_review then 1 else 0 end) as review_count')
            ->get()->keyBy('child_id');
        $students = $this->students($org, (int) $school->id)
            ->where(fn ($query) => $query->whereIn('child.id', $active)->orWhereIn('child.id', $counts->keys()->all()))
            ->orderBy('child.name')->orderBy('child.id')->get(['child.id', 'child.name'])
            ->map(fn ($child) => ['id' => $child->id, 'name' => $child->name,
                'notes_count' => (int) ($counts[$child->id]->notes_count ?? 0),
                'needs_review' => (int) ($counts[$child->id]->review_count ?? 0) > 0]);

        $notes = null;
        if (isset($filters['student_id'])) {
            abort_unless($this->students($org, (int) $school->id)->where('child.id', $filters['student_id'])->exists(), 404);
            $rows = DB::table('jabalia_health_notes as note')
                ->join('users as author', 'author.id', '=', 'note.updated_by')
                ->where('note.organization_id', $org)->where('note.school_id', $school->id)
                ->where('note.child_id', $filters['student_id'])
                ->orderByDesc('note.updated_at')->orderByDesc('note.id')
                ->get(['note.id', 'note.body', 'note.version', 'note.needs_review', 'note.created_at', 'note.updated_at',
                    'author.name as updated_by_name']);
            $files = DB::table('jabalia_health_note_attachments')->whereIn('note_id', $rows->pluck('id'))
                ->orderBy('id')->get(['id', 'note_id', 'mime_type', 'file_size', 'created_at'])->groupBy('note_id');
            $notes = $rows->map(fn ($note) => [...(array) $note, 'needs_review' => (bool) $note->needs_review,
                'attachments' => ($files[$note->id] ?? collect())->map(fn ($file) => [
                    'id' => $file->id, 'mime_type' => $file->mime_type, 'file_size' => $file->file_size, 'created_at' => $file->created_at,
                ])->values()])->values();
        }

        return $this->reply([
            'school_name' => $school->name, 'students' => $students, 'notes' => $notes,
            'limits' => [
                'max_body_length' => (int) config('jabalia.health_notes.max_body_length'),
                'max_attachments_per_note' => (int) config('jabalia.health_notes.max_attachments_per_note'),
                'max_attachment_kilobytes' => (int) config('jabalia.health_notes.max_attachment_kilobytes'),
            ],
        ]);
    }

    public function store(Request $request, string $organizationSlug): JsonResponse
    {
        $this->director($request, $organizationSlug);
        $request->validate([
            'student_id' => ['required', 'integer', 'min:1'],
            'organization_id' => ['prohibited'], 'school_id' => ['prohibited'], 'created_by' => ['prohibited'],
        ]);
        $body = $this->body($request);

        return $this->write(function () use ($request, $organizationSlug, $body) {
            [$org, $actor, $school] = $this->director($request, $organizationSlug, true);
            $student = (int) $request->input('student_id');
            abort_unless($this->students($org, (int) $school->id)->where('child.id', $student)->exists(), 404);
            $id = DB::table('jabalia_health_notes')->insertGetId([
                'organization_id' => $org, 'school_id' => $school->id, 'child_id' => $student, 'body' => $body,
                'version' => 1, 'needs_review' => false, 'created_by' => $actor, 'updated_by' => $actor,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            JabaliaHealthNotes::record('created', $org, (int) $school->id, $id, null, JabaliaHealthNotes::digest($body), $actor);

            return $this->reply(['note_id' => $id, 'version' => 1], 201);
        });
    }

    public function update(Request $request, string $organizationSlug, int $note): JsonResponse
    {
        $this->director($request, $organizationSlug);
        $version = (int) $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
        $body = $this->body($request);

        return $this->write(function () use ($request, $organizationSlug, $note, $version, $body) {
            [$org, $actor, $school] = $this->director($request, $organizationSlug, true);
            $row = $this->note($org, (int) $school->id, $note, true);
            abort_unless($row, 404);
            if ((int) $row->version !== $version) {
                return $this->reply(['error' => self::STALE], 409);
            }
            DB::table('jabalia_health_notes')->where('id', $row->id)->update([
                'body' => $body, 'version' => $version + 1, 'needs_review' => false,
                'updated_by' => $actor, 'updated_at' => now(),
            ]);
            JabaliaHealthNotes::record('updated', $org, (int) $school->id, $row->id, null, JabaliaHealthNotes::digest($body), $actor);

            return $this->reply(['note_id' => $row->id, 'version' => $version + 1]);
        });
    }

    public function destroy(Request $request, string $organizationSlug, int $note): JsonResponse
    {
        $this->director($request, $organizationSlug);
        $version = (int) $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
        $paths = [];
        $response = $this->write(function () use ($request, $organizationSlug, $note, $version, &$paths) {
            [$org, $actor, $school] = $this->director($request, $organizationSlug, true);
            $row = $this->note($org, (int) $school->id, $note, true);
            abort_unless($row, 404);
            if ((int) $row->version !== $version) {
                return $this->reply(['error' => self::STALE], 409);
            }
            foreach (DB::table('jabalia_health_note_attachments')->where('note_id', $row->id)->lockForUpdate()->get() as $file) {
                JabaliaHealthNotes::record('attachment_removed', $org, (int) $school->id, $row->id, $file->id, null, $actor);
                $paths[] = $file->storage_path;
            }
            DB::table('jabalia_health_note_attachments')->where('note_id', $row->id)->delete();
            DB::table('jabalia_health_notes')->where('id', $row->id)->delete();
            JabaliaHealthNotes::record('deleted', $org, (int) $school->id, $row->id, null, null, $actor);

            return $this->reply(['removed' => true]);
        });
        if ($response->getStatusCode() === 200) {
            foreach ($paths as $path) {
                JabaliaHealthNotes::disk()->delete($path);
            }
        }

        return $response;
    }

    public function upload(Request $request, string $organizationSlug, int $note): JsonResponse
    {
        $this->director($request, $organizationSlug);
        $kilobytes = (int) config('jabalia.health_notes.max_attachment_kilobytes', 5120);
        $file = $request->validate([
            'file' => ['required', 'file', "max:$kilobytes", 'mimetypes:application/pdf,image/jpeg,image/png'],
        ])['file'];
        $accepted = JabaliaHealthNotes::inspect($file);
        if (!$accepted) {
            return $this->reply(['error' => 'الملف غير مقبول. ارفع ملف PDF بدون محتوى نشط أو صورة JPEG أو PNG.'], 422);
        }
        [$mime, $extension] = $accepted;
        $digest = JabaliaHealthNotes::digest((string) file_get_contents($file->getRealPath()));
        $path = JabaliaHealthNotes::disk()->putFileAs(JabaliaHealthNotes::directory(), $file, Str::uuid()->toString().'.'.$extension);
        if (!$path) {
            return $this->reply(['error' => self::STORE_FAILED], 503);
        }

        try {
            $response = $this->write(function () use ($request, $organizationSlug, $note, $path, $mime, $file, $digest) {
                [$org, $actor, $school] = $this->director($request, $organizationSlug, true);
                $row = $this->note($org, (int) $school->id, $note, true);
                abort_unless($row, 404);
                $limit = (int) config('jabalia.health_notes.max_attachments_per_note', 5);
                if (DB::table('jabalia_health_note_attachments')->where('note_id', $row->id)->count() >= $limit) {
                    return $this->reply(['error' => "يمكن إرفاق $limit ملفات كحد أقصى لكل ملاحظة."], 422);
                }
                $id = DB::table('jabalia_health_note_attachments')->insertGetId([
                    'note_id' => $row->id, 'storage_path' => $path, 'mime_type' => $mime,
                    'file_size' => $file->getSize(), 'uploaded_by' => $actor, 'created_at' => now(),
                ]);
                JabaliaHealthNotes::record('attachment_added', $org, (int) $school->id, $row->id, $id, $digest, $actor);

                return $this->reply(['attachment_id' => $id], 201);
            });
        } catch (\Throwable $error) {
            JabaliaHealthNotes::disk()->delete($path);
            throw $error;
        }
        if ($response->getStatusCode() !== 201) {
            JabaliaHealthNotes::disk()->delete($path);
        }

        return $response;
    }

    public function download(Request $request, string $organizationSlug, int $note, int $attachment)
    {
        [$org, $actor, $school] = $this->director($request, $organizationSlug);
        $row = DB::table('jabalia_health_note_attachments as file')
            ->join('jabalia_health_notes as note', 'note.id', '=', 'file.note_id')
            ->where('file.id', $attachment)->where('note.id', $note)
            ->where('note.organization_id', $org)->where('note.school_id', $school->id)
            ->first(['file.id', 'file.storage_path', 'file.mime_type']);
        $disk = JabaliaHealthNotes::disk();
        abort_unless($row && $disk->exists($row->storage_path), 404);
        // Fail closed: the access is recorded before the file is released.
        JabaliaHealthNotes::record('attachment_downloaded', $org, (int) $school->id, $note, $row->id, null, $actor);
        $extension = pathinfo($row->storage_path, PATHINFO_EXTENSION);

        return $disk->download($row->storage_path, "health-note-$note-{$row->id}.$extension", [
            'Content-Type' => $row->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function removeAttachment(Request $request, string $organizationSlug, int $note, int $attachment): JsonResponse
    {
        $this->director($request, $organizationSlug);
        $path = null;
        $response = $this->write(function () use ($request, $organizationSlug, $note, $attachment, &$path) {
            [$org, $actor, $school] = $this->director($request, $organizationSlug, true);
            $row = $this->note($org, (int) $school->id, $note, true);
            abort_unless($row, 404);
            $file = DB::table('jabalia_health_note_attachments')->where('id', $attachment)->where('note_id', $row->id)
                ->lockForUpdate()->first();
            abort_unless($file, 404);
            DB::table('jabalia_health_note_attachments')->where('id', $file->id)->delete();
            JabaliaHealthNotes::record('attachment_removed', $org, (int) $school->id, $row->id, $file->id, null, $actor);
            $path = $file->storage_path;

            return $this->reply(['removed' => true]);
        });
        if ($path && $response->getStatusCode() === 200) {
            JabaliaHealthNotes::disk()->delete($path);
        }

        return $response;
    }
}
