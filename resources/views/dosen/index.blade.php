@extends('layouts.app')

@section('title', 'Data Dosen')
@section('page-title', 'Data Dosen')

@section('content')
<div class="card p-3 border-0 shadow-sm">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <form method="GET" class="d-flex gap-2">
            <input name="keyword" class="form-control" style="width: 260px;" placeholder="Cari NIDN, nama dosen, matkul..." value="{{ $keyword }}">
            <button class="btn btn-primary">Cari</button>
            @if ($keyword !== '')
                <a href="{{ route('dosen.index') }}" class="btn btn-outline-secondary">Reset</a>
            @endif
        </form>
        <a href="{{ route('dosen.create') }}" class="btn btn-purple">+ Tambah Dosen</a>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>NIDN</th>
                    <th>Nama Dosen & Kontak</th>
                    <th>Program Studi</th>
                    <th>Mata Kuliah Diampu & Semester</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            @forelse($dosen as $item)
                @php
                    $mkDiampu = $item->jadwals->pluck('mataKuliah')->filter()->unique('kode_mk');
                    $totalSks = $mkDiampu->sum('sks');
                @endphp
                <tr>
                    <td class="fw-bold">{{ $item->nidn }}</td>
                    <td>
                        <div class="fw-semibold">{{ $item->user->name ?? $item->nama_lengkap }}</div>
                        <small class="text-muted">{{ $item->user->email ?? '-' }} • {{ $item->user->no_hp ?? 'No. HP kosong' }}</small>
                    </td>
                    <td>{{ $item->program_studi }}</td>
                    <td>
                        @if ($mkDiampu->isNotEmpty())
                            <div class="d-flex flex-column gap-1">
                                @foreach ($mkDiampu as $mk)
                                    <div>
                                        <span class="badge bg-light text-dark border">
                                            {{ $mk->nama_mk }} (Sem. {{ $mk->semester ?? 1 }} • {{ $mk->sks }} SKS)
                                        </span>
                                    </div>
                                @endforeach
                                <small class="text-primary fw-semibold mt-1">Total Beban: {{ $totalSks }} SKS</small>
                            </div>
                        @else
                            <span class="text-muted small fst-italic">Belum mengampu mata kuliah</span>
                        @endif
                    </td>
                    <td class="text-nowrap">
                        <a href="{{ route('dosen.edit', $item->nidn) }}" class="btn btn-sm btn-warning">Edit</a>
                        <form method="POST" action="{{ route('dosen.destroy', $item->nidn) }}" class="d-inline" onsubmit="return confirm('Hapus data dosen ini?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Data dosen tidak ditemukan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection