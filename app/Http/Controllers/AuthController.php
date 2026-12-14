<?php

namespace App\Http\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PDOException;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check() || session()->has('user')) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        try {
            DB::connection()->getPdo();
            $loginId = trim($credentials['username']);
            $user = User::where('username', $loginId)
                ->orWhere('email', $loginId)
                ->first();
        } catch (QueryException | PDOException $e) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors([
                    'username' => 'Koneksi ke database MySQL gagal. Pastikan MySQL di XAMPP sudah menyala (Start).',
                ]);
        }

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Username/NIM/NIDN/Email atau password salah.']);
        }

        if ($user->is_active === false) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Akun Anda berstatus nonaktif. Silakan hubungi Admin akademik.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $request->session()->put('user', [
            'id'       => $user->id,
            'username' => $user->username,
            'nama'     => $user->name,
            'role'     => $user->role,
        ]);

        return redirect()->intended(route('dashboard'));
    }

    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = trim($request->email);
        $user  = User::where('email', $email)->first();

        if (!$user) {
            return back()
                ->withInput()
                ->withErrors(['email' => 'Alamat email tersebut tidak terdaftar di sistem.']);
        }

        $plainToken = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            [
                'token'      => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        $resetUrl = route('password.reset', ['token' => $plainToken]) . '?email=' . urlencode($user->email);

        try {
            Mail::raw(
                "Halo {$user->name},\n\n" .
                "Kami menerima permintaan untuk mengatur ulang password akun Sistem Presensi Universitas Cahaya Surya Anda.\n\n" .
                "Silakan buka tautan berikut untuk membuat password baru (berlaku 60 menit):\n" .
                "{$resetUrl}\n\n" .
                "Jika Anda tidak merasa meminta reset password, abaikan email ini.",
                function ($message) use ($user) {
                    $message->to($user->email)
                        ->subject('Reset Password - Sistem Presensi UCS');
                }
            );
        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->withErrors(['email' => 'Gagal mengirim email: ' . $e->getMessage()]);
        }

        $extraInfo = config('mail.default') === 'log'
            ? ' (Mode Log aktif: link reset tersimpan di storage/logs/laravel.log)'
            : ' Silakan periksa kotak masuk atau folder Spam email Anda.';

        return back()->with('success', 'Tautan reset password telah dikirim ke ' . $user->email . '.' . $extraInfo);
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token'    => 'required|string',
            'email'    => 'required|email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', trim($request->email))
            ->first();

        if (!$record || !Hash::check($request->token, $record->token)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Token reset password tidak valid atau sudah digunakan.']);
        }

        if ($record->created_at && Carbon::parse($record->created_at)->addMinutes(60)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $request->email)->delete();
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Tautan reset password sudah kedaluwarsa (lebih dari 60 menit). Silakan minta ulang.']);
        }

        $user = User::where('email', trim($request->email))->first();
        if (!$user) {
            return back()->withErrors(['email' => 'Akun pengguna tidak ditemukan.']);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        return redirect()->route('login')->with('success', 'Password berhasil diatur ulang! Silakan login dengan password baru Anda.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->forget('user');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda berhasil keluar dari sistem.');
    }
}