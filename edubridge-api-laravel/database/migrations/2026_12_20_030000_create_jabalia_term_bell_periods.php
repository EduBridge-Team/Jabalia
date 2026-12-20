<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jabalia_term_bell_periods', function (Blueprint $table) {
            $table->foreignId('academic_term_id')->primary()->constrained('academic_terms')->restrictOnDelete();
            $table->json('periods');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('jabalia_term_bell_periods')->exists()) {
            throw new RuntimeException('Retain saved term bell periods; roll back the app without removing the table.');
        }
        Schema::dropIfExists('jabalia_term_bell_periods');
    }
};
