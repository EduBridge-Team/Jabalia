<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->foreignId('academic_term_id')->nullable()->constrained('academic_terms');
        });

        // PostgreSQL and SQLite both treat NULLs as distinct in a normal
        // unique index. Keep the old uniqueness guarantee for legacy rows.
        DB::statement('CREATE UNIQUE INDEX uq_timetable_term_section_slot ON timetable_entries
            (section_id, COALESCE(academic_term_id, 0), weekday, period_number)');
        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->dropUnique('uq_timetable_section_slot');
            $table->index(['school_id', 'academic_year_id', 'academic_term_id'], 'idx_timetable_academic_scope');
        });
    }

    public function down(): void
    {
        if (DB::table('timetable_entries')->whereNotNull('academic_term_id')->exists()) {
            throw new RuntimeException('Cannot remove semester scope while semester timetable rows exist.');
        }

        Schema::table('timetable_entries', function (Blueprint $table) {
            $table->unique(['section_id', 'weekday', 'period_number'], 'uq_timetable_section_slot');
            $table->dropIndex('idx_timetable_academic_scope');
            $table->dropIndex('uq_timetable_term_section_slot');
            $table->dropForeign(['academic_term_id']);
            $table->dropColumn('academic_term_id');
        });
    }
};
