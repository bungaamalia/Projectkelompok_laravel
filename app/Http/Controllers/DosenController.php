<?php

namespace App\Http\Controllers;

use App\Models\Dosen;
use App\Models\Prodi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class DosenController extends Controller
{
    private function getProdiOptions(): array
    {
        $prodis = Prodi::orderBy('nama_prodi')->pluck('nama_prodi')->toArray();

        return !empty($prodis) ? $prodis : ['Teknik Informatika', 'Sistem Informasi', 'Teknologi Informasi'];
    }

    public function index(Request $request)
    {
        $keyword = trim((string) $request->query('keyword', ''));

        $dosen = Dosen::with(['user', 'jadwals.mataKuliah'])
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where('nidn', 'like', "%{$keyword}%")
                    ->orWhere('program_studi', 'like', "%{$keyword}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$keyword}%"))
                    ->orWhereHas('jadwals.mataKuliah', fn ($mk) => $mk->where('nama_mk', 'like', "%{$keyword}%"));
            })
            ->orderBy('nidn')
            ->get();

        return view('dosen.index', compact('dosen', 'keyword'));
    }

    public function create()
    {
        $prodiList = $this->getProdiOptions();

        return view('dosen.create', compact('prodiList'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nidn'          => 'required|string|max:20|unique:dosens,nidn|unique:users,username',
            'nama_lengkap'  => 'required|string|max:255',
            'email'         => 'nullable|email|max:255|unique:users,email',
            'no_hp'         => 'nullable|string|max:20',
            'program_studi' => 'required|string|max:100',
            'password'      => 'required|string|min:6',
        ]);

        DB::transaction(function () use ($request) {
            $nidn  = trim($request->nidn);
            $email = $request->filled('email') ? trim($request->email) : strtolower($nidn) . '@dosen.ucs.ac.id';

            $user = User::create([
                'username'  => $nidn,
                'name'      => $request->nama_lengkap,
                'email'     => $email,
                'no_hp'     => $request->no_hp ?: null,
                'role'      => 'Dosen',
                'is_active' => true,
                'password'  => Hash::make($request->password),
            ]);

            Dosen::create([
                'nidn'          => $nidn,
                'id_user'       => $user->id,
                'program_studi' => $request->program_studi,
            ]);
        });

        return redirect()->route('dosen.index')->with('success', 'Data dosen & akun login berhasil ditambahkan.');
    }

    public function edit($nidn)
    {
        $dosen     = Dosen::with('user')->findOrFail($nidn);
        $prodiList = $this->getProdiOptions();

        return view('dosen.edit', compact('dosen', 'prodiList'));
    }

    public function update(Request $request, $nidn)
    {
        $dosen = Dosen::with('user')->findOrFail($nidn);

        $request->validate([
            'nama_lengkap'  => 'required|string|max:255',
            'email'         => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($dosen->id_user)],
            'no_hp'         => 'nullable|string|max:20',
            'program_studi' => 'required|string|max:100',
            'password'      => 'nullable|string|min:6',
        ]);

        DB::transaction(function () use ($request, $dosen) {
            $dosen->update([
                'program_studi' => $request->program_studi,
            ]);

            if ($dosen->user) {
                $userData = [
                    'name'  => $request->nama_lengkap,
                    'email' => trim($request->email),
                    'no_hp' => $request->no_hp ?: null,
                ];
                if ($request->filled('password')) {
                    $userData['password'] = Hash::make($request->password);
                }
                $dosen->user->update($userData);
            }
        });

        return redirect()->route('dosen.index')->with('success', 'Data dosen berhasil diperbarui.');
    }

    public function destroy($nidn)
    {
        $dosen = Dosen::with('user')->findOrFail($nidn);

        DB::transaction(function () use ($dosen) {
            $user = $dosen->user;
            $dosen->delete();

            if ($user) {
                $user->delete();
            }
        });

        return redirect()->route('dosen.index')->with('success', 'Data dosen berhasil dihapus.');
    }
}