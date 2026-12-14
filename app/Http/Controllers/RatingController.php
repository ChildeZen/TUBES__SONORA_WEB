<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRatingRequest;
use App\Models\Rating;
use App\Models\Song;
use App\Models\User;
use App\Notifications\SongReviewNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class RatingController extends Controller
{
    public function store(StoreRatingRequest $request): JsonResponse
    {
        $song = Song::find((int) $request->validated('song_id'));
        if (! $song) {
            return response()->json(['error' => 'Lagu tidak ditemukan.'], 404);
        }

        $score = (int) $request->validated('score');
        $review = trim((string) $request->validated('review', ''));
        $user = Auth::user();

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
}
