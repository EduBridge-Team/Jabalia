<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabalia_exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_term_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->date('exam_date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedInteger('version')->default(1);
            $table->index(['school_id', 'section_id', 'academic_term_id', 'exam_date', 'starts_at'], 'jabalia_exams_listing');
            $table->index(['section_id', 'exam_date', 'starts_at'], 'jabalia_exams_overlap_lookup');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('jabalia_exams') && DB::table('jabalia_exams')->exists()) {
            throw new RuntimeException('Refusing to discard the saved Jabalia exam schedule.');
        }
        Schema::dropIfExists('jabalia_exams');
    }
};
