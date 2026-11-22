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
        Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('judul');
            $table->text('deskripsi')->nullable();
            $table->integer('kuota')->default(1);
            $table->jsonb('skills_dicari')->default('[]');
            $table->boolean('aktif')->default(true);
            $table->timestampsTz();
        });

        DB::statement('CREATE INDEX job_openings_skills_dicari_gin_idx ON job_openings USING gin (skills_dicari);');
        DB::statement('CREATE INDEX job_openings_company_id_aktif_idx ON job_openings (company_id, aktif);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_openings');
    }
};
