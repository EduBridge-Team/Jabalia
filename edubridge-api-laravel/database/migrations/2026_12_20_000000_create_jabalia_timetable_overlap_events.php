<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabalia_timetable_overlap_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('confirmation_nonce')->unique();
            // Retain confirmation history even if a user or lesson is later removed.
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('school_id')->index();
            $table->unsignedBigInteger('academic_term_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('teacher_id');
            $table->unsignedBigInteger('existing_entry_id');
            $table->unsignedBigInteger('created_entry_id');
            $table->timestamp('confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jabalia_timetable_overlap_events');
    }
};
