<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class StoreRatingRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'song_id' => ['required', 'integer', 'min:1'],
            'score' => ['required', 'integer', 'min:1', 'max:5'],
            'review' => ['nullable', 'string'],
        ];
    }

    protected function validationError(Validator $validator): string
    {
        return 'Rating harus bernilai 1 sampai 5.';
    }
}
