<?php

namespace App\Http\Resources;

use App\Notifications\SongReviewNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isReview = $this->type === SongReviewNotification::class;

        return [
            'id' => $this->id,
            'kind' => $isReview ? 'review_added' : 'song_added',
            'song_id' => $this->data['song_id'],
            'title' => $this->data['title'],
            'artist' => $this->data['artist'],
            'actor' => $isReview
                ? $this->data['reviewer']
                : $this->data['added_by'],
            'review' => $this->data['review'] ?? null,
            'created_at' => $this->created_at,
            'is_read' => $this->read_at !== null,
        ];
    }
}
