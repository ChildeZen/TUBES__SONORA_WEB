<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

abstract class SongDataRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'artist' => ['required', 'string', 'max:150'],
            'album' => ['nullable', 'string', 'max:150'],
            'genre' => ['nullable', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'cover_url' => ['nullable', 'url:http,https', 'max:500'],
            'description' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array{title: string, artist: string, album: string, genre: string, year: int|null, cover_url: string, description: string}
     */
    public function songAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => trim($validated['title']),
            'artist' => trim($validated['artist']),
            'album' => trim($validated['album'] ?? ''),
            'genre' => trim($validated['genre'] ?? ''),
            'year' => isset($validated['year']) ? (int) $validated['year'] : null,
            'cover_url' => trim($validated['cover_url'] ?? ''),
            'description' => trim($validated['description'] ?? ''),
        ];
    }

    protected function validationError(Validator $validator): string
    {
        $errors = $validator->errors();
        if ($errors->has('title') || $errors->has('artist')) {
            return 'Judul dan artis wajib diisi.';
        }
        if ($errors->has('year')) {
            return 'Tahun lagu tidak valid.';
        }
        if ($errors->has('cover_url')) {
            return mb_strlen((string) $this->input('cover_url', '')) > 500
                ? 'URL sampul terlalu panjang.'
                : 'URL sampul tidak valid.';
        }
        if ($errors->has('album') || $errors->has('genre')) {
            return 'Album atau genre terlalu panjang.';
        }

        return 'Data lagu tidak valid.';
    }
}
