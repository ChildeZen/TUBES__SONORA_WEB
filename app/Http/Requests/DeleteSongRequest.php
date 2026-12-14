<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class DeleteSongRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function validationError(Validator $validator): string
    {
        return 'Data lagu tidak valid.';
    }
}
