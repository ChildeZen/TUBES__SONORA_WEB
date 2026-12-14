<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthApiController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'role' => 'user',
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Pendaftaran berhasil.',
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $password = (string) $request->validated('password', '');

        if (Auth::attempt(['email' => $email, 'password' => $password])) {
            $request->session()->regenerate();

            return response()->json([
                'message' => 'Login berhasil.',
                'user' => (new UserResource(Auth::user()))->resolve($request),
            ]);
        }

        $user = User::query()->where('email', $email)->first();
        if ($user && $user->password === null) {
            return response()->json([
                'error' => 'Akun ini terdaftar melalui Google. Silakan masuk dengan tombol Lanjutkan dengan Google.',
            ], 401);
        }

        return response()->json(['error' => 'Email atau password salah.'], 401);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logout berhasil.']);
    }
}
