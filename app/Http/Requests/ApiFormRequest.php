<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class ApiFormRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'error' => $this->validationError($validator),
        ], $this->validationStatus($validator)));
    }

    protected function failedAuthorization(): void
    {
        $isAuthenticated = $this->user() !== null;

        throw new HttpResponseException(response()->json([
            'error' => $isAuthenticated
                ? 'Akses khusus administrator.'
                : 'Silakan login terlebih dahulu.',
        ], $isAuthenticated ? 403 : 401));
    }

    protected function validationError(Validator $validator): string
    {
        return $validator->errors()->first();
    }

    protected function validationStatus(Validator $validator): int
    {
        return 422;
    }
}
