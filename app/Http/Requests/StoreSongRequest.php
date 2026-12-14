<?php

namespace App\Http\Requests;

class StoreSongRequest extends SongDataRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }
}
