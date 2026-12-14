<?php

namespace App\Http\Controllers;

use App\Models\Mahasiswa;
use App\Models\Prodi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class MahasiswaController extends Controller
{
    private function getProdiOptions(): array
    {
        $prodis = Prodi::orderBy('nama_prodi')->pluck('nama_prodi')->toArray();

        return !empty($prodis) ? $prodis : ['Teknik Informatika', 'Sistem Informasi', 'Teknologi Informasi'];
    }

    public function index(Request $request)
    {
        $keyword  = trim((string) $request->query('keyword', ''));
        $semester = trim((string) $request->query('semester', ''));
        $status   = trim((string) $request->query('status', ''));

        $mahasiswa = Mahasiswa::with('user')
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($sub) use ($keyword) {
                    $sub->where('nim', 'like', "%{$keyword}%")
                        ->orWhere('program_studi', 'like', "%{$keyword}%")
                        ->orWhere('angkatan', 'like', "%{$keyword}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$keyword}%"));
                });
            })
            ->when($semester !== '', fn ($query) => $query->where('semester', (int) $semester))
            ->when($status !== '', fn ($query) => $query->where('status_akademik', $status))
            ->orderBy('semester')
            ->orderBy('nim')
            ->get();

        // Hitung ringkasan jumlah mahasiswa per semester (1-8)
        $rekapSemester = Mahasiswa::select('semester', DB::raw('count(*) as total'))
            ->where('status_akademik', 'Aktif')
            ->groupBy('semester')
            ->pluck('total', 'semester')
            ->toArray();

        return view('mahasiswa.index', compact('mahasiswa', 'keyword', 'semester', 'status', 'rekapSemester'));
    }

    public function create()
    {
        $prodiList = $this->getProdiOptions();

        return view('mahasiswa.create', compact('prodiList'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nim'             => 'required|string|max:20|unique:mahasiswas,nim|unique:users,username',
            'nama_lengkap'    => 'required|string|max:255',
            'email'           => 'nullable|email|max:255|unique:users,email',
            'no_hp'           => 'nullable|string|max:20',
            'program_studi'   => 'required|string|max:100',
            'angkatan'        => 'required|integer|min:2000|max:2099',
            'semester'        => 'required|integer|min:1|max:8',
            'status_akademik' => 'required|in:Aktif,Cuti,Lulus',
            'password'        => 'required|string|min:6',
        ]);

        DB::transaction(function () use ($request) {
            $nim   = trim($request->nim);
            $email = $request->filled('email') ? trim($request->email) : strtolower($nim) . '@student.ucs.ac.id';

            $user = User::create([
                'username'  => $nim,
                'name'      => $request->nama_lengkap,
                'email'     => $email,
                'no_hp'     => $request->no_hp ?: null,
                'role'      => 'Mahasiswa',
                'is_active' => $request->status_akademik !== 'Lulus',
                'password'  => Hash::make($request->password),
            ]);

            Mahasiswa::create([
                'nim'             => $nim,
                'id_user'         => $user->id,
                'program_studi'   => $request->program_studi,
                'angkatan'        => $request->angkatan,
                'semester'        => (int) $request->semester,
                'status_akademik' => $request->status_akademik,
            ]);
        });

        return redirect()->route('mahasiswa.index')->with('success', 'Data mahasiswa & akun login berhasil ditambahkan.');
    }

    public function edit($nim)
    {
        $mahasiswa = Mahasiswa::with('user')->findOrFail($nim);
        $prodiList = $this->getProdiOptions();

        return view('mahasiswa.edit', compact('mahasiswa', 'prodiList'));
    }

    public function update(Request $request, $nim)
    {
        $mahasiswa = Mahasiswa::with('user')->findOrFail($nim);

        $request->validate([
            'nama_lengkap'    => 'required|string|max:255',
            'email'           => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($mahasiswa->id_user)],
            'no_hp'           => 'nullable|string|max:20',
            'program_studi'   => 'required|string|max:100',
            'angkatan'        => 'required|integer|min:2000|max:2099',
            'semester'        => 'required|integer|min:1|max:8',
            'status_akademik' => 'required|in:Aktif,Cuti,Lulus',
            'password'        => 'nullable|string|min:6',
        ]);

        DB::transaction(function () use ($request, $mahasiswa) {
            $mahasiswa->update([
                'program_studi'   => $request->program_studi,
                'angkatan'        => $request->angkatan,
                'semester'        => (int) $request->semester,
                'status_akademik' => $request->status_akademik,
            ]);

            if ($mahasiswa->user) {
                $userData = [
                    'name'      => $request->nama_lengkap,
                    'email'     => trim($request->email),
                    'no_hp'     => $request->no_hp ?: null,
                    'is_active' => $request->status_akademik !== 'Lulus',
                ];
                if ($request->filled('password')) {
                    $userData['password'] = Hash::make($request->password);
                }
                $mahasiswa->user->update($userData);
            }
        });

        return redirect()->route('mahasiswa.index')->with('success', 'Data mahasiswa berhasil diperbarui.');
    }

    public function naikSemester()
    {
        DB::transaction(function () {
            // Mahasiswa aktif semester 8 otomatis dinyatakan Lulus
            $lulusNims = Mahasiswa::where('status_akademik', 'Aktif')
                ->where('semester', '>=', 8)
                ->pluck('id_user');

            Mahasiswa::where('status_akademik', 'Aktif')
                ->where('semester', '>=', 8)
                ->update(['status_akademik' => 'Lulus']);

            if ($lulusNims->isNotEmpty()) {
                User::whereIn('id', $lulusNims)->update(['is_active' => false]);
            }

            // Mahasiswa aktif semester 1-7 naik 1 tingkat
            Mahasiswa::where('status_akademik', 'Aktif')
                ->where('semester', '<', 8)
                ->increment('semester');
        });

        return back()->with('success', 'Kenaikan semester massal berhasil! Mahasiswa Aktif naik 1 semester (Semester 8 berstatus Lulus).');
    }

    public function destroy($nim)
    {
        $mahasiswa = Mahasiswa::with('user')->findOrFail($nim);

        DB::transaction(function () use ($mahasiswa) {
            $user = $mahasiswa->user;
            $mahasiswa->delete();

            if ($user) {
                $user->delete();
            }
        });

        return redirect()->route('mahasiswa.index')->with('success', 'Data mahasiswa berhasil dihapus.');
    }
}