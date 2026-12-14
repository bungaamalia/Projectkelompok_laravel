@extends('layouts.app')

@section('title', 'Tambah Mahasiswa')
@section('page-title', 'Tambah Mahasiswa')

@section('content')
<div class="card p-4 border-0 shadow-sm" style="max-width: 680px;">
    <form method="POST" action="{{ route('mahasiswa.store') }}">
        @csrf
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">NIM (Username Login)</label>
                <input type="text" name="nim" class="form-control" placeholder="Contoh: 24100025" value="{{ old('nim') }}" required>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">Nama Lengkap Mahasiswa</label>
                <input type="text" name="nama_lengkap" class="form-control" placeholder="Nama lengkap mahasiswa" value="{{ old('nama_lengkap') }}" required>
            </div>
        </div>

        <div class="row">
            <div class="col-md-5 mb-3">
                <label class="form-label fw-semibold">Program Studi</label>
                <select name="program_studi" class="form-select" required>
                    @foreach ($prodiList as $prodi)
                        <option value="{{ $prodi }}" @selected(old('program_studi') === $prodi)>{{ $prodi }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label fw-semibold">Angkatan</label>
                <input type="number" name="angkatan" class="form-control" min="2000" max="2099" value="{{ old('angkatan', date('Y')) }}" required>
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-semibold">Semester Aktif</label>
                <select name="semester" class="form-select" required>
                    @for ($s = 1; $s <= 8; $s++)
                        <option value="{{ $s }}" @selected(old('semester', 1) == $s)>Semester {{ $s }}</option>
                    @endfor
                </select>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4 mb-3">
                <label class="form-label fw-semibold">Status Akademik</label>
                <select name="status_akademik" class="form-select" required>
                    @foreach (['Aktif', 'Cuti', 'Lulus'] as $st)
                        <option value="{{ $st }}" @selected(old('status_akademik', 'Aktif') === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-semibold">Email (Opsional)</label>
                <input type="email" name="email" class="form-control" placeholder="Otomatis jika kosong" value="{{ old('email') }}">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label fw-semibold">No. HP / WhatsApp</label>
                <input type="text" name="no_hp" class="form-control" placeholder="08123456789" value="{{ old('no_hp') }}">
            </div>
        </div>

        <div class="mb-4">
            <label class="form-label fw-semibold">Password Awal Akun</label>
            <input type="text" name="password" class="form-control" placeholder="Masukkan password awal (min. 6 karakter)" value="{{ old('password') }}" required>
            <small class="text-muted">Admin dapat menentukan sendiri password awal login mahasiswa.</small>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-purple">Simpan Mahasiswa</button>
            <a href="{{ route('mahasiswa.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
</div>
@endsection