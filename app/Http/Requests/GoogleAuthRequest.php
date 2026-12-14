<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

class GoogleAuthRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        if ((string) config('services.google.client_id') === '') {
            return [];
        }

        return [
            'credential' => ['required', 'string'],
        ];
    }

    protected function validationError(Validator $validator): string
    {
        return 'Token Google tidak valid.';
    }

    protected function prepareForValidation(): void
    {
        $credential = $this->input('credential');
        if (is_string($credential)) {
            $this->merge(['credential' => trim($credential)]);
        }
    }
}
