<?php

namespace Tests\Feature;

use App\Models\Song;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SonoraFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_registration_returns_422_with_the_existing_error_contract(): void
    {
        $response = $this->postJson('/api.php?action=register', [
            'name' => '',
            'email' => 'invalid-email',
            'password' => '123',
        ]);

        $response->assertUnprocessable()
            ->assertExactJson([
                'error' => 'Nama, email valid, dan password minimal 6 karakter diperlukan.',
            ]);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_registration_returns_409_with_the_existing_error_contract(): void
    {
        User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);

        $this->postJson('/api.php?action=register', [
            'name' => 'Pendengar Lain',
            'email' => 'PENDENGAR@example.com',
            'password' => 'password',
        ])->assertConflict()
            ->assertExactJson(['error' => 'Email sudah terdaftar.']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_song_input_returns_422_without_creating_a_song(): void
    {
        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);

        $this->actingAs($user)->postJson('/api.php?action=add-song', [
            'title' => '',
            'artist' => '',
        ])->assertUnprocessable()
            ->assertExactJson(['error' => 'Judul dan artis wajib diisi.']);
        $this->assertDatabaseCount('songs', 0);
    }

    public function test_invalid_cover_url_returns_422_without_creating_a_song(): void
    {
        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);

        $this->actingAs($user)->postJson('/api.php?action=add-song', [
            'title' => 'Lagu Sampul Salah',
            'artist' => 'Artis Uji',
            'cover_url' => 'javascript:alert(1)',
        ])->assertUnprocessable()
            ->assertExactJson(['error' => 'URL sampul tidak valid.']);
        $this->assertDatabaseCount('songs', 0);
    }

    public function test_invalid_rating_score_returns_422_without_saving_a_rating(): void
    {
        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);
        $song = Song::create([
            'title' => 'Lagu Uji',
            'artist' => 'Artis Uji',
        ]);

        $this->actingAs($user)->postJson('/api.php?action=rate', [
            'song_id' => $song->id,
            'score' => 6,
        ])->assertUnprocessable()
            ->assertExactJson(['error' => 'Rating harus bernilai 1 sampai 5.']);
        $this->assertDatabaseCount('ratings', 0);
    }

    public function test_missing_notification_id_returns_404_with_the_existing_error_contract(): void
    {
        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->actingAs($admin)->postJson('/api.php?action=read-song-notification')
            ->assertNotFound()
            ->assertExactJson(['error' => 'Notifikasi tidak ditemukan.']);
    }

    public function test_missing_google_credential_returns_422_when_google_auth_is_configured(): void
    {
        config(['services.google.client_id' => 'google-client-id']);

        $this->postJson('/google-auth.php')
            ->assertUnprocessable()
            ->assertExactJson(['error' => 'Token Google tidak valid.']);
    }

    public function test_unconfigured_google_auth_returns_503_before_credential_validation(): void
    {
        config(['services.google.client_id' => '']);

        $this->postJson('/google-auth.php')
            ->assertStatus(503)
            ->assertExactJson([
                'error' => 'Login Google belum dikonfigurasi. Isi GOOGLE_CLIENT_ID di file .env.',
            ]);
    }

    public function test_registration_and_rating_flow_uses_laravel_sessions_and_models(): void
    {
        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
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
            'review' => '   ',
        ])->assertOk();

        $this->getJson("/api.php?action=song&id={$song->id}")
            ->assertOk()
            ->assertJsonPath('song.average_rating', 4)
            ->assertJsonPath('song.rating_count', 1)
            ->assertJsonPath('breakdown.4', 1)
            ->assertJsonCount(0, 'reviews')
            ->assertJsonPath('user_rating.score', 4);
        $this->getJson('/api.php?action=songs')
            ->assertOk()
            ->assertJsonPath('stats.total_reviews', 0);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
        ]);

        $this->postJson('/api.php?action=rate', [
            'song_id' => $song->id,
            'score' => 5,
            'review' => 'Sangat bagus',
        ])->assertOk();

        $this->assertDatabaseCount('notifications', 1);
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
            ->assertJsonPath('user_rating.score', 5)
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.review', 'Sangat bagus');
        $this->getJson('/api.php?action=songs')
            ->assertOk()
            ->assertJsonPath('stats.total_reviews', 1);
    }

    public function test_admins_are_notified_only_when_a_user_writes_a_review(): void
    {
        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $otherAdmin = User::create([
            'name' => 'Administrator Kedua',
            'email' => 'admin-kedua@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);

        $this->actingAs($admin)->postJson('/api.php?action=add-song', [
            'title' => 'Lagu Baru',
            'artist' => 'Artis Baru',
        ])->assertCreated()
            ->assertJsonPath('message', 'Lagu berhasil ditambahkan.');

        $this->assertDatabaseHas('songs', [
            'title' => 'Lagu Baru',
            'artist' => 'Artis Baru',
        ]);
        $this->actingAs($otherAdmin)->getJson('/api.php?action=song-notifications')
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonFragment([
                'kind' => 'song_added',
                'title' => 'Lagu Baru',
                'actor' => 'Administrator',
            ]);

        $this->actingAs($user)->postJson('/api.php?action=add-song', [
            'title' => 'Lagu Komunitas',
            'artist' => 'Artis Komunitas',
        ])->assertCreated()
            ->assertJsonPath('message', 'Lagu berhasil ditambahkan.');

        $communitySong = Song::query()->where('title', 'Lagu Komunitas')->firstOrFail();
        $this->assertDatabaseHas('songs', [
            'title' => 'Lagu Komunitas',
            'artist' => 'Artis Komunitas',
        ]);
        $this->getJson('/api.php?action=songs')->assertOk()
            ->assertJsonFragment([
                'title' => 'Lagu Komunitas',
                'artist' => 'Artis Komunitas',
            ]);

        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $user->id,
            'notifiable_type' => User::class,
        ]);
        $this->getJson('/api.php?action=song-notifications')->assertForbidden();

        $notificationResponse = $this->actingAs($admin)->getJson('/api.php?action=song-notifications');
        $notificationResponse
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('unread_count', 1)
            ->assertJsonFragment([
                'kind' => 'song_added',
                'song_id' => $communitySong->id,
                'title' => 'Lagu Komunitas',
                'actor' => 'Pendengar',
            ]);

        $this->actingAs($user)->postJson('/api.php?action=rate', [
            'song_id' => $communitySong->id,
            'score' => 5,
            'review' => ' ',
        ])->assertOk();
        $this->assertDatabaseCount('notifications', 3);

        $this->postJson('/api.php?action=rate', [
            'song_id' => $communitySong->id,
            'score' => 5,
            'review' => 'Lagu ini enak didengar.',
        ])->assertOk();
        $this->assertDatabaseCount('notifications', 5);

        $notificationResponse = $this->actingAs($admin)->getJson('/api.php?action=song-notifications');
        $notificationResponse
            ->assertOk()
            ->assertJsonCount(2, 'notifications')
            ->assertJsonPath('unread_count', 2)
            ->assertJsonFragment([
                'kind' => 'review_added',
                'song_id' => $communitySong->id,
                'title' => 'Lagu Komunitas',
                'artist' => 'Artis Komunitas',
                'actor' => 'Pendengar',
                'review' => 'Lagu ini enak didengar.',
            ]);

        $notificationId = $notificationResponse->json('notifications.0.id');
        $this->assertDatabaseHas('notifications', [
            'id' => $notificationId,
            'notifiable_id' => $admin->id,
            'read_at' => null,
        ]);
        $this->actingAs($user)->postJson('/api.php?action=read-song-notification', [
            'id' => $notificationId,
        ])->assertForbidden();
        $this->actingAs($otherAdmin)->postJson('/api.php?action=read-song-notification', [
            'id' => $notificationId,
        ])->assertNotFound();
        $this->actingAs($admin)->postJson('/api.php?action=read-song-notification', [
            'id' => $notificationId,
        ])->assertOk();
        $this->assertDatabaseMissing('notifications', [
            'id' => $notificationId,
            'notifiable_id' => $admin->id,
            'read_at' => null,
        ]);
        $this->getJson('/api.php?action=song-notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonFragment(['id' => $notificationId, 'is_read' => true]);
        $this->actingAs($user)->postJson('/api.php?action=read-all-song-notifications')
            ->assertForbidden();

        $this->actingAs($user)->postJson('/api.php?action=add-song', [
            'title' => 'Lagu Komunitas Kedua',
            'artist' => 'Artis Komunitas',
        ])->assertCreated();
        $secondSong = Song::query()->where('title', 'Lagu Komunitas Kedua')->firstOrFail();
        $this->postJson('/api.php?action=rate', [
            'song_id' => $secondSong->id,
            'score' => 4,
            'review' => 'Melodi yang menarik.',
        ])->assertOk();
        $this->assertDatabaseCount('notifications', 9);
        $this->actingAs($admin)->postJson('/api.php?action=read-all-song-notifications')
            ->assertOk()
            ->assertJsonPath('updated', 3);
        $this->getJson('/api.php?action=song-notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->assertJsonCount(4, 'notifications');
    }

    public function test_adding_a_song_requires_authentication(): void
    {
        $this->postJson('/api.php?action=add-song', [
            'title' => 'Lagu Anonim',
            'artist' => 'Artis',
        ])->assertUnauthorized()
            ->assertJsonPath('error', 'Silakan login terlebih dahulu.');

        $this->assertDatabaseMissing('songs', ['title' => 'Lagu Anonim']);
    }

    public function test_only_admins_can_edit_or_delete_songs(): void
    {
        $song = Song::create([
            'title' => 'Lagu Dijaga',
            'artist' => 'Artis',
        ]);
        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);
        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->actingAs($user)->postJson('/api.php?action=update-song', [
            'id' => $song->id,
            'title' => 'Judul Ditolak',
            'artist' => 'Artis',
        ])->assertForbidden();
        $this->postJson('/api.php?action=delete-song', ['id' => $song->id])
            ->assertForbidden();
        $this->assertModelExists($song);

        $this->actingAs($admin)->postJson('/api.php?action=update-song', [
            'id' => $song->id,
            'title' => 'Judul Diperbarui',
            'artist' => 'Artis',
        ])->assertOk();
        $this->assertDatabaseHas('songs', ['id' => $song->id, 'title' => 'Judul Diperbarui']);

        $this->postJson('/api.php?action=delete-song', ['id' => $song->id])->assertOk();
        $this->assertDatabaseMissing('songs', ['id' => $song->id]);
    }

    public function test_sonora_pages_render_with_laravel_routes(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Setiap lagu punya')
            ->assertSee('Temukan lagu acak')
            ->assertSee('Kembali ke atas');
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk ke Sonora')
            ->assertDontSee('</form>á', false)
            ->assertDontSee('á');
        $this->get('/register')->assertOk()->assertSee('Buat akun baru');
    }

    public function test_catalog_search_and_force_sync_require_appropriate_permissions(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://itunes.apple.com/search*' => Http::response([
                'results' => [
                    [
                        'trackName' => 'Lagu Katalog',
                        'artistName' => 'Artis Katalog',
                        'collectionName' => 'Album Katalog',
                        'primaryGenreName' => 'Pop',
                        'releaseDate' => '2024-01-01T00:00:00Z',
                        'artworkUrl100' => 'https://example.com/100x100bb.jpg',
                    ],
                ],
            ]),
        ]);

        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);
        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->getJson('/catalog.php?q=lagu')->assertUnauthorized();
        $this->getJson('/catalog.php?force=1')->assertUnauthorized();

        $this->actingAs($user)->getJson('/catalog.php?force=1')->assertForbidden();
        $this->actingAs($user)->getJson('/catalog.php?q=lagu')
            ->assertOk()
            ->assertJsonPath('tracks.0.title', 'Lagu Katalog')
            ->assertJsonPath('tracks.0.cover_url', 'https://example.com/600x600bb.jpg');

        $this->actingAs($admin)->getJson('/catalog.php?force=1')
            ->assertOk()
            ->assertJsonPath('added', 1);
        $this->assertDatabaseHas('songs', [
            'title' => 'Lagu Katalog',
            'artist' => 'Artis Katalog',
        ]);
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        User::create([
            'name' => 'Pendengar',
            'email' => 'throttle@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api.php?action=login', [
                'email' => 'throttle@example.com',
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api.php?action=login', [
            'email' => 'throttle@example.com',
            'password' => 'wrong-password',
        ])->assertTooManyRequests()
            ->assertExactJson(['error' => 'Terlalu banyak percobaan login. Silakan coba lagi sebentar.']);
    }

    public function test_logged_in_users_see_the_add_song_action(): void
    {
        $user = User::create([
            'name' => 'Pendengar',
            'email' => 'pendengar@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('+ Tambah Lagu')
            ->assertDontSee('notificationToggle');

        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertSee('notificationToggle');
    }
}
