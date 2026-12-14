<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use App\Models\Dosen;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DosenController extends Controller
{
    public function index(Request $request)
    {
        $data = Dosen::with('user:id,name,email,no_hp,is_active')
            ->when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('nidn', 'like', "%$s%")
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%$s%"));
            }))
            ->when($request->program_studi, fn ($q, $v) => $q->where('program_studi', $v))
            ->orderBy('nidn')
            ->paginate($request->integer('per_page', 10));

        return new ApiResource(true, 'Daftar dosen', $data);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'nidn'          => 'required|string|max:20|unique:dosens,nidn|unique:users,username',
            'nama'          => 'required|string|max:100',
            'email'         => 'required|email|unique:users,email',
            'password'      => 'nullable|string|min:8',
            'program_studi' => 'required|string|max:100',
            'no_hp'         => 'nullable|string|max:20',
        ]);

        $dosen = DB::transaction(function () use ($d) {
            $user = User::create([
                'name'     => $d['nama'],
                'username' => $d['nidn'],
                'email'    => $d['email'],
                'role'     => 'Dosen',
                'password' => $d['password'] ?? $d['nidn'],
                'no_hp'    => $d['no_hp'] ?? null,
            ]);

            return Dosen::create([
                'nidn'          => $d['nidn'],
                'id_user'       => $user->id,
                'program_studi' => $d['program_studi'],
            ]);
        });

        return (new ApiResource(true, 'Dosen ditambahkan', $dosen->load('user')))
            ->response()->setStatusCode(201);
    }

    public function show(Dosen $dosen)
    {
        return new ApiResource(true, 'Detail dosen', $dosen->load('user'));
    }

    public function update(Request $request, Dosen $dosen)
    {
        $d = $request->validate([
            'nama'          => 'required|string|max:100',
            'email'         => ['required', 'email', Rule::unique('users', 'email')->ignore($dosen->id_user)],
            'program_studi' => 'required|string|max:100',
            'no_hp'         => 'nullable|string|max:20',
            'password'      => 'nullable|string|min:8',
        ]);

        $dosen->user->update(array_filter([
            'name'     => $d['nama'],
            'email'    => $d['email'],
            'no_hp'    => $d['no_hp'] ?? null,
            'password' => $d['password'] ?? null,
        ], fn ($v) => $v !== null));

        $dosen->update([
            'program_studi' => $d['program_studi'],
        ]);

        return new ApiResource(true, 'Dosen diperbarui', $dosen->load('user'));
    }

    public function destroy(Dosen $dosen)
    {
        $dosen->user->update(['is_active' => false]);
        $dosen->user->tokens()->delete();

        return new ApiResource(true, 'Akun dosen dinonaktifkan', null);
    }
}
