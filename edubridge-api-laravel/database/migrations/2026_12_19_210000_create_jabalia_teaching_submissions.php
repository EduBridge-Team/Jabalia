<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabalia_teaching_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->enum('kind', ['lesson_prep', 'teaching_plan']);
            // Deleting a recurring timetable slot must not delete submitted work.
            $table->foreignId('timetable_entry_id')->nullable()->constrained('timetable_entries')->nullOnDelete();
            $table->date('lesson_on')->nullable();
            $table->unsignedTinyInteger('period_number')->nullable();
            $table->foreignId('academic_term_id')->nullable()->constrained('academic_terms')->nullOnDelete();
            $table->string('term_name', 60)->nullable();
            $table->string('title', 160);
            $table->text('content');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'teacher_id', 'id'], 'jabalia_teaching_teacher_history');
            $table->index(['organization_id', 'school_id', 'approved_at', 'id'], 'jabalia_teaching_review_queue');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jabalia_teaching_submissions');
    }
};
