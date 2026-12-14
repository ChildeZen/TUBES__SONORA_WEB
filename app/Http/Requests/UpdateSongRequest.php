<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class UpdateSongRequest extends SongDataRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return parent::rules() + [
            'id' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function validationError(Validator $validator): string
    {
        return $validator->errors()->has('id')
            ? 'Data lagu tidak valid.'
            : parent::validationError($validator);
    }
}
