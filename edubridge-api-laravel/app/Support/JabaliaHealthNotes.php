<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Ledger, restore lock and upload checks for director-only health notes.
 * See docs/JABALIA_HEALTH_NOTES.md. Nothing here ever logs or returns note
 * text, file names or file contents.
 */
class JabaliaHealthNotes
{
    public const NOTE_ACTIONS = ['created', 'updated', 'deleted'];

    public const ATTACHMENT_ACTIONS = ['attachment_added', 'attachment_removed'];

    /** File signatures accepted for attachments, keyed by the stored MIME type. */
    private const SIGNATURES = [
        'application/pdf' => ['%PDF-', 'pdf'],
        'image/jpeg' => ["\xFF\xD8\xFF", 'jpg'],
        'image/png' => ["\x89PNG\r\n\x1A\n", 'png'],
    ];

    /** Active PDF features a note attachment has no reason to carry. */
    private const PDF_ACTIVE_CONTENT = '#/(JavaScript|JS|Launch|EmbeddedFiles?|RichMedia|XFA|SubmitForm|ImportData)\b#';

    public static function enabled(): bool
    {
        return config('jabalia.health_notes.enabled') === true;
    }

    public static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk('local');
    }

    public static function directory(): string
    {
        return (string) config('jabalia.health_notes.storage_directory', 'jabalia-health-notes');
    }

    /** Keyed digest so the ledger can detect changes without storing or exposing content. */
    public static function digest(string $content): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('APP_KEY is required for the health note ledger.');
        }

        return hash_hmac('sha256', $content, 'jabalia-health-notes|'.$key);
    }

    public static function record(string $action, ?int $org, ?int $school, ?int $note, ?int $attachment, ?string $digest, ?int $actor): void
    {
        DB::table('jabalia_health_note_events')->insert([
            'organization_id' => $org, 'school_id' => $school, 'note_id' => $note, 'attachment_id' => $attachment,
            'action' => $action, 'digest' => $digest, 'actor_id' => $actor, 'occurred_at' => now(),
        ]);
    }

    public static function guard(bool $lock = false): ?object
    {
        $query = DB::table('jabalia_health_note_guard')->where('id', 1);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public static function locked(): bool
    {
        // A missing guard row is treated as locked: fail closed.
        return (bool) (self::guard()?->locked ?? true);
    }

    /**
     * Validate the bytes of an uploaded attachment. Returns [mime, extension]
     * or null when the file is not an accepted, inert PDF/JPEG/PNG.
     */
    public static function inspect(UploadedFile $file): ?array
    {
        $path = $file->getRealPath();
        if (!$path || !is_file($path)) {
            return null;
        }
        $mime = $file->getMimeType();
        if (!isset(self::SIGNATURES[$mime])) {
            return null;
        }
        [$signature, $extension] = self::SIGNATURES[$mime];
        $head = (string) file_get_contents($path, false, null, 0, 16);
        if (!str_starts_with($head, $signature)) {
            return null;
        }
        if ($mime === 'application/pdf') {
            $bytes = (string) file_get_contents($path);
            if (preg_match(self::PDF_ACTIVE_CONTENT, $bytes) === 1 || !str_contains(substr($bytes, -1024), '%%EOF')) {
                return null;
            }
        } else {
            $image = @getimagesize($path);
            if (!$image || ($image['mime'] ?? null) !== $mime || $image[0] < 1 || $image[1] < 1 || $image[0] > 10000 || $image[1] > 10000) {
                return null;
            }
        }

        return [$mime, $extension];
    }

    /**
     * Reconcile restored health notes against the ledger, then lift the
     * restore lock. Returns aggregate counts only.
     *
     * - A note or attachment whose latest ledger event is a deletion is removed again.
     * - A note whose text differs from its latest recorded digest, or that has no
     *   ledger history, is marked for director review.
     * - An attachment row without a file, or without ledger history, is removed and
     *   its note marked for review. Files with no row are deleted.
     * - Notes recorded after the backup was captured cannot be recovered; they are counted.
     */
    public static function reconcile(): array
    {
        $counts = ['notes_checked' => 0, 'notes_removed' => 0, 'notes_marked_for_review' => 0,
            'notes_not_in_backup' => 0, 'attachments_removed' => 0, 'attachments_missing_file' => 0, 'orphan_files_removed' => 0];
        $disk = self::disk();
        $paths = [];

        DB::transaction(function () use (&$counts, &$paths, $disk) {
            self::guard(true);
            $notes = self::latest('note_id', self::NOTE_ACTIONS);
            $attachments = self::latest('attachment_id', self::ATTACHMENT_ACTIONS);
            $review = [];

            foreach (DB::table('jabalia_health_notes')->orderBy('id')->lockForUpdate()->get() as $note) {
                $counts['notes_checked']++;
                $event = $notes[$note->id] ?? null;
                if ($event && $event->action === 'deleted') {
                    $rows = DB::table('jabalia_health_note_attachments')->where('note_id', $note->id)->get(['id', 'storage_path']);
                    foreach ($rows as $row) {
                        $paths[] = $row->storage_path;
                        $counts['attachments_removed']++;
                    }
                    DB::table('jabalia_health_note_attachments')->where('note_id', $note->id)->delete();
                    DB::table('jabalia_health_notes')->where('id', $note->id)->delete();
                    $counts['notes_removed']++;
                } elseif (!$event || !hash_equals((string) $event->digest, self::digest($note->body))) {
                    $review[$note->id] = true;
                }
            }

            foreach (DB::table('jabalia_health_note_attachments')->orderBy('id')->lockForUpdate()->get() as $row) {
                $event = $attachments[$row->id] ?? null;
                $missingFile = !$disk->exists($row->storage_path);
                if (!$event || $event->action === 'attachment_removed' || $missingFile) {
                    DB::table('jabalia_health_note_attachments')->where('id', $row->id)->delete();
                    $paths[] = $row->storage_path;
                    if ($missingFile) {
                        $counts['attachments_missing_file']++;
                    } else {
                        $counts['attachments_removed']++;
                    }
                    if (!$event || $missingFile) {
                        $review[$row->note_id] = true;
                    }
                }
            }

            $present = DB::table('jabalia_health_notes')->pluck('id')->flip();
            foreach ($notes as $id => $event) {
                if ($event->action !== 'deleted' && !isset($present[$id])) {
                    $counts['notes_not_in_backup']++;
                }
            }
            $review = array_keys(array_intersect_key($review, $present->all()));
            if ($review) {
                DB::table('jabalia_health_notes')->whereIn('id', $review)->update(['needs_review' => true]);
            }
            $counts['notes_marked_for_review'] = count($review);

            self::record('reconciled', null, null, null, null, null, null);
            DB::table('jabalia_health_note_guard')->where('id', 1)->update([
                'locked' => false, 'locked_reason' => null, 'reconciled_at' => now(),
            ]);
        });

        foreach (array_unique($paths) as $path) {
            $disk->delete($path);
        }
        $known = DB::table('jabalia_health_note_attachments')->pluck('storage_path')->flip();
        foreach ($disk->allFiles(self::directory()) as $file) {
            if (!isset($known[$file])) {
                $disk->delete($file);
                $counts['orphan_files_removed']++;
            }
        }

        return $counts;
    }

    /** Latest ledger event per note or attachment ID for the given actions. */
    private static function latest(string $key, array $actions): array
    {
        $latest = [];
        DB::table('jabalia_health_note_events')->whereIn('action', $actions)->whereNotNull($key)
            ->orderBy('id')->select(['id', $key, 'action', 'digest'])
            ->each(function ($event) use (&$latest, $key) {
                $latest[(int) $event->{$key}] = $event;
            });

        return $latest;
    }
}
