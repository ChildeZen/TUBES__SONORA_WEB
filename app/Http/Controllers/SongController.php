<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteSongRequest;
use App\Http\Requests\StoreSongRequest;
use App\Http\Requests\UpdateSongRequest;
use App\Http\Resources\RatingResource;
use App\Http\Resources\SongResource;
use App\Http\Resources\UserRatingResource;
use App\Models\Rating;
use App\Models\Song;
use App\Models\User;
use App\Notifications\SongAddedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SongController extends Controller
{
    public function index(Request $request): JsonResponse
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

        $songs = $query->limit(100)->get();
        $topRated = Song::query()
            ->withCount('ratings')
            ->withAvg('ratings', 'score')
            ->orderByDesc('ratings_avg_score')
            ->orderByDesc('ratings_count')
            ->orderBy('id')
            ->limit(3)
            ->get();

        return response()->json([
            'songs' => SongResource::collection($songs)->resolve($request),
            'stats' => [
                'total_songs' => Song::count(),
                'total_reviews' => Rating::query()
                    ->whereNotNull('review')
                    ->whereRaw('TRIM(review) <> ?', [''])
                    ->count(),
            ],
            'genres' => Song::query()->whereNotNull('genre')->where('genre', '<>', '')
                ->distinct()->orderBy('genre')->pluck('genre'),
            'top_rated' => SongResource::collection($topRated)->resolve($request),
        ]);
    }

    public function show(Request $request): JsonResponse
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
            ->get();

        $userRating = Auth::check()
            ? Rating::query()->where('song_id', $song->id)->where('user_id', Auth::id())
                ->first(['score', 'review'])
            : null;

        return response()->json([
            'song' => (new SongResource($song))->resolve($request),
            'breakdown' => $breakdown,
            'reviews' => RatingResource::collection($reviews)->resolve($request),
            'user_rating' => $userRating
                ? (new UserRatingResource($userRating))->resolve($request)
                : null,
        ]);
    }

    public function store(StoreSongRequest $request): JsonResponse
    {
        $user = Auth::user();
        $attributes = $request->songAttributes();

        $song = DB::transaction(function () use ($attributes, $user): Song {
            $song = Song::create($attributes);

            Notification::send(
                User::query()->where('role', 'admin')->where('id', '!=', $user->id)->get(),
                new SongAddedNotification($song, $user),
            );

            return $song;
        });

        return response()->json([
            'message' => 'Lagu berhasil ditambahkan.',
            'id' => $song->id,
        ], 201);
    }

    public function update(UpdateSongRequest $request): JsonResponse
    {
        $song = Song::find((int) $request->validated('id'));
        if (! $song) {
            return response()->json(['error' => 'Lagu tidak ditemukan.'], 404);
        }

        $song->update($request->songAttributes());

        return response()->json(['message' => 'Lagu berhasil diperbarui.']);
    }

    public function destroy(DeleteSongRequest $request): JsonResponse
    {
        $song = Song::find((int) $request->validated('id'));
        if (! $song) {
            return response()->json(['error' => 'Lagu tidak ditemukan.'], 404);
        }

        $song->delete();

        return response()->json(['message' => 'Lagu berhasil dihapus.']);
    }
}
