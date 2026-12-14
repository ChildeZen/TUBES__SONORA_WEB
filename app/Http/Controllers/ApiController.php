<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    public function handle(
        Request $request,
        Container $container,
        AuthApiController $auth,
        SongController $songs,
        RatingController $ratings,
        NotificationController $notifications,
    ): JsonResponse {
        $action = $request->query('action', '');

        $handler = match ([$action, $request->method()]) {
            ['register', 'POST'] => [$auth, 'register'],
            ['login', 'POST'] => [$auth, 'login'],
            ['logout', 'POST'] => [$auth, 'logout'],
            ['songs', 'GET'] => [$songs, 'index'],
            ['song', 'GET'] => [$songs, 'show'],
            ['song-notifications', 'GET'] => [$notifications, 'index'],
            ['read-song-notification', 'POST'] => [$notifications, 'read'],
            ['read-all-song-notifications', 'POST'] => [$notifications, 'readAll'],
            ['add-song', 'POST'] => [$songs, 'store'],
            ['update-song', 'POST'] => [$songs, 'update'],
            ['delete-song', 'POST'] => [$songs, 'destroy'],
            ['rate', 'POST'] => [$ratings, 'store'],
            default => null,
        };

        if ($handler === null) {
            return response()->json(['error' => 'Endpoint tidak ditemukan.'], 404);
        }

        return $container->call($handler);
    }
}
