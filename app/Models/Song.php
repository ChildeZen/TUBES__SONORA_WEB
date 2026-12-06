<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Song extends Model
{
    protected $fillable = [
        'title',
        'artist',
        'album',
        'genre',
        'year',
        'cover_url',
        'description',
    ];

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }
}
