<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username'    => 'required|string',
            'password'    => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $loginId = trim($credentials['username']);

        $user = User::where('username', $loginId)
            ->orWhere('email', $loginId)
            ->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username/NIM/NIDN atau password salah.',
                'data'    => null,
            ], 401);
        }

        if ($user->is_active === false) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Hubungi Admin.',
                'data'    => null,
            ], 403);
        }

        $tokenName = $credentials['device_name'] ?? 'mobile-app';
        $token     = $user->createToken($tokenName)->plainTextToken;

        return new ApiResource(true, 'Login berhasil', [
            'token'      => $token,
            'token_type' => 'Bearer',
            'user'       => $user->load(['mahasiswa', 'dosen'])->toProfile(),
        ]);
    }

    public function sso(Request $request)
    {
        $data = $request->validate([
            'email'       => 'required|email',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::where('email', trim($data['email']))->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Email SSO tidak terdaftar di sistem.',
                'data'    => null,
            ], 404);
        }

        if ($user->is_active === false) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan.',
                'data'    => null,
            ], 403);
        }

        $token = $user->createToken($data['device_name'] ?? 'sso-client')->plainTextToken;

        return new ApiResource(true, 'Login SSO berhasil', [
            'token'      => $token,
            'token_type' => 'Bearer',
            'user'       => $user->load(['mahasiswa', 'dosen'])->toProfile(),
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
        ]);

        $user = User::where('email', trim($data['email']))->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Email tidak ditemukan di database.',
                'data'    => null,
            ], 404);
        }

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            [
                'token'      => Hash::make(Str::random(32)),
                'created_at' => now(),
            ]
        );

        return new ApiResource(true, 'Permintaan reset password telah dicatat.', null);
    }

    public function me(Request $request)
    {
        return new ApiResource(
            true,
            'Data pengguna aktif',
            $request->user()->load(['mahasiswa', 'dosen'])->toProfile()
        );
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return new ApiResource(true, 'Logout berhasil', null);
    }
}