<?php

namespace App\Services;

use App\Models\Company;
use App\Models\ImportBatch;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class CompanyImportService
{
    /**
     * Preview Excel/CSV import without persisting records.
     *
     * @return array{total: int, valid: int, duplicate: int, invalid: int, samples_valid: array<int, array<string, mixed>>, samples_invalid: array<int, array<string, mixed>>}
     */
    public function preview(string $filePath): array
    {
        $rows = $this->readRows($filePath);
        if (empty($rows)) {
            return [
                'total' => 0,
                'valid' => 0,
                'duplicate' => 0,
                'invalid' => 0,
                'samples_valid' => [],
                'samples_invalid' => [],
            ];
        }

        $headers = array_shift($rows);
        if (count($rows) > 500) {
            throw ValidationException::withMessages([
                'file' => 'Jumlah baris data melebihi batas maksimal 500 baris per upload (ditemukan '.count($rows).' baris).',
            ]);
        }

        $headerMap = $this->normalizeHeaders($headers);

        $total = count($rows);
        $valid = 0;
        $duplicate = 0;
        $invalid = 0;

        $seenEmails = [];
        $samplesValid = [];
        $samplesInvalid = [];

        // Preload existing companies and outreach messages
        $allEmails = [];
        foreach ($rows as $row) {
            $mapped = $this->mapRow($row, $headerMap);
            if (! empty($mapped['email'])) {
                $allEmails[] = strtolower(trim($mapped['email']));
            }
        }

        $existingCompanies = Company::whereIn('email', array_unique($allEmails))
            ->with('outreachMessage')
            ->get()
            ->keyBy('email');

        foreach ($rows as $index => $row) {
            $mapped = $this->mapRow($row, $headerMap);
            $nama = trim((string) ($mapped['nama_pt'] ?? ''));
            $email = strtolower(trim((string) ($mapped['email'] ?? '')));

            // Validate required & format
            if (empty($nama) || empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $invalid++;
                if (count($samplesInvalid) < 5) {
                    $samplesInvalid[] = [
                        'row' => $index + 2,
                        'data' => $mapped,
                        'reason' => empty($nama) ? 'Nama PT kosong.' : 'Format email tidak valid.',
                    ];
                }

                continue;
            }

            // Check duplicate in this file
            if (isset($seenEmails[$email])) {
                $duplicate++;
                if (count($samplesInvalid) < 5) {
                    $samplesInvalid[] = [
                        'row' => $index + 2,
                        'data' => $mapped,
                        'reason' => 'Email duplikat di dalam file.',
                    ];
                }

                continue;
            }
            $seenEmails[$email] = true;

            // Check existing in DB
            if ($existingCompanies->has($email)) {
                $duplicate++;
                $existing = $existingCompanies->get($email);
                $reason = ($existing->outreachMessage && $existing->outreachMessage->isLockedFromResend())
                    ? 'Perusahaan sudah memiliki record outreach aktif/terkirim.'
                    : 'Perusahaan dengan email ini sudah ada di database.';
                if (count($samplesInvalid) < 5) {
                    $samplesInvalid[] = [
                        'row' => $index + 2,
                        'data' => $mapped,
                        'reason' => $reason,
                    ];
                }

                continue;
            }

            $valid++;
            if (count($samplesValid) < 5) {
                $samplesValid[] = [
                    'row' => $index + 2,
                    'data' => $mapped,
                ];
            }
        }

        return [
            'total' => $total,
            'valid' => $valid,
            'duplicate' => $duplicate,
            'invalid' => $invalid,
            'samples_valid' => $samplesValid,
            'samples_invalid' => $samplesInvalid,
        ];
    }

    /**
     * Process and persist imported companies in chunks.
     *
     * @return array{total: int, valid: int, duplicate: int, invalid: int}
     */
    public function process(ImportBatch $batch, string $filePath): array
    {
        try {
            $rows = $this->readRows($filePath);
            if (empty($rows)) {
                $batch->update([
                    'total' => 0,
                    'valid' => 0,
                    'duplicate' => 0,
                    'invalid' => 0,
                    'status' => ImportBatch::STATUS_COMPLETED,
                ]);

                return ['total' => 0, 'valid' => 0, 'duplicate' => 0, 'invalid' => 0];
            }

            $headers = array_shift($rows);
            if (count($rows) > 500) {
                throw new \RuntimeException('Jumlah data melebihi batas maksimal 500 baris per upload (ditemukan '.count($rows).' baris).');
            }

            $headerMap = $this->normalizeHeaders($headers);

            $total = count($rows);
            $valid = 0;
            $duplicate = 0;
            $invalid = 0;

            $seenEmails = [];

            // Preload existing companies and outreach messages
            $allEmails = [];
            foreach ($rows as $row) {
                $mapped = $this->mapRow($row, $headerMap);
                if (! empty($mapped['email'])) {
                    $allEmails[] = strtolower(trim($mapped['email']));
                }
            }

            $existingCompanies = Company::whereIn('email', array_unique($allEmails))
                ->with('outreachMessage')
                ->get()
                ->keyBy('email');

            $toInsert = [];

            foreach ($rows as $row) {
                $mapped = $this->mapRow($row, $headerMap);
                $nama = trim((string) ($mapped['nama_pt'] ?? ''));
                $email = strtolower(trim((string) ($mapped['email'] ?? '')));

                if (empty($nama) || empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $invalid++;

                    continue;
                }

                if (isset($seenEmails[$email])) {
                    $duplicate++;

                    continue;
                }
                $seenEmails[$email] = true;

                if ($existingCompanies->has($email)) {
                    $duplicate++;

                    continue;
                }

                $toInsert[] = [
                    'nama' => $nama,
                    'email' => $email,
                    'bidang' => ! empty($mapped['bidang']) ? trim((string) $mapped['bidang']) : null,
                    'deskripsi' => ! empty($mapped['deskripsi']) ? trim((string) $mapped['deskripsi']) : null,
                    'alamat' => ! empty($mapped['alamat']) ? trim((string) $mapped['alamat']) : null,
                    'website' => ! empty($mapped['website']) ? trim((string) $mapped['website']) : null,
                    'source' => Company::SOURCE_IMPORT,
                    'status' => Company::STATUS_VERIFIED,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $valid++;

                // Chunk insert every 100 rows
                if (count($toInsert) >= 100) {
                    Company::insertOrIgnore($toInsert);
                    $toInsert = [];
                }
            }

            if (! empty($toInsert)) {
                Company::insertOrIgnore($toInsert);
            }

            $batch->update([
                'total' => $total,
                'valid' => $valid,
                'duplicate' => $duplicate,
                'invalid' => $invalid,
                'status' => ImportBatch::STATUS_COMPLETED,
            ]);

            // Clean up temporary file
            if (file_exists($filePath)) {
                @unlink($filePath);
            }

            Log::info("Import batch #{$batch->id} completed", [
                'total' => $total,
                'valid' => $valid,
                'duplicate' => $duplicate,
                'invalid' => $invalid,
            ]);

            return [
                'total' => $total,
                'valid' => $valid,
                'duplicate' => $duplicate,
                'invalid' => $invalid,
            ];
        } catch (Throwable $e) {
            $batch->update(['status' => ImportBatch::STATUS_FAILED]);
            Log::error("Import batch #{$batch->id} failed: {$e->getMessage()}", ['exception' => $e]);
            throw $e;
        }
    }

    /**
     * Count data rows in an uploaded spreadsheet (excluding header).
     */
    public function countDataRows(string $filePath): int
    {
        $rows = $this->readRows($filePath);
        if (empty($rows)) {
            return 0;
        }

        return max(0, count($rows) - 1);
    }

    /**
     * Sanitize cell value: remove control characters and neutralize spreadsheet formula injection.
     */
    public function sanitizeCellValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $str = (string) $value;

        // Strip non-printable / ASCII control characters (0-8, 11-12, 14-31, 127)
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $str) ?? $str;

        $trimmed = trim($str);
        if ($trimmed === '') {
            return null;
        }

        // Neutralize formula injection (=, +, -, @) by prepending a single quote
        if (preg_match('/^[=+\-@]/', $trimmed)) {
            $trimmed = "'".$trimmed;
        }

        return $trimmed;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function readRows(string $filePath): array
    {
        if (! file_exists($filePath)) {
            $fullPath = Storage::disk('local')->path($filePath);
            if (file_exists($fullPath)) {
                $filePath = $fullPath;
            } else {
                return [];
            }
        }

        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();

        return $sheet->toArray(null, true, true, false);
    }

    /**
     * @param  array<int, mixed>  $headers
     * @return array<int, string>
     */
    protected function normalizeHeaders(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            $h = strtolower(trim((string) $header));
            $h = str_replace([' ', '-', '_pt'], ['', '', ''], $h);

            $map[$index] = match ($h) {
                'namapt', 'nama', 'perusahaan', 'company', 'companyname' => 'nama_pt',
                'email', 'surel', 'mail' => 'email',
                'bidang', 'industri', 'sektor', 'category' => 'bidang',
                'deskripsi', 'keterangan', 'description' => 'deskripsi',
                'alamat', 'lokasi', 'address' => 'alamat',
                'website', 'web', 'situs', 'url' => 'website',
                default => 'col_'.$index,
            };
        }

        return $map;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<int, string>  $headerMap
     * @return array<string, mixed>
     */
    protected function mapRow(array $row, array $headerMap): array
    {
        $mapped = [];
        foreach ($row as $index => $value) {
            $key = $headerMap[$index] ?? 'col_'.$index;
            $mapped[$key] = $this->sanitizeCellValue($value);
        }

        return $mapped;
    }
}
