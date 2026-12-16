<?php

namespace App\Http\Controllers;

use App\Models\Song;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class CatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        if ($request->has('q')) {
            if (! Auth::check()) {
                return response()->json(['error' => 'Silakan login terlebih dahulu.'], 401);
            }

            if (mb_strlen($query) < 2) {
                return response()->json(['tracks' => []]);
            }

            try {
                $tracks = $this->searchItunes($query, 8);
            } catch (ConnectionException|RequestException) {
                return response()->json(['error' => 'Rekomendasi lagu dari iTunes tidak tersedia saat ini.'], 502);
            }

            return response()->json([
                'tracks' => collect($tracks)->map(fn (array $track): array => $this->trackData($track))
                    ->filter(fn (array $track): bool => $track['title'] !== '' && $track['artist'] !== '')
                    ->take(8)->values(),
            ]);
        }

        $forceSync = $request->boolean('force');
        if ($forceSync) {
            if (! Auth::check()) {
                return response()->json(['error' => 'Silakan login terlebih dahulu.'], 401);
            }

            if (Auth::user()->role !== 'admin') {
                return response()->json(['error' => 'Akses khusus administrator.'], 403);
            }
        }

        if (Song::exists() && ! $forceSync) {
            return response()->json([
                'added' => 0,
                'skipped' => true,
                'message' => 'Katalog sudah tersedia',
            ]);
        }

        try {
            $tracks = $this->searchItunes('all songs', 54);
        } catch (ConnectionException|RequestException) {
            return response()->json(['error' => 'Katalog lagu belum dapat disinkronkan dari iTunes.'], 502);
        }

        $added = 0;
        foreach ($tracks as $track) {
            $item = $this->trackData($track);
            if ($item['title'] === '' || $item['artist'] === '') {
                continue;
            }

            $song = Song::firstOrCreate(
                ['title' => $item['title'], 'artist' => $item['artist']],
                $item,
            );
            $added += (int) $song->wasRecentlyCreated;
        }

        return response()->json(['added' => $added, 'message' => 'Katalog diperbarui']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchItunes(string $query, int $limit): array
    {
        $results = Http::acceptJson()
            ->withUserAgent('Sonora/1.0')
            ->timeout(12)
            ->get('https://itunes.apple.com/search', [
                'term' => $query,
                'entity' => 'song',
                'limit' => $limit,
                'country' => 'id',
            ])
            ->throw()
            ->json('results', []);

        return is_array($results) ? array_slice($results, 0, $limit) : [];
    }

    /**
     * @param  array<string, mixed>  $track
     * @return array<string, mixed>
     */
    private function trackData(array $track): array
    {
        $cover = (string) ($track['artworkUrl100'] ?? '');
        if ($cover !== '') {
            $cover = str_replace('100x100bb', '600x600bb', $cover);
        }
        $title = (string) ($track['trackName'] ?? '');
        $artist = (string) ($track['artistName'] ?? '');

        return [
            'title' => $title,
            'artist' => $artist,
            'album' => (string) ($track['collectionName'] ?? ''),
            'genre' => (string) ($track['primaryGenreName'] ?? ''),
            'year' => isset($track['releaseDate']) ? (int) substr((string) $track['releaseDate'], 0, 4) : null,
            'cover_url' => $cover,
            'description' => ($artist !== '' ? "{$artist} - " : '').$title,
        ];
    }
}
