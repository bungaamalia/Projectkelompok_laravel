@extends('layouts.app')

@section('title', 'Data Mahasiswa')
@section('page-title', 'Data Mahasiswa')

@section('content')
{{-- PILIHAN CEPAT SEMESTER 1 - 8 --}}
<div class="card p-3 border-0 shadow-sm mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap gap-1">
            <a href="{{ route('mahasiswa.index') }}"
               class="btn btn-sm {{ $semester === '' ? 'btn-purple' : 'btn-outline-secondary' }}">
                Semua Semester
            </a>
            @for ($s = 1; $s <= 8; $s++)
                <a href="{{ route('mahasiswa.index', ['semester' => $s, 'keyword' => $keyword, 'status' => $status]) }}"
                   class="btn btn-sm {{ (string)$semester === (string)$s ? 'btn-purple' : 'btn-outline-secondary' }}">
                    Sem. {{ $s }}
                    <span class="badge bg-light text-dark ms-1">{{ $rekapSemester[$s] ?? 0 }}</span>
                </a>
            @endfor
        </div>

        <form method="POST" action="{{ route('mahasiswa.naikSemester') }}"
              onsubmit="return confirm('Naikkan semua mahasiswa berstatus Aktif ke semester berikutnya? (Mahasiswa Semester 8 akan otomatis berstatus Lulus)')">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-primary fw-semibold">
                <i class="fa-solid fa-angles-up me-1"></i> Naik Semester Massal
            </button>
        </form>
    </div>
</div>

<div class="card p-3 border-0 shadow-sm">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <form method="GET" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="semester" value="{{ $semester }}">
            <input name="keyword" class="form-control" style="width: 240px;" placeholder="Cari NIM, nama, prodi..." value="{{ $keyword }}">
            <select name="status" class="form-select" style="width: 160px;">
                <option value="">Semua Status</option>
                @foreach (['Aktif', 'Cuti', 'Lulus'] as $st)
                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                @endforeach
            </select>
            <button class="btn btn-primary">Filter</button>
            @if ($keyword !== '' || $semester !== '' || $status !== '')
                <a href="{{ route('mahasiswa.index') }}" class="btn btn-outline-secondary">Reset</a>
            @endif
        </form>
        <a href="{{ route('mahasiswa.create') }}" class="btn btn-purple">+ Tambah Mahasiswa</a>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>NIM</th>
                    <th>Nama Mahasiswa & Kontak</th>
                    <th>Program Studi</th>
                    <th>Angkatan</th>
                    <th>Semester</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            @forelse($mahasiswa as $item)
                @php
                    $statusBadge = match ($item->status_akademik ?? 'Aktif') {
                        'Aktif' => 'success',
                        'Cuti'  => 'warning',
                        'Lulus' => 'secondary',
                        default => 'info',
                    };
                @endphp
                <tr>
                    <td class="fw-bold">{{ $item->nim }}</td>
                    <td>
                        <div class="fw-semibold">{{ $item->user->name ?? $item->nama_lengkap }}</div>
                        <small class="text-muted">{{ $item->user->email ?? '-' }} • {{ $item->user->no_hp ?? 'No. HP kosong' }}</small>
                    </td>
                    <td>{{ $item->program_studi }}</td>
                    <td>{{ $item->angkatan }}</td>
                    <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle">Semester {{ $item->semester ?? 1 }}</span></td>
                    <td><span class="badge bg-{{ $statusBadge }}">{{ $item->status_akademik ?? 'Aktif' }}</span></td>
                    <td class="text-nowrap">
                        <a href="{{ route('mahasiswa.edit', $item->nim) }}" class="btn btn-sm btn-warning">Edit</a>
                        <form method="POST" action="{{ route('mahasiswa.destroy', $item->nim) }}" class="d-inline" onsubmit="return confirm('Hapus data mahasiswa ini?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-3">Data mahasiswa tidak ditemukan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection