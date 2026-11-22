<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('company_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->smallInteger('skor');
            $table->string('label', 20);
            $table->text('alasan');
            $table->string('label_override', 20)->nullable();
            $table->string('ai_provider')->nullable();
            $table->string('ai_model')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'company_id']);
        });

        DB::statement("ALTER TABLE company_matches ADD CONSTRAINT company_matches_label_check CHECK (label IN ('cocok', 'ragu', 'tidak_cocok'));");
        DB::statement("ALTER TABLE company_matches ADD CONSTRAINT company_matches_label_override_check CHECK (label_override IS NULL OR label_override IN ('cocok', 'ragu', 'tidak_cocok'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_matches');
    }
};
