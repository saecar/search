<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('task', 50);
            $table->string('ai_provider', 50);
            $table->string('ai_model', 50);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('candidate_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'task', 'created_at']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
