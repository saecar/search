<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email',
                function ($attribute, $value, $fail) {
                    $whitelist = array_map(fn ($e) => strtolower(trim((string) $e)), (array) config('automation.whitelist', []));
                    if (in_array(strtolower(trim((string) $value)), $whitelist, true)) {
                        $fail('Email ini dicadangkan untuk akun sistem whitelist dan tidak dapat didaftarkan secara mandiri.');
                    }
                },
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', Rule::in([User::ROLE_PELAMAR, User::ROLE_PERUSAHAAN])],
        ];
    }
}
