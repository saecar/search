<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outreach_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('outreach_messages', 'dispatched_at')) {
                $table->timestampTz('dispatched_at')->nullable()->after('queued_at');
            }
        });

        DB::statement('ALTER TABLE outreach_messages DROP CONSTRAINT IF EXISTS outreach_messages_status_check;');
        DB::statement("ALTER TABLE outreach_messages ADD CONSTRAINT outreach_messages_status_check CHECK (status IN ('draft', 'queued', 'sending', 'sent', 'failed', 'needs_review'));");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE outreach_messages DROP CONSTRAINT IF EXISTS outreach_messages_status_check;');
        DB::statement("ALTER TABLE outreach_messages ADD CONSTRAINT outreach_messages_status_check CHECK (status IN ('draft', 'queued', 'sent', 'failed'));");

        Schema::table('outreach_messages', function (Blueprint $table) {
            if (Schema::hasColumn('outreach_messages', 'dispatched_at')) {
                $table->dropColumn('dispatched_at');
            }
        });
    }
};
