<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE outreach_messages DROP CONSTRAINT IF EXISTS outreach_messages_status_check;');
        DB::statement("ALTER TABLE outreach_messages ADD CONSTRAINT outreach_messages_status_check CHECK (status IN ('draft', 'queued', 'sending', 'sent', 'simulated', 'failed', 'needs_review', 'invalid'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE outreach_messages DROP CONSTRAINT IF EXISTS outreach_messages_status_check;');
        DB::statement("ALTER TABLE outreach_messages ADD CONSTRAINT outreach_messages_status_check CHECK (status IN ('draft', 'queued', 'sending', 'sent', 'failed', 'needs_review', 'invalid'));");
    }
};
