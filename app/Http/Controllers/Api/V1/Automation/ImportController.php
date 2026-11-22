<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\ImportExcelRequest;
use App\Http\Resources\ImportBatchResource;
use App\Jobs\ImportCompaniesJob;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\CompanyImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ImportController extends Controller
{
    /**
     * Preview import summary (total, valid, duplicate, invalid) before persisting.
     */
    public function preview(ImportExcelRequest $request, CompanyImportService $service): JsonResponse
    {
        $this->authorize('create', ImportBatch::class);

        $file = $request->file('file');
        $tempPath = $file->getRealPath();

        $summary = $service->preview($tempPath);

        return response()->json([
            'message' => 'Preview data import berhasil dianalisis.',
            'summary' => $summary,
        ]);
    }

    /**
     * Upload and queue Excel/CSV companies import.
     */
    public function store(ImportExcelRequest $request, CompanyImportService $service): JsonResponse
    {
        $this->authorize('create', ImportBatch::class);

        /** @var User $user */
        $user = $request->user();

        $file = $request->file('file');
        $tempPath = $file->getRealPath();

        $rowCount = $service->countDataRows($tempPath);
        if ($rowCount > 500) {
            return response()->json([
                'message' => "Jumlah baris data ({$rowCount}) melebihi batas maksimal 500 baris per upload.",
            ], 422);
        }

        $filename = $file->getClientOriginalName();
        $storedPath = $file->store('imports', 'local');

        if (! is_string($storedPath)) {
            return response()->json([
                'message' => 'Gagal menyimpan file import ke storage.',
            ], 500);
        }

        $batch = ImportBatch::create([
            'user_id' => $user->id,
            'filename' => $filename,
            'status' => ImportBatch::STATUS_PROCESSING,
        ]);

        ImportCompaniesJob::dispatch($batch->id, $storedPath);

        return response()->json([
            'message' => 'File import berhasil diunggah dan sedang diproses di background queue.',
            'data' => ImportBatchResource::make($batch),
        ], 202);
    }

    /**
     * List all import batches for the user.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ImportBatch::class);

        /** @var User $user */
        $user = $request->user();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $batches = ImportBatch::where('user_id', $user->id)
            ->latest('id')
            ->paginate($perPage);

        return ImportBatchResource::collection($batches);
    }

    /**
     * Show details of a specific import batch.
     */
    public function show(Request $request, int $id): ImportBatchResource
    {
        /** @var User $user */
        $user = $request->user();

        $batch = ImportBatch::where('user_id', $user->id)->findOrFail($id);

        $this->authorize('view', $batch);

        return ImportBatchResource::make($batch);
    }
}
