@extends('layouts.app')

@section('title', 'Data Mata Kuliah')
@section('page-title', 'Data Mata Kuliah')

@section('content')
<div class="card p-3 border-0 shadow-sm">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <form method="GET" class="d-flex flex-wrap gap-2">
            <input name="keyword" class="form-control" style="width: 240px;" placeholder="Cari kode, matkul, dosen..." value="{{ $keyword }}">
            <select name="semester" class="form-select" style="width: 170px;">
                <option value="">Semua Semester</option>
                @for ($s = 1; $s <= 8; $s++)
                    <option value="{{ $s }}" @selected((string)$semester === (string)$s)>Semester {{ $s }}</option>
                @endfor
            </select>
            <button class="btn btn-primary">Filter</button>
            @if ($keyword !== '' || $semester !== '')
                <a href="{{ route('mata-kuliah.index') }}" class="btn btn-outline-secondary">Reset</a>
            @endif
        </form>
        <a href="{{ route('mata-kuliah.create') }}" class="btn btn-purple">+ Tambah Mata Kuliah</a>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>Kode MK</th>
                    <th>Nama Mata Kuliah</th>
                    <th>Semester</th>
                    <th>SKS</th>
                    <th>Program Studi</th>
                    <th>Dosen Pengampu</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            @forelse($mataKuliah as $mk)
                @php
                    $dosenList = $mk->jadwals
                        ->map(fn ($j) => $j->dosen?->user?->name ?? $j->nidn)
                        ->filter()
                        ->unique()
                        ->values();
                @endphp
                <tr>
                    <td class="fw-bold">{{ $mk->kode_mk }}</td>
                    <td>{{ $mk->nama_mk }}</td>
                    <td><span class="badge bg-info text-dark">Semester {{ $mk->semester ?? 1 }}</span></td>
                    <td>{{ $mk->sks }} SKS</td>
                    <td>{{ $mk->program_studi ?? 'Teknik Informatika' }}</td>
                    <td>
                        @if ($dosenList->isNotEmpty())
                            @foreach ($dosenList as $namaDosen)
                                <span class="badge bg-light text-dark border mb-1">
                                    <i class="fa-solid fa-user-tie text-primary me-1"></i>{{ $namaDosen }}
                                </span>
                            @endforeach
                        @else
                            <span class="text-muted small fst-italic">Belum dijadwalkan ke dosen</span>
                        @endif
                    </td>
                    <td class="text-nowrap">
                        <a href="{{ route('mata-kuliah.edit', $mk->kode_mk) }}" class="btn btn-sm btn-warning">Edit</a>
                        <form method="POST" action="{{ route('mata-kuliah.destroy', $mk->kode_mk) }}" class="d-inline" onsubmit="return confirm('Hapus mata kuliah ini? Jadwal terkait juga akan terhapus.')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-3">Data mata kuliah tidak ditemukan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection