<?php

namespace App\Http\Requests\Cv;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ScanCvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxKb = (int) config('ai.max_pdf_size_kb', 5120);

        return [
            'consent' => ['required', 'accepted'],
            'cv' => [
                'required',
                'file',
                'mimes:pdf',
                "max:{$maxKb}",
                function ($attribute, $value, $fail) {
                    if (! $value instanceof UploadedFile || ! $value->isValid()) {
                        return;
                    }

                    $path = $value->getRealPath();
                    if (! $path || ! file_exists($path)) {
                        $fail('File CV tidak ditemukan.');

                        return;
                    }

                    // 1. Strict MIME check via finfo
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = $finfo ? finfo_file($finfo, $path) : null;
                    if ($finfo) {
                        finfo_close($finfo);
                    }

                    if ($mime !== 'application/pdf') {
                        $fail('File CV harus berformat PDF asli (MIME type application/pdf).');

                        return;
                    }

                    // 2. Magic bytes verification: %PDF-
                    $handle = @fopen($path, 'rb');
                    if ($handle) {
                        $header = fread($handle, 5);
                        fclose($handle);
                        if ($header !== '%PDF-') {
                            $fail('Header file CV tidak valid sebagai dokumen PDF.');
                        }
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.required' => 'Persetujuan pemrosesan CV wajib dicentang.',
            'consent.accepted' => 'Anda harus menyetujui pemrosesan data CV oleh sistem AI.',
            'cv.required' => 'File CV (PDF) wajib diunggah.',
            'cv.mimes' => 'File CV harus berformat PDF.',
            'cv.max' => 'Ukuran file CV maksimal 5MB.',
        ];
    }
}
