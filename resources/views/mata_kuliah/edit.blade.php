@extends('layouts.app')

@section('title', 'Edit Mata Kuliah')
@section('page-title', 'Edit Mata Kuliah')

@section('content')
<div class="card p-4 border-0 shadow-sm" style="max-width: 650px;">
    <form method="POST" action="{{ route('mata-kuliah.update', $mataKuliah->kode_mk) }}">
        @csrf
        @method('PUT')
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label fw-semibold">Kode Mata Kuliah</label>
                <input type="text" class="form-control bg-light" value="{{ $mataKuliah->kode_mk }}" readonly>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label fw-semibold">Semester</label>
                <select name="semester" class="form-select" required>
                    @for ($s = 1; $s <= 8; $s++)
                        <option value="{{ $s }}" @selected(old('semester', $mataKuliah->semester ?? 1) == $s)>Semester {{ $s }}</option>
                    @endfor
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label fw-semibold">Jumlah SKS</label>
                <input type="number" name="sks" class="form-control" min="1" max="6" value="{{ old('sks', $mataKuliah->sks) }}" required>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-semibold">Nama Mata Kuliah</label>
            <input type="text" name="nama_mk" class="form-control" value="{{ old('nama_mk', $mataKuliah->nama_mk) }}" required>
        </div>

        <div class="mb-4">
            <label class="form-label fw-semibold">Program Studi</label>
            <select name="program_studi" class="form-select" required>
                @foreach ($prodiList as $prodi)
                    <option value="{{ $prodi }}" @selected(old('program_studi', $mataKuliah->program_studi) === $prodi)>{{ $prodi }}</option>
                @endforeach
            </select>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-purple">Simpan Perubahan</button>
            <a href="{{ route('mata-kuliah.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
</div>
@endsection