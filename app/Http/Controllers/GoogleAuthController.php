<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class GoogleAuthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $clientId = (string) config('services.google.client_id');
        if ($clientId === '') {
            return response()->json(['error' => 'Login Google belum dikonfigurasi. Isi GOOGLE_CLIENT_ID di file .env.'], 503);
        }

        $credential = trim((string) $request->input('credential', ''));
        if ($credential === '') {
            return response()->json(['error' => 'Token Google tidak valid.'], 422);
        }

        try {
            $payload = Http::acceptJson()
                ->timeout(10)
                ->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $credential])
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException) {
            return response()->json(['error' => 'Verifikasi akun Google gagal. Silakan coba lagi.'], 401);
        }

        $validIssuer = is_array($payload)
            && in_array($payload['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true);
        $emailVerified = is_array($payload)
            && (($payload['email_verified'] ?? false) === true || ($payload['email_verified'] ?? '') === 'true');
        $email = is_array($payload) ? strtolower(trim((string) ($payload['email'] ?? ''))) : '';
        $googleId = is_array($payload) ? trim((string) ($payload['sub'] ?? '')) : '';

        if (
            ! is_array($payload)
            || ! $validIssuer
            || ($payload['aud'] ?? '') !== $clientId
            || ! $emailVerified
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || $googleId === ''
        ) {
            return response()->json(['error' => 'Verifikasi akun Google gagal. Silakan coba lagi.'], 401);
        }

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            $name = explode('@', $email)[0];
        }
        $avatar = filter_var((string) ($payload['picture'] ?? ''), FILTER_VALIDATE_URL) ?: null;

        $user = User::query()->where('google_id', $googleId)->orWhere('email', $email)->first();
        if ($user) {
            if (! $user->google_id) {
                $user->google_id = $googleId;
            }
            $user->avatar = $avatar ?? $user->avatar;
            $user->save();
        } else {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => null,
                'role' => 'user',
                'google_id' => $googleId,
                'avatar' => $avatar,
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Login dengan Google berhasil.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'avatar' => $user->avatar,
            ],
        ]);
    }
}
