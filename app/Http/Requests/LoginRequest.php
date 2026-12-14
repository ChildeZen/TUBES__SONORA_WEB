<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class LoginRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['nullable', 'string'],
        ];
    }

    protected function validationError(Validator $validator): string
    {
        return 'Email atau password salah.';
    }

    protected function validationStatus(Validator $validator): int
    {
        return 401;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }
}
