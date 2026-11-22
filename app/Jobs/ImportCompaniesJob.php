<?php

namespace App\Jobs;

use App\Models\ImportBatch;
use App\Services\CompanyImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportCompaniesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public int $batchId,
        public string $filePath
    ) {}

    public function handle(CompanyImportService $service): void
    {
        $batch = ImportBatch::findOrFail($this->batchId);

        $fullPath = Storage::disk('local')->path($this->filePath);
        if (! file_exists($fullPath) && file_exists($this->filePath)) {
            $fullPath = $this->filePath;
        }

        $service->process($batch, $fullPath);
    }

    public function failed(?Throwable $exception): void
    {
        ImportBatch::where('id', $this->batchId)->update(['status' => ImportBatch::STATUS_FAILED]);
    }
}
