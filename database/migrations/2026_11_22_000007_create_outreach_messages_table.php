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
        Schema::create('outreach_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->string('status', 20)->default('draft');
            $table->integer('attempts')->default(0);
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('dispatched_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->string('ai_provider')->nullable();
            $table->string('ai_model')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status', 'sent_at']);
        });

        DB::statement("ALTER TABLE outreach_messages ADD CONSTRAINT outreach_messages_status_check CHECK (status IN ('draft', 'queued', 'sending', 'sent', 'failed', 'needs_review'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outreach_messages');
    }
};
