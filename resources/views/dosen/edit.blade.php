@extends('layouts.app')

@section('title', 'Edit Dosen')
@section('page-title', 'Edit Dosen')

@section('content')
<div class="card p-4 border-0 shadow-sm" style="max-width: 650px;">
    <form method="POST" action="{{ route('dosen.update', $dosen->nidn) }}">
        @csrf
        @method('PUT')
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">NIDN (Username Login)</label>
                <input type="text" class="form-control bg-light" value="{{ $dosen->nidn }}" readonly>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">Program Studi</label>
                <select name="program_studi" class="form-select" required>
                    @foreach ($prodiList as $prodi)
                        <option value="{{ $prodi }}" @selected(old('program_studi', $dosen->program_studi) === $prodi)>{{ $prodi }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-semibold">Nama Lengkap & Gelar</label>
            <input type="text" name="nama_lengkap" class="form-control" value="{{ old('nama_lengkap', $dosen->user->name ?? '') }}" required>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">Email</label>
                <input type="email" name="email" class="form-control" value="{{ old('email', $dosen->user->email ?? '') }}" required>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">No. HP / WhatsApp</label>
                <input type="text" name="no_hp" class="form-control" value="{{ old('no_hp', $dosen->user->no_hp ?? '') }}">
            </div>
        </div>

        <div class="mb-4">
            <label class="form-label fw-semibold">Reset Password Baru (Opsional)</label>
            <input type="text" name="password" class="form-control" placeholder="Kosongkan jika tidak ingin mengubah password">
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-purple">Simpan Perubahan</button>
            <a href="{{ route('dosen.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
</div>
@endsection