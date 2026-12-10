<?php

namespace App\Http\Controllers;

use App\Models\Rating;
use App\Models\Song;
use App\Models\User;
use App\Notifications\SongAddedNotification;
use App\Notifications\SongReviewNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ApiController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $action = $request->query('action', '');

        return match ([$action, $request->method()]) {
            ['register', 'POST'] => $this->register($request),
            ['login', 'POST'] => $this->login($request),
            ['logout', 'POST'] => $this->logout($request),
            ['songs', 'GET'] => $this->songs($request),
            ['song', 'GET'] => $this->song($request),
            ['song-notifications', 'GET'] => $this->songNotifications(),
            ['read-song-notification', 'POST'] => $this->readSongNotification($request),
            ['read-all-song-notifications', 'POST'] => $this->readAllSongNotifications(),
            ['add-song', 'POST'] => $this->addSong($request),
            ['update-song', 'POST'] => $this->updateSong($request),
            ['delete-song', 'POST'] => $this->deleteSong($request),
            ['rate', 'POST'] => $this->rate($request),
            default => response()->json(['error' => 'Endpoint tidak ditemukan.'], 404),
        };
    }

    private function register(Request $request): JsonResponse
    {
        $name = trim((string) $request->input('name', ''));
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        if ($name === '' || mb_strlen($name) > 100 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 6) {
            return response()->json(['error' => 'Nama, email valid, dan password minimal 6 karakter diperlukan.'], 422);
        }

        if (User::where('email', $email)->exists()) {
            return response()->json(['error' => 'Email sudah terdaftar.'], 409);
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => 'user',
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Pendaftaran berhasil.',
            'user' => $this->userPayload($user),
        ]);
    }

    private function login(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        if (Auth::attempt(['email' => $email, 'password' => $password])) {
            $request->session()->regenerate();

            return response()->json([
                'message' => 'Login berhasil.',
                'user' => $this->userPayload(Auth::user()),
            ]);
        }

        $user = User::where('email', $email)->first();
        if ($user && $user->password === null) {
            return response()->json([
                'error' => 'Akun ini terdaftar melalui Google. Silakan masuk dengan tombol Lanjutkan dengan Google.',
            ], 401);
        }

        return response()->json(['error' => 'Email atau password salah.'], 401);
    }

    private function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logout berhasil.']);
    }

    private function songs(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $genre = trim((string) $request->query('genre', ''));
        $sort = trim((string) $request->query('sort', 'rating_desc'));

        $query = Song::query()->withCount('ratings')->withAvg('ratings', 'score');
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('artist', 'like', "%{$search}%")
                    ->orWhere('album', 'like', "%{$search}%")
                    ->orWhere('genre', 'like', "%{$search}%");
            });
        }
        if ($genre !== '' && strtolower($genre) !== 'semua') {
            $query->where('genre', $genre);
        }
        if ($sort === 'unrated') {
            $query->has('ratings', '<', 1);
        }

        match ($sort) {
            'newest', 'unrated' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'most_rated' => $query->orderByDesc('ratings_count')->orderByDesc('ratings_avg_score')->orderByDesc('created_at'),
            default => $query->orderByDesc('ratings_avg_score')->orderByDesc('ratings_count')->orderByDesc('created_at'),
        };

        $songs = $query->limit(100)->get()->map(fn (Song $song): array => $this->songPayload($song));
        $topRated = Song::query()
            ->withCount('ratings')
            ->withAvg('ratings', 'score')
            ->orderByDesc('ratings_avg_score')
            ->orderByDesc('ratings_count')
            ->orderBy('id')
            ->limit(3)
            ->get()
            ->map(fn (Song $song): array => $this->songPayload($song));

        return response()->json([
            'songs' => $songs,
            'stats' => [
                'total_songs' => Song::count(),
                'total_reviews' => Rating::query()
                    ->whereNotNull('review')
                    ->whereRaw('TRIM(review) <> ?', [''])
                    ->count(),
            ],
            'genres' => Song::query()->whereNotNull('genre')->where('genre', '<>', '')
                ->distinct()->orderBy('genre')->pluck('genre'),
            'top_rated' => $topRated,
        ]);
    }

    private function song(Request $request): JsonResponse
    {
        $song = Song::query()->withCount('ratings')->withAvg('ratings', 'score')
            ->find((int) $request->query('id', 0));
        if (! $song) {
            return response()->json(['error' => 'Lagu tidak ditemukan.'], 404);
        }

        $breakdown = array_fill_keys([5, 4, 3, 2, 1], 0);
        foreach (Rating::query()->where('song_id', $song->id)
            ->select('score', DB::raw('COUNT(*) as total'))
            ->groupBy('score')->get() as $row) {
            $breakdown[(int) $row->score] = (int) $row->total;
        }

        $reviews = Rating::query()->with('user:id,name,role,avatar')
            ->where('song_id', $song->id)
            ->whereNotNull('review')
            ->whereRaw('TRIM(review) <> ?', [''])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get()
            ->map(fn (Rating $rating): array => [
                'id' => $rating->id,
                'score' => $rating->score,
                'review' => $rating->review,
                'created_at' => $rating->created_at,
                'user_id' => $rating->user->id,
                'user_name' => $rating->user->name,
                'user_role' => $rating->user->role,
                'user_avatar' => $rating->user->avatar,
            ]);

        $userRating = Auth::check()
            ? Rating::query()->where('song_id', $song->id)->where('user_id', Auth::id())
                ->first(['score', 'review'])
            : null;

        return response()->json([
            'song' => $this->songPayload($song),
            'breakdown' => $breakdown,
            'reviews' => $reviews,
            'user_rating' => $userRating,
        ]);
    }

    private function addSong(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'Silakan login terlebih dahulu.'], 401);
        }

        [$attributes, $error] = $this->songAttributes($request);
        if ($error) {
            return $error;
        }

        $user = Auth::user();
        $song = DB::transaction(function () use ($attributes, $user): Song {
            $song = Song::create($attributes);
            Notification::send(
                User::query()->where('role', 'admin')->where('id', '!=', $user->id)->get(),
                new SongAddedNotification($song, $user),
            );

            return $song;
        });

        return response()->json(['message' => 'Lagu berhasil ditambahkan.', 'id' => $song->id], 201);
    }

    private function songNotifications(): JsonResponse
    {
        if ($response = $this->adminError()) {
            return $response;
        }

        $admin = Auth::user();
        $notificationTypes = $this->songNotificationTypes();
        $notifications = $admin->notifications()
            ->whereIn('type', $notificationTypes)
            ->latest()
            ->limit(20)
            ->get();
        $payload = $notifications->map(function (DatabaseNotification $notification): array {
            $isReview = $notification->type === SongReviewNotification::class;

            return [
                'id' => $notification->id,
                'kind' => $isReview ? 'review_added' : 'song_added',
                'song_id' => $notification->data['song_id'],
                'title' => $notification->data['title'],
                'artist' => $notification->data['artist'],
                'actor' => $isReview
                    ? $notification->data['reviewer']
                    : $notification->data['added_by'],
                'review' => $notification->data['review'] ?? null,
                'created_at' => $notification->created_at,
                'is_read' => $notification->read_at !== null,
            ];
        })->values();

        return response()->json([
            'notifications' => $payload,
            'unread_count' => $admin->unreadNotifications()
                ->whereIn('type', $notificationTypes)
                ->count(),
        ]);
    }

    private function readSongNotification(Request $request): JsonResponse
    {
        if ($response = $this->adminError()) {
            return $response;
        }

        $id = $request->input('id');
        if (! is_string($id) || $id === '') {
            return response()->json(['error' => 'Notifikasi tidak ditemukan.'], 404);
        }

        $notification = Auth::user()->notifications()
            ->whereIn('type', $this->songNotificationTypes())
            ->find($id);
        if (! $notification) {
            return response()->json(['error' => 'Notifikasi tidak ditemukan.'], 404);
        }

        $notification->markAsRead();

        return response()->json(['message' => 'Notifikasi ditandai sudah dibaca.']);
    }

    private function readAllSongNotifications(): JsonResponse
    {
        if ($response = $this->adminError()) {
            return $response;
        }

        $updated = Auth::user()->unreadNotifications()
            ->whereIn('type', $this->songNotificationTypes())
            ->update([
                'read_at' => now(),
                'updated_at' => now(),
            ]);

        return response()->json(['updated' => $updated]);
    }

    /**
     * @return array<int, class-string>
     */
    private function songNotificationTypes(): array
    {
        return [
            SongAddedNotification::class,
            SongReviewNotification::class,
        ];
    }

    private function updateSong(Request $request): JsonResponse
    {
        if ($response = $this->adminError()) {
            return $response;
        }

        $id = (int) $request->input('id', 0);
        [$attributes, $error] = $this->songAttributes($request);
        if ($id < 1 || $error) {
            return $error ?? response()->json(['error' => 'Data lagu tidak valid.'], 422);
        }

        $song = Song::find($id);
        if (! $song) {
            return response()->json(['error' => 'Lagu tidak ditemukan.'], 404);
        }
        $song->update($attributes);

        return response()->json(['message' => 'Lagu berhasil diperbarui.']);
    }

    private function deleteSong(Request $request): JsonResponse
    {
        if ($response = $this->adminError()) {
            return $response;
        }

        $song = Song::find((int) $request->input('id', 0));
        if (! $song) {
            return response()->json(['error' => 'Lagu tidak ditemukan.'], 404);
        }
        $song->delete();

        return response()->json(['message' => 'Lagu berhasil dihapus.']);
    }

    private function rate(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'Silakan login terlebih dahulu.'], 401);
        }

        $songId = (int) $request->input('song_id', 0);
        $score = (int) $request->input('score', 0);
        if ($songId < 1 || $score < 1 || $score > 5) {
            return response()->json(['error' => 'Rating harus bernilai 1 sampai 5.'], 422);
        }
        if (! Song::whereKey($songId)->exists()) {
            return response()->json(['error' => 'Lagu tidak ditemukan.'], 404);
        }

        $review = trim((string) $request->input('review', ''));
        $user = Auth::user();
        $song = Song::findOrFail($songId);

        DB::transaction(function () use ($song, $score, $review, $user): void {
            $rating = Rating::firstOrNew([
                'song_id' => $song->id,
                'user_id' => $user->id,
            ]);
            $isFirstWrittenReview = $review !== '' && trim((string) $rating->review) === '';

            $rating->score = $score;
            $rating->review = $review;
            $rating->save();

            if ($isFirstWrittenReview) {
                Notification::send(
                    User::query()->where('role', 'admin')->where('id', '!=', $user->id)->get(),
                    new SongReviewNotification($song, $user, $review),
                );
            }
        });

        return response()->json(['message' => 'Rating berhasil disimpan.']);
    }

    private function adminError(): ?JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'Silakan login terlebih dahulu.'], 401);
        }
        if (Auth::user()->role !== 'admin') {
            return response()->json(['error' => 'Akses khusus administrator.'], 403);
        }

        return null;
    }

    private function songAttributes(Request $request): array
    {
        $title = trim((string) $request->input('title', ''));
        $artist = trim((string) $request->input('artist', ''));
        if ($title === '' || mb_strlen($title) > 150 || $artist === '' || mb_strlen($artist) > 150) {
            return [[], response()->json(['error' => 'Judul dan artis wajib diisi.'], 422)];
        }

        $yearInput = $request->input('year');
        $year = $yearInput !== null && $yearInput !== '' ? filter_var($yearInput, FILTER_VALIDATE_INT) : null;
        if ($yearInput !== null && $yearInput !== '' && ($year === false || $year < 1900 || $year > 2100)) {
            return [[], response()->json(['error' => 'Tahun lagu tidak valid.'], 422)];
        }

        $cover = trim((string) $request->input('cover_url', ''));
        if ($cover !== '' && mb_strlen($cover) > 500) {
            return [[], response()->json(['error' => 'URL sampul terlalu panjang.'], 422)];
        }

        $album = trim((string) $request->input('album', ''));
        $genre = trim((string) $request->input('genre', ''));
        if (mb_strlen($album) > 150 || mb_strlen($genre) > 80) {
            return [[], response()->json(['error' => 'Album atau genre terlalu panjang.'], 422)];
        }

        return [[
            'title' => $title,
            'artist' => $artist,
            'album' => $album,
            'genre' => $genre,
            'year' => $year,
            'cover_url' => $cover,
            'description' => trim((string) $request->input('description', '')),
        ], null];
    }

    private function userPayload(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'avatar' => $user->avatar,
        ];
    }

    private function songPayload(Song $song): array
    {
        $payload = $song->toArray();
        $payload['average_rating'] = round((float) ($song->ratings_avg_score ?? 0), 1);
        $payload['rating_count'] = (int) ($song->ratings_count ?? 0);
        unset($payload['ratings_avg_score'], $payload['ratings_count']);

        return $payload;
    }
}
