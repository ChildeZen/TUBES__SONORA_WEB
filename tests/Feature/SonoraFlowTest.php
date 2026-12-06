<?php

namespace Tests\Feature;

use App\Models\Song;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SonoraFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_and_rating_flow_uses_laravel_sessions_and_models(): void
    {
        $song = Song::create([
            'title' => 'Lagu Uji',
            'artist' => 'Artis Uji',
        ]);

        $this->postJson('/api.php?action=register', [
            'name' => 'Pengguna Uji',
            'email' => 'pengguna@example.com',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('user.email', 'pengguna@example.com');

        $this->assertAuthenticated();

        $this->postJson('/api.php?action=rate', [
            'song_id' => $song->id,
            'score' => 4,
            'review' => 'Bagus',
        ])->assertOk();

        $this->postJson('/api.php?action=rate', [
            'song_id' => $song->id,
            'score' => 5,
            'review' => 'Sangat bagus',
        ])->assertOk();

        $this->assertDatabaseCount('ratings', 1);
        $this->assertDatabaseHas('ratings', [
            'song_id' => $song->id,
            'score' => 5,
            'review' => 'Sangat bagus',
        ]);

        $this->getJson("/api.php?action=song&id={$song->id}")
            ->assertOk()
            ->assertJsonPath('song.average_rating', 5)
            ->assertJsonPath('breakdown.5', 1)
            ->assertJsonPath('user_rating.score', 5);
    }

    public function test_song_management_is_limited_to_admins(): void
    {
        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);

        $this->actingAs($user)->postJson('/api.php?action=add-song', [
            'title' => 'Lagu Ditolak',
            'artist' => 'Artis',
        ])->assertForbidden();

        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->actingAs($admin)->postJson('/api.php?action=add-song', [
            'title' => 'Lagu Baru',
            'artist' => 'Artis Baru',
        ])->assertCreated()
            ->assertJsonPath('message', 'Lagu berhasil ditambahkan.');

        $this->assertDatabaseHas('songs', ['title' => 'Lagu Baru']);
    }

    public function test_sonora_pages_render_with_laravel_routes(): void
    {
        $this->get('/')->assertOk()->assertSee('Setiap lagu punya');
        $this->get('/login')->assertOk()->assertSee('Masuk ke Sonora');
        $this->get('/register')->assertOk()->assertSee('Buat akun baru');
    }
}
