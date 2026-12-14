@extends('layouts.app')

@section('title', 'Tambah Dosen')
@section('page-title', 'Tambah Dosen')

@section('content')
<div class="card p-4 border-0 shadow-sm" style="max-width: 650px;">
    <form method="POST" action="{{ route('dosen.store') }}">
        @csrf
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">NIDN (Username Login)</label>
                <input type="text" name="nidn" class="form-control" placeholder="Contoh: 0412089099" value="{{ old('nidn') }}" required>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">Program Studi</label>
                <select name="program_studi" class="form-select" required>
                    @foreach ($prodiList as $prodi)
                        <option value="{{ $prodi }}" @selected(old('program_studi') === $prodi)>{{ $prodi }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-semibold">Nama Lengkap & Gelar</label>
            <input type="text" name="nama_lengkap" class="form-control" placeholder="Contoh: Dr. Ahmad Fauzi, M.Kom." value="{{ old('nama_lengkap') }}" required>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">Email (Opsional)</label>
                <input type="email" name="email" class="form-control" placeholder="Otomatis jika dikosongkan" value="{{ old('email') }}">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">No. HP / WhatsApp</label>
                <input type="text" name="no_hp" class="form-control" placeholder="08123456789" value="{{ old('no_hp') }}">
            </div>
        </div>

        <div class="mb-4">
            <label class="form-label fw-semibold">Password Awal Akun</label>
            <input type="text" name="password" class="form-control" placeholder="Masukkan password awal (min. 6 karakter)" value="{{ old('password') }}" required>
            <small class="text-muted">Admin dapat menentukan langsung password awal login dosen.</small>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-purple">Simpan Dosen</button>
            <a href="{{ route('dosen.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
</div>
@endsection