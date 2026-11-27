<?php

namespace App\Console\Commands;

use App\Models\OutreachMessage;
use Illuminate\Console\Command;

class RequeueSimulatedOutreachCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'outreach:requeue-simulated
                            {--user-id= : Only requeue simulated outreach messages belonging to this user ID}
                            {--id=* : Only requeue specific outreach message IDs if currently simulated}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Return simulated outreach messages (dry_run, safety fallback, or allowlist_skipped) back to queued status.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $query = OutreachMessage::where('status', OutreachMessage::STATUS_SIMULATED);

        $userId = $this->option('user-id');
        if ($userId !== null && $userId !== '') {
            if (! ctype_digit((string) $userId)) {
                $this->error('Parameter --user-id harus berupa angka bulat non-negatif.');

                return self::FAILURE;
            }

            $query->where('user_id', (int) $userId);
        }

        $ids = array_values(array_filter(
            array_map('strval', (array) $this->option('id')),
            fn (string $value): bool => ctype_digit($value)
        ));

        if ($ids !== []) {
            $query->whereIn('id', array_map('intval', $ids));
        }

        $requeued = $query->update([
            'status' => OutreachMessage::STATUS_QUEUED,
            'queued_at' => now(),
            'dispatched_at' => null,
            'attempts' => 0,
            'error' => null,
            'updated_at' => now(),
        ]);

        $this->info("Berhasil mengembalikan {$requeued} pesan berstatus 'simulated' ke antrean ('queued').");

        return self::SUCCESS;
    }
}
