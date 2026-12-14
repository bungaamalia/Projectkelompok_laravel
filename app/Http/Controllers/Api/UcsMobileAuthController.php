<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UcsMobileAuthController extends Controller
{
    private function findUserByIdentity(string $identity): ?object
    {
        if (!Schema::hasTable('users')) {
            return null;
        }

        $q = DB::table('users')->where(function ($sub) use ($identity) {
            if (Schema::hasColumn('users', 'email')) {
                $sub->orWhere('email', $identity);
            }
            if (Schema::hasColumn('users', 'username')) {
                $sub->orWhere('username', $identity);
            }
        });
        $user = $q->first();
        if ($user) {
            return $user;
        }

        // Cek tabel mahasiswas jika user mencari lewat NIM/email mahasiswa
        foreach (['mahasiswas', 'mahasiswa'] as $mTbl) {
            if (Schema::hasTable($mTbl)) {
                $mRow = DB::table($mTbl)->where(function ($sub) use ($mTbl, $identity) {
                    if (Schema::hasColumn($mTbl, 'nim')) {
                        $sub->orWhere('nim', $identity);
                    }
                    if (Schema::hasColumn($mTbl, 'email')) {
                        $sub->orWhere('email', $identity);
                    }
                })->first();

                if ($mRow) {
                    $uid = $mRow->id_user ?? ($mRow->user_id ?? null);
                    if ($uid) {
                        $u = DB::table('users')->where('id', $uid)->first();
                        if ($u) {
                            return $u;
                        }
                    }
                    if (!empty($mRow->nim) && Schema::hasColumn('users', 'username')) {
                        $u = DB::table('users')->where('username', $mRow->nim)->first();
                        if ($u) {
                            return $u;
                        }
                    }
                }
            }
        }

        // Cek tabel dosens jika user mencari lewat NIDN/email dosen
        foreach (['dosens', 'dosen'] as $dTbl) {
            if (Schema::hasTable($dTbl)) {
                $dRow = DB::table($dTbl)->where(function ($sub) use ($dTbl, $identity) {
                    if (Schema::hasColumn($dTbl, 'nidn')) {
                        $sub->orWhere('nidn', $identity);
                    }
                    if (Schema::hasColumn($dTbl, 'nip')) {
                        $sub->orWhere('nip', $identity);
                    }
                    if (Schema::hasColumn($dTbl, 'email')) {
                        $sub->orWhere('email', $identity);
                    }
                })->first();

                if ($dRow) {
                    $uid = $dRow->id_user ?? ($dRow->user_id ?? null);
                    if ($uid) {
                        $u = DB::table('users')->where('id', $uid)->first();
                        if ($u) {
                            return $u;
                        }
                    }
                    $nidn = $dRow->nidn ?? ($dRow->nip ?? null);
                    if (!empty($nidn) && Schema::hasColumn('users', 'username')) {
                        $u = DB::table('users')->where('username', $nidn)->first();
                        if ($u) {
                            return $u;
                        }
                    }
                }
            }
        }

        return null;
    }

    private function makeResetToken(object $user): string
    {
        $exp = time() + 1800; // berlaku 30 menit
        $payload = $user->id . '|' . $exp;
        $secret = (string) config('app.key', 'ucs-akademik-secret') . '|' . (string) ($user->password ?? '');
        $sig = hash_hmac('sha256', $payload, $secret);
        return base64_encode($payload . '|' . $sig);
    }

    private function verifyResetToken(string $token): ?object
    {
        $decoded = base64_decode($token, true);
        if (!$decoded || substr_count($decoded, '|') !== 2) {
            return null;
        }
        [$userId, $exp, $sig] = explode('|', $decoded, 3);
        if ((int) $exp < time()) {
            return null;
        }
        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return null;
        }
        $payload = $user->id . '|' . $exp;
        $secret = (string) config('app.key', 'ucs-akademik-secret') . '|' . (string) ($user->password ?? '');
        $expectedSig = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expectedSig, $sig) ? $user : null;
    }

    public function forgotPassword(Request $request)
    {
        $identity = trim((string) ($request->input('identity') ?? $request->input('email') ?? $request->input('username') ?? ''));
        if ($identity === '') {
            return response()->json([
                'status'  => false,
                'message' => 'Masukkan Email, NIM, atau NIDN yang terdaftar.',
            ], 422);
        }

        $user = $this->findUserByIdentity($identity);
        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Akun tidak ditemukan. Periksa kembali Email, NIM, atau NIDN Anda.',
            ], 404);
        }

        $token = $this->makeResetToken($user);

        // Simpan juga ke tabel password_reset_tokens / password_resets jika tersedia di database
        $emailVal = (string) ($user->email ?? '');
        if ($emailVal !== '') {
            foreach (['password_reset_tokens', 'password_resets'] as $rtTbl) {
                if (Schema::hasTable($rtTbl) && Schema::hasColumn($rtTbl, 'email') && Schema::hasColumn($rtTbl, 'token')) {
                    try {
                        DB::table($rtTbl)->updateOrInsert(
                            ['email' => $emailVal],
                            ['token' => Hash::make($token), 'created_at' => now()]
                        );
                    } catch (\Throwable $e) {
                    }
                }
            }
        }

        return response()->json([
            'status'      => true,
            'message'     => 'Akun ditemukan. Silakan buat password baru.',
            'reset_token' => $token,
            'user'        => [
                'id'       => (string) $user->id,
                'name'     => (string) ($user->name ?? $user->username ?? 'Pengguna UCS'),
                'username' => (string) ($user->username ?? ''),
                'email'    => (string) ($user->email ?? ''),
                'role'     => strtoupper((string) ($user->role ?? 'USER')),
            ],
        ]);
    }

    public function resetPassword(Request $request)
    {
        $token = trim((string) $request->input('reset_token', ''));
        $password = (string) $request->input('password', '');
        $confirm = (string) $request->input('password_confirmation', '');

        if ($token === '') {
            return response()->json([
                'status'  => false,
                'message' => 'Sesi verifikasi tidak valid. Ulangi pencarian akun.',
            ], 422);
        }

        if (strlen($password) < 6) {
            return response()->json([
                'status'  => false,
                'message' => 'Password baru minimal 6 karakter.',
            ], 422);
        }

        if ($password !== $confirm) {
            return response()->json([
                'status'  => false,
                'message' => 'Konfirmasi password tidak cocok.',
            ], 422);
        }

        $user = $this->verifyResetToken($token);
        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Sesi reset password sudah kedaluwarsa. Silakan verifikasi akun kembali.',
            ], 401);
        }

        $upd = ['password' => Hash::make($password)];
        if (Schema::hasColumn('users', 'updated_at')) {
            $upd['updated_at'] = now();
        }
        DB::table('users')->where('id', $user->id)->update($upd);

        if (!empty($user->email)) {
            foreach (['password_reset_tokens', 'password_resets'] as $rtTbl) {
                if (Schema::hasTable($rtTbl) && Schema::hasColumn($rtTbl, 'email')) {
                    try {
                        DB::table($rtTbl)->where('email', $user->email)->delete();
                    } catch (\Throwable $e) {
                    }
                }
            }
        }

        return response()->json([
            'status'  => true,
            'message' => 'Password berhasil diperbarui! Silakan login dengan password baru.',
        ]);
    }
}