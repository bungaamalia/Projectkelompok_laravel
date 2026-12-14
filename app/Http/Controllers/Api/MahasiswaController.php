<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use App\Models\Mahasiswa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MahasiswaController extends Controller
{
    public function index(Request $request)
    {
        $data = Mahasiswa::with('user:id,name,email,no_hp,is_active')
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('nim', 'like', "%$s%")
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%$s%"));
            }))
            ->when($request->program_studi, fn ($q, $v) => $q->where('program_studi', $v))
            ->when($request->angkatan, fn ($q, $v) => $q->where('angkatan', $v))
            ->orderBy('nim')
            ->paginate($request->integer('per_page', 10));

        return new ApiResource(true, 'Daftar mahasiswa', $data);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'nim'           => 'required|string|max:20|unique:mahasiswas,nim|unique:users,username',
            'nama'          => 'required|string|max:100',
            'email'         => 'required|email|unique:users,email',
            'password'      => 'nullable|string|min:8',
            'program_studi' => 'required|string|max:100',
            'angkatan'      => 'required|digits:4',
            'no_hp'         => 'nullable|string|max:20',
        ]);

        $mhs = DB::transaction(function () use ($d) {
            $user = User::create([
                'name'     => $d['nama'],
                'username' => $d['nim'],
                'email'    => $d['email'],
                'role'     => 'Mahasiswa',
                'password' => $d['password'] ?? $d['nim'],
                'no_hp'    => $d['no_hp'] ?? null,
            ]);

            return Mahasiswa::create([
                'nim'           => $d['nim'],
                'id_user'       => $user->id,
                'program_studi' => $d['program_studi'],
                'angkatan'      => $d['angkatan'],
            ]);
        });

        return (new ApiResource(true, 'Mahasiswa ditambahkan', $mhs->load('user')))
            ->response()->setStatusCode(201);
    }

    public function show(Mahasiswa $mahasiswa)
    {
        return new ApiResource(true, 'Detail mahasiswa', $mahasiswa->load('user'));
    }

    public function update(Request $request, Mahasiswa $mahasiswa)
    {
        $d = $request->validate([
            'nama'          => 'required|string|max:100',
            'email'         => ['required', 'email', Rule::unique('users', 'email')->ignore($mahasiswa->id_user)],
            'program_studi' => 'required|string|max:100',
            'angkatan'      => 'required|digits:4',
            'no_hp'         => 'nullable|string|max:20',
            'password'      => 'nullable|string|min:8',
        ]);

        $mahasiswa->user->update(array_filter([
            'name'     => $d['nama'],
            'email'    => $d['email'],
            'no_hp'    => $d['no_hp'] ?? null,
            'password' => $d['password'] ?? null,
        ], fn ($v) => $v !== null));

        $mahasiswa->update([
            'program_studi' => $d['program_studi'],
            'angkatan'      => $d['angkatan'],
        ]);

        return new ApiResource(true, 'Mahasiswa diperbarui', $mahasiswa->load('user'));
    }

    public function destroy(Mahasiswa $mahasiswa)
    {
        $mahasiswa->user->update(['is_active' => false]);
        $mahasiswa->user->tokens()->delete();

        return new ApiResource(true, 'Akun mahasiswa dinonaktifkan', null);
    }
}
