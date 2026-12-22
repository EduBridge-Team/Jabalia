<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Director-only student health notes (docs/JABALIA_HEALTH_NOTES.md).
 *
 * jabalia_health_notes and jabalia_health_note_attachments hold private content.
 * Their rows must stay out of the ordinary Jabalia database backups
 * (pg_dump --exclude-table-data) and are captured only by
 * deploy/jabalia-health-notes-backup.sh, whose archives expire after 30 days.
 *
 * jabalia_health_note_events is a content-free ledger (IDs, actions, keyed
 * digests) that stays in the ordinary backups, so a restored health backup can
 * be reconciled against later edits and deletions. jabalia_health_note_guard
 * holds the restore lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabalia_health_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('child_id')->constrained('children')->restrictOnDelete();
            $table->text('body');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('needs_review')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'school_id', 'child_id'], 'jabalia_health_notes_student_index');
        });

        Schema::create('jabalia_health_note_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('jabalia_health_notes')->restrictOnDelete();
            $table->string('storage_path', 191)->unique();
            $table->string('mime_type', 64);
            $table->unsignedInteger('file_size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('jabalia_health_note_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedBigInteger('school_id')->nullable();
            // Not foreign keys: the ledger outlives deleted notes and attachments.
            $table->unsignedBigInteger('note_id')->nullable();
            $table->unsignedBigInteger('attachment_id')->nullable();
            $table->string('action', 32);
            $table->char('digest', 64)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['note_id', 'id'], 'jabalia_health_note_events_note_index');
            $table->index(['attachment_id', 'id'], 'jabalia_health_note_events_attachment_index');
        });

        Schema::create('jabalia_health_note_guard', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('locked')->default(false);
            $table->string('locked_reason', 64)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
        });
        DB::table('jabalia_health_note_guard')->insert(['id' => 1, 'locked' => false]);
    }

    public function down(): void
    {
        if (Schema::hasTable('jabalia_health_notes') && DB::table('jabalia_health_notes')->exists()) {
            throw new RuntimeException('Refusing to drop Jabalia health notes while notes exist. Back them up and remove them deliberately first.');
        }
        Schema::dropIfExists('jabalia_health_note_guard');
        Schema::dropIfExists('jabalia_health_note_events');
        Schema::dropIfExists('jabalia_health_note_attachments');
        Schema::dropIfExists('jabalia_health_notes');
    }
};
