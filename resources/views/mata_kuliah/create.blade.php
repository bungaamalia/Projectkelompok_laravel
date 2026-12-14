@extends('layouts.app')

@section('title', 'Tambah Mata Kuliah')
@section('page-title', 'Tambah Mata Kuliah')

@section('content')
<div class="card p-4 border-0 shadow-sm" style="max-width: 650px;">
    <form method="POST" action="{{ route('mata-kuliah.store') }}">
        @csrf
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">Kode Mata Kuliah</label>
                <input type="text" name="kode_mk" class="form-control text-uppercase" placeholder="Contoh: TIF301" value="{{ old('kode_mk') }}" required>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label fw-semibold">Semester</label>
                <select name="semester" class="form-select" required>
                    @for ($s = 1; $s <= 8; $s++)
                        <option value="{{ $s }}" @selected(old('semester', 1) == $s)>Semester {{ $s }}</option>
                    @endfor
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label fw-semibold">Jumlah SKS</label>
                <input type="number" name="sks" class="form-control" min="1" max="6" value="{{ old('sks', 3) }}" required>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-semibold">Nama Mata Kuliah</label>
            <input type="text" name="nama_mk" class="form-control" placeholder="Contoh: Pemrograman Web Lanjut" value="{{ old('nama_mk') }}" required>
        </div>

        <div class="mb-4">
            <label class="form-label fw-semibold">Program Studi</label>
            <select name="program_studi" class="form-select" required>
                @foreach ($prodiList as $prodi)
                    <option value="{{ $prodi }}" @selected(old('program_studi') === $prodi)>{{ $prodi }}</option>
                @endforeach
            </select>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-purple">Simpan Mata Kuliah</button>
            <a href="{{ route('mata-kuliah.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
</div>
@endsection