<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class FotoProfilController extends Controller
{
    private function resolveUser(): ?User
    {
        if (Auth::check()) {
            return Auth::user();
        }

        $username = session('user.username');
        return $username ? User::where('username', $username)->first() : null;
    }

    public function update(Request $request)
    {
        $request->validate([
            'foto_profil' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'foto_profil.required' => 'Silakan pilih file gambar terlebih dahulu.',
            'foto_profil.image'    => 'File harus berupa gambar yang valid.',
            'foto_profil.mimes'    => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'foto_profil.max'      => 'Ukuran foto maksimal 2 MB.',
        ]);

        $user = $this->resolveUser();
        if (!$user) {
            return back()->withErrors(['foto_profil' => 'Sesi pengguna tidak ditemukan. Silakan login ulang.']);
        }

        if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
            Storage::disk('public')->delete($user->foto_profil);
        }

        $path = $request->file('foto_profil')->store('foto-profil', 'public');
        $user->update(['foto_profil' => $path]);

        if (session()->has('user')) {
            session(['user.foto_profil' => $path]);
        }

        return back()->with('success', 'Foto profil berhasil diperbarui.');
    }

    public function destroy()
    {
        $user = $this->resolveUser();
        if (!$user) {
            return back()->withErrors(['foto_profil' => 'Sesi pengguna tidak ditemukan.']);
        }

        if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
            Storage::disk('public')->delete($user->foto_profil);
        }

        $user->update(['foto_profil' => null]);

        if (session()->has('user')) {
            session(['user.foto_profil' => null]);
        }

        return back()->with('success', 'Foto profil berhasil dihapus.');
    }
}