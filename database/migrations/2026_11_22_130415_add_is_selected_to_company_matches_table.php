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
        Schema::table('company_matches', function (Blueprint $table) {
            $table->boolean('is_selected')->default(false)->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('company_matches', function (Blueprint $table) {
            $table->dropIndex(['is_selected']);
            $table->dropColumn(['is_selected']);
        });
    }
};
