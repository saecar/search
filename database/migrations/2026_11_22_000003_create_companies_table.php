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
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('email')->unique();
            $table->string('bidang')->nullable();
            $table->text('deskripsi')->nullable();
            $table->text('alamat')->nullable();
            $table->string('website')->nullable();
            $table->string('source', 20)->default('portal');
            $table->string('status', 20)->default('pending');
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_source_check CHECK (source IN ('excel', 'portal'));");
        DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_status_check CHECK (status IN ('pending', 'verified', 'rejected'));");

        // GIN trigram indexes for fast ILIKE search
        DB::statement('CREATE INDEX companies_nama_trgm_idx ON companies USING gin (nama gin_trgm_ops);');
        DB::statement('CREATE INDEX companies_bidang_trgm_idx ON companies USING gin (bidang gin_trgm_ops);');
        DB::statement('CREATE INDEX companies_status_idx ON companies (status);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
