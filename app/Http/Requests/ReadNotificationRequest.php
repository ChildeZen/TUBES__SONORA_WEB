<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class ReadNotificationRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'string'],
        ];
    }

    protected function validationError(Validator $validator): string
    {
        return 'Notifikasi tidak ditemukan.';
    }

    protected function validationStatus(Validator $validator): int
    {
        return 404;
    }
}
