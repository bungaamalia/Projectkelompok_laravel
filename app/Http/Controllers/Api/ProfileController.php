<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return new ApiResource(true, 'Profil pengguna', $request->user()->load(['mahasiswa', 'dosen'])->toProfile());
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'nama'  => 'sometimes|string|max:100',
            'no_hp' => 'sometimes|nullable|string|max:20',
            'foto'  => 'sometimes|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($request->hasFile('foto')) {
            if ($user->foto) {
                Storage::disk('public')->delete($user->foto);
            }
            $user->foto = $request->file('foto')->store('foto-profil', 'public');
        }

        if (isset($data['nama'])) {
            $user->name = $data['nama'];
        }
        if (array_key_exists('no_hp', $data)) {
            $user->no_hp = $data['no_hp'];
        }
        $user->save();

        return new ApiResource(true, 'Profil diperbarui', $user->load(['mahasiswa', 'dosen'])->toProfile());
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'password_lama' => 'required|string',
            'password'      => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();

        if (! Hash::check($data['password_lama'], $user->password)) {
            return response()->json(['success' => false, 'message' => 'Password lama salah.'], 422);
        }

        $user->update(['password' => $data['password']]);

        // Token lain ikut dicabut, token yang sedang dipakai tetap berlaku
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return new ApiResource(true, 'Password berhasil diubah.', null);
    }
}