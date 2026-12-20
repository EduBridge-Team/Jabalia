<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabalia_behavior_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->foreignId('child_id')->constrained('children')->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->date('observed_on');
            $table->string('observation', 500);
            $table->timestamp('created_at');
            $table->index(['organization_id', 'school_id', 'observed_on'], 'jabalia_behavior_reports_school_date_index');
            $table->index(['school_id', 'section_id', 'observed_on'], 'jabalia_behavior_reports_section_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jabalia_behavior_reports');
    }
};
