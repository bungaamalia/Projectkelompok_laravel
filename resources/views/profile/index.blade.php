@extends('layouts.app')

@section('title', 'Profil Saya')
@section('page-title', 'Pengelolaan Profil Pengguna')

@section('content')

{{-- KARTU PENGATURAN FOTO PROFIL --}}
@php
    $activeUserFoto = \Illuminate\Support\Facades\Auth::user()
        ?? \App\Models\User::where('username', session('user.username'))->first();
    $fotoProfilPath = $activeUserFoto?->foto_profil ?? session('user.foto_profil');
    $fotoProfilUrl  = $fotoProfilPath ? (str_starts_with((string)($fotoProfilPath), 'uploads/') ? asset($fotoProfilPath) : asset('storage/' . ltrim((string)($fotoProfilPath), '/'))) : null;
    $inisialProfil  = strtoupper(substr((string) ($activeUserFoto?->name ?? session('user.name', 'U')), 0, 2));
@endphp

<div class="card border-0 shadow-sm mb-4" id="card-pengaturan-foto-profil">
    <div class="card-body p-4">
        <div class="d-flex flex-column flex-md-row align-items-center gap-4">
            <div class="position-relative flex-shrink-0">
                @if ($fotoProfilUrl)
                    <img id="preview-foto-profil"
                         src="{{ $fotoProfilUrl }}"
                         alt="Foto Profil"
                         class="rounded-circle border shadow-sm"
                         style="width: 112px; height: 112px; object-fit: cover;">
                @else
                    <img id="preview-foto-profil"
                         src=""
                         alt="Foto Profil"
                         class="rounded-circle border shadow-sm d-none"
                         style="width: 112px; height: 112px; object-fit: cover;">
                    <div id="placeholder-inisial-profil"
                         class="rounded-circle bg-primary text-white fw-bold d-flex align-items-center justify-content-center shadow-sm"
                         style="width: 112px; height: 112px; font-size: 2rem;">
                        {{ $inisialProfil }}
                    </div>
                @endif
            </div>

            <div class="flex-grow-1 w-100 text-center text-md-start">
                <h5 class="fw-bold mb-1">Foto Profil Saya</h5>
                <p class="text-muted small mb-3">
                    Unggah foto formal atau kasual (JPG, PNG, atau WEBP, maksimal 2 MB). Foto akan tampil di profil akun dan aplikasi mobile.
                </p>

                <form method="POST" action="{{ route('profil.foto.update') }}" enctype="multipart/form-data" class="row g-2 align-items-center">
                    @csrf
                    <div class="col-md-7">
                        <input type="file"
                               name="foto_profil"
                               id="input-foto-profil"
                               class="form-control form-control-sm @error('foto_profil') is-invalid @enderror"
                               accept=".jpg,.jpeg,.png,.webp,image/*"
                               onchange="pratinjauFotoProfil(this)"
                               required>
                        @error('foto_profil')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-auto d-flex gap-2 justify-content-center justify-content-md-start">
                        <button type="submit" class="btn btn-purple btn-sm px-3">
                            <i class="fa-solid fa-camera me-1"></i> Simpan Foto
                        </button>
                    </div>
                </form>

                @if ($fotoProfilUrl)
                    <form method="POST" action="{{ route('profil.foto.destroy') }}" class="mt-2"
                          onsubmit="return confirm('Hapus foto profil saat ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="fa-solid fa-trash-can me-1"></i> Hapus Foto
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    function pratinjauFotoProfil(input) {
        if (!input.files || !input.files[0]) return;
        const reader = new FileReader();
        reader.onload = function (e) {
            const img = document.getElementById('preview-foto-profil');
            const placeholder = document.getElementById('placeholder-inisial-profil');
            if (img) {
                img.src = e.target.result;
                img.classList.remove('d-none');
            }
            if (placeholder) {
                placeholder.classList.add('d-none');
            }
        };
        reader.readAsDataURL(input.files[0]);
    }
</script>
<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Pengelolaan Profil Pengguna</h1>
    <p class="text-muted small">Kelola informasi data diri dan keamanan akun kamu</p>
</div>

<div class="row">
    <!-- INFO RINGKASAN PROFIL -->
    <div class="col-md-5 mb-4">
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center bg-white">
            <div class="avatar-circle mb-3 mx-auto d-flex align-items-center justify-content-center text-white rounded-circle shadow-sm" style="width: 80px; height: 80px; background-color: var(--purple); font-size: 2rem;">
                <i class="fa-solid fa-user"></i>
            </div>
            <h5 class="fw-bold m-0 text-dark">{{ $user['nama'] ?? 'Pengguna' }}</h5>
            <div class="mt-2">
                <span class="badge text-white px-3 py-2 rounded-2" style="background-color: var(--purple);">{{ $user['role'] ?? 'Mahasiswa' }}</span>
            </div>

            <table class="table table-borderless small mb-0 text-start mt-4">
                <tr>
                    <td class="text-muted">NIM / NIDN</td>
                    <td class="fw-bold text-end">{{ $user['username'] ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="text-muted">Program Studi</td>
                    <td class="fw-bold text-end">{{ $user['prodi'] ?? '-' }}</td>
                </tr>
                <tr>
                    <td class="text-muted">No. Handphone</td>
                    <td class="fw-bold text-end">{{ $user['no_hp'] ?? '-' }}</td>
                </tr>
            </table>
        </div>
    </div>

    <!-- FORM EDIT PROFIL & UBAH PASSWORD -->
    <div class="col-md-7 mb-4">
        <!-- Edit Profil -->
        <div class="card border-0 shadow-sm rounded-4 p-4 mb-4 bg-white">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-user-pen me-2 text-purple" style="color: var(--purple);"></i>Edit Informasi Kontak</h5>
            <form action="{{ route('profile.update') }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label class="form-label small fw-bold">NIM / NIDN</label>
                    <input type="text" class="form-control bg-light" value="{{ $user['username'] ?? '' }}" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Nama Lengkap</label>
                    <input type="text" name="nama" class="form-control" value="{{ old('nama', $user['nama'] ?? '') }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Program Studi</label>
                    <input type="text" class="form-control bg-light" value="{{ $user['prodi'] ?? '' }}" readonly>
                </div>
                <div class="mb-3">
                            <label class="form-label small fw-bold">Email (Untuk Reset Password)</label>
                            <input type="email" name="email" class="form-control" value="{{ old('email', $user['email'] ?? '') }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">No. HP / WhatsApp</label>
                    <input type="text" name="no_hp" class="form-control" value="{{ old('no_hp', $user['no_hp'] ?? '') }}" required>
                </div>
                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-purple px-4 py-2">Simpan Perubahan</button>
                </div>
            </form>
        </div>

        <!-- Ubah Password -->
        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
            <h5 class="fw-bold mb-3"><i class="fa-solid fa-lock me-2 text-purple" style="color: var(--purple);"></i>Ubah Password Akun</h5>
            <form action="{{ route('profile.password') }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label class="form-label small fw-bold">Password Saat Ini</label>
                    <input type="password" name="password_lama" class="form-control" required placeholder="••••••••">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Password Baru</label>
                    <input type="password" name="password_baru" class="form-control" required placeholder="Minimal 6 karakter">
                </div>
                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-outline-purple px-4 py-2">Perbarui Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- KHUSUS ROLE ADMIN: FORM TAMBAH AKUN PENGGUNA -->
@if(session('user.role') === 'Admin')
<div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
    <h5 class="fw-bold mb-3"><i class="fa-solid fa-user-plus me-2 text-purple" style="color: var(--purple);"></i>Tambah Akun Pengguna Baru (Khusus Admin)</h5>
    <form action="{{ route('profile.storeUser') }}" method="POST">
        @csrf
        <div class="row">
            <div class="col-md-3 mb-3">
                <label class="form-label small fw-bold">NIM / NIDN / Username</label>
                <input type="text" name="username" class="form-control" placeholder="Contoh: 24100009" required>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label small fw-bold">Nama Lengkap</label>
                <input type="text" name="nama" class="form-control" placeholder="Nama Pengguna" required>
            </div>
            <div class="col-md-2 mb-3">
                <label class="form-label small fw-bold">Role Akses</label>
                <select name="role" class="form-select" required>
                    <option value="Mahasiswa">Mahasiswa</option>
                    <option value="Dosen">Dosen</option>
                    <option value="Admin">Admin</option>
                </select>
            </div>
            <div class="col-md-2 mb-3">
                <label class="form-label small fw-bold">Program Studi</label>
                <input type="text" name="prodi" class="form-control" value="Teknik Informatika" required>
            </div>
            <div class="col-md-2 mb-3">
                <label class="form-label small fw-bold">No. HP (Opsional)</label>
                <input type="text" name="no_hp" class="form-control" placeholder="0812...">
            </div>
        </div>
        <button type="submit" class="btn btn-purple px-4 py-2"><i class="fa-solid fa-plus me-1"></i> Buat Akun Baru</button>
    </form>
</div>
@endif
@endsection