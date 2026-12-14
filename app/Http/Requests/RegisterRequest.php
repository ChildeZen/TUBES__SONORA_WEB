<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class RegisterRequest extends ApiFormRequest
{
    private ?bool $duplicateEmail = null;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:6'],
        ];
    }

    protected function validationError(Validator $validator): string
    {
        if ($this->hasDuplicateEmail()) {
            return 'Email sudah terdaftar.';
        }

        return 'Nama, email valid, dan password minimal 6 karakter diperlukan.';
    }

    protected function validationStatus(Validator $validator): int
    {
        return $this->hasDuplicateEmail() ? 409 : 422;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }

        $name = $this->input('name');
        if (is_string($name)) {
            $this->merge(['name' => trim($name)]);
        }
    }

    private function hasDuplicateEmail(): bool
    {
        if ($this->duplicateEmail !== null) {
            return $this->duplicateEmail;
        }

        $email = $this->input('email');

        $this->duplicateEmail = is_string($email)
            && filter_var($email, FILTER_VALIDATE_EMAIL)
            && User::query()->where('email', $email)->exists();

        return $this->duplicateEmail;
    }
}
