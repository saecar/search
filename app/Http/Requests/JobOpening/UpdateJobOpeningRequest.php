<?php

namespace App\Http\Requests\JobOpening;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateJobOpeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPerusahaan() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'judul' => ['sometimes', 'required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string'],
            'kuota' => ['sometimes', 'required', 'integer', 'min:1'],
            'skills_dicari' => ['nullable', 'array'],
            'skills_dicari.*' => ['string', 'max:100'],
            'aktif' => ['nullable', 'boolean'],
        ];
    }
}
