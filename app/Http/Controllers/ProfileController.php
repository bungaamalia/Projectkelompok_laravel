<?php

namespace App\Http\Controllers;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    private function currentUser(): ?User
    {
        return Auth::user() ?? User::where('username', session('user.username'))->first();
    }

    public function index()
    {
        $userModel = $this->currentUser();

        if (!$userModel) {
            return redirect()->route('login')->withErrors(['username' => 'Sesi login telah berakhir.']);
        }

        $prodi = 'Administrasi Akademik';

        if ($userModel->role === 'Mahasiswa') {
            $mhs = Mahasiswa::where('id_user', $userModel->id)
                ->orWhere('nim', $userModel->username)
                ->first();
            $prodi = $mhs->program_studi ?? 'Teknik Informatika';
        } elseif ($userModel->role === 'Dosen') {
            $dsn = Dosen::where('id_user', $userModel->id)
                ->orWhere('nidn', $userModel->username)
                ->first();
            $prodi = $dsn->program_studi ?? 'Teknik Informatika';
        }

        $user = [
            'nama'     => $userModel->name,
            'role'     => $userModel->role,
            'username' => $userModel->username,
            'email'    => $userModel->email,
            'prodi'    => $prodi,
            'no_hp'    => $userModel->no_hp ?? '-',
        ];

        return view('profile.index', compact('user'));
    }

    public function update(Request $request)
    {
        $userModel = $this->currentUser();

        if (!$userModel) {
            return redirect()->route('login');
        }

        $request->validate([
            'nama'  => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userModel->id)],
            'no_hp' => 'required|string|max:20',
        ]);

        $userModel->update([
            'name'  => $request->nama,
            'email' => trim($request->email),
            'no_hp' => $request->no_hp,
        ]);

        session(['user.nama' => $request->nama]);

        return back()->with('success', 'Profil & email pemulihan berhasil diperbarui.');
    }

    public function password(Request $request)
    {
        $request->validate([
            'password_lama' => 'required|string',
            'password_baru' => 'required|string|min:6',
        ]);

        $userModel = $this->currentUser();

        if (!$userModel || !Hash::check($request->password_lama, $userModel->password)) {
            return back()->withErrors(['password_lama' => 'Password saat ini tidak sesuai.']);
        }

        $userModel->update([
            'password' => Hash::make($request->password_baru),
        ]);

        return back()->with('success', 'Password akun berhasil diperbarui.');
    }

    public function storeUser(Request $request)
    {
        if (session('user.role') !== 'Admin') {
            abort(403, 'Akses ditolak.');
        }

        $request->validate([
            'username' => 'required|string|max:30|unique:users,username',
            'nama'     => 'required|string|max:255',
            'role'     => 'required|in:Mahasiswa,Dosen,Admin',
            'prodi'    => 'required|string|max:100',
            'no_hp'    => 'nullable|string|max:20',
        ]);

        DB::transaction(function () use ($request) {
            $username = trim($request->username);
            $domain   = match ($request->role) {
                'Mahasiswa' => 'student.ucs.ac.id',
                'Dosen'     => 'dosen.ucs.ac.id',
                default     => 'ucs.ac.id',
            };

            $newUser = User::create([
                'username'  => $username,
                'name'      => $request->nama,
                'email'     => strtolower($username) . '@' . $domain,
                'role'      => $request->role,
                'no_hp'     => $request->no_hp ?: null,
                'is_active' => true,
                'password'  => Hash::make('password'),
            ]);

            if ($request->role === 'Mahasiswa') {
                Mahasiswa::create([
                    'nim'             => $username,
                    'id_user'         => $newUser->id,
                    'program_studi'   => $request->prodi,
                    'angkatan'        => (int) date('Y'),
                    'semester'        => 1,
                    'status_akademik' => 'Aktif',
                ]);
            } elseif ($request->role === 'Dosen') {
                Dosen::create([
                    'nidn'          => $username,
                    'id_user'       => $newUser->id,
                    'program_studi' => $request->prodi,
                ]);
            }
        });

        return back()->with('success', 'Akun pengguna baru berhasil dibuat.');
    }
}