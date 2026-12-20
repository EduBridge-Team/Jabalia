<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabalia_term_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('academic_term_id')->constrained('academic_terms')->restrictOnDelete();
            $table->foreignId('child_id')->constrained('children')->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            // Whole marks only. Null is an unentered mark, not a zero.
            $table->unsignedTinyInteger('monthly_one')->nullable();
            $table->unsignedTinyInteger('midterm')->nullable();
            $table->unsignedTinyInteger('monthly_two')->nullable();
            $table->unsignedTinyInteger('final_exam')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['section_id', 'academic_term_id', 'subject_id', 'child_id'], 'jabalia_term_marks_student_subject_unique');
            $table->index(['school_id', 'section_id', 'academic_term_id', 'child_id'], 'jabalia_term_marks_review_scope_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jabalia_term_marks');
    }
};
