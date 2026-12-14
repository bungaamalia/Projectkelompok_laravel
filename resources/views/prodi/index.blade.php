@extends('layouts.app')

@section('title', 'Data Program Studi')
@section('page-title', 'Data Program Studi')

@section('content')
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card p-4 border-0 shadow-sm">
            <h6 class="fw-bold mb-3">+ Tambah Program Studi</h6>
            <form method="POST" action="{{ route('prodi.store') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Kode Prodi</label>
                    <input type="text" name="kode_prodi" class="form-control text-uppercase" placeholder="Contoh: TIF" maxlength="10" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nama Program Studi</label>
                    <input type="text" name="nama_prodi" class="form-control" placeholder="Contoh: Teknik Informatika" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Jenjang</label>
                    <select name="jenjang" class="form-select" required>
                        <option value="S1" selected>S1 (Sarjana)</option>
                        <option value="D3">D3 (Diploma 3)</option>
                        <option value="D4">D4 (Sarjana Terapan)</option>
                        <option value="S2">S2 (Magister)</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-purple w-100">Simpan Prodi</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card p-4 border-0 shadow-sm">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h6 class="fw-bold mb-0">Daftar Program Studi</h6>
                <form method="GET" class="d-flex gap-2">
                    <input name="keyword" class="form-control form-control-sm" placeholder="Cari prodi..." value="{{ $keyword }}">
                    <button class="btn btn-sm btn-primary">Cari</button>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Kode</th>
                            <th>Jenjang</th>
                            <th>Nama Program Studi</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($prodis as $p)
                            <tr>
                                <td class="fw-bold">{{ $p->kode_prodi }}</td>
                                <td><span class="badge bg-info text-dark">{{ $p->jenjang }}</span></td>
                                <td>
                                    <form method="POST" action="{{ route('prodi.update', $p->kode_prodi) }}" class="d-flex gap-2">
                                        @csrf @method('PUT')
                                        <select name="jenjang" class="form-select form-select-sm" style="width: 85px;">
                                            @foreach (['D3', 'D4', 'S1', 'S2'] as $j)
                                                <option value="{{ $j }}" @selected($p->jenjang === $j)>{{ $j }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" name="nama_prodi" class="form-control form-control-sm" value="{{ $p->nama_prodi }}" required>
                                        <button type="submit" class="btn btn-sm btn-warning">Simpan</button>
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('prodi.destroy', $p->kode_prodi) }}" onsubmit="return confirm('Hapus program studi ini?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">Belum ada data program studi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection