<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('songs', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->string('artist', 150);
            $table->string('album', 150)->default('');
            $table->string('genre', 80)->default('');
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('cover_url', 500)->default('');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('ratings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->text('review')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'song_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ratings');
        Schema::dropIfExists('songs');
    }
};
