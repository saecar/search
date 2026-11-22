<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('cv_scan_status')->default('idle')->index();
            $table->jsonb('cv_scan_result')->nullable();
            $table->string('ai_provider')->nullable();
            $table->string('ai_model')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex(['cv_scan_status']);
            $table->dropColumn(['cv_scan_status', 'cv_scan_result', 'ai_provider', 'ai_model']);
        });
    }
};
