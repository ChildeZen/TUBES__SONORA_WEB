<?php

namespace App\Notifications;

use App\Models\Song;
use App\Models\User;
use Illuminate\Notifications\Notification;

class SongReviewNotification extends Notification
{
    public function __construct(
        public Song $song,
        public User $reviewer,
        public string $review,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'song_id' => $this->song->id,
            'title' => $this->song->title,
            'artist' => $this->song->artist,
            'reviewer' => $this->reviewer->name,
            'review' => $this->review,
        ];
    }
}
