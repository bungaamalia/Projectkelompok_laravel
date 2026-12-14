@extends('layouts.app')

@section('title', 'Jadwal Perkuliahan')
@section('page-title', session('user.role') === 'Dosen' ? 'Jadwal Mengajar' : 'Jadwal Kuliah')

@section('content')
@php
    $role = session('user.role', 'Mahasiswa');
    $daftarHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
@endphp

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">
            {{ $role === 'Dosen' ? 'Jadwal Mengajar Dosen' : 'Jadwal Perkuliahan' }}
        </h4>
        <p class="text-muted small mb-0">Data jadwal perkuliahan langsung dari database akademik.</p>
    </div>

    @if ($role === 'Admin')
        <a href="{{ route('jadwal.create') }}" class="btn btn-purple">
            <i class="fa-solid fa-plus me-1"></i> Tambah Jadwal
        </a>
    @endif
</div>

{{-- TAB FILTER HARI --}}
<div class="d-flex flex-wrap gap-2 mb-4">
    @foreach ($daftarHari as $hari)
        <a href="{{ route('jadwal.index', ['hari' => $hari]) }}"
           class="btn {{ $filterHari === $hari ? 'btn-purple' : 'btn-outline-secondary bg-white' }}">
            {{ $hari }}
        </a>
    @endforeach
</div>

{{-- KARTU RINGKASAN KEHADIRAN --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="text-muted small fw-semibold">
                {{ $role === 'Dosen' ? 'Ringkasan Kehadiran Kelas Diampu' : ($role === 'Admin' ? 'Ringkasan Kehadiran Seluruh Kelas' : 'Ringkasan Kehadiran Semester Ini') }}
            </div>
            <div class="d-flex align-items-baseline gap-2 mt-1">
                <h3 class="fw-bold text-primary mb-0">{{ $ringkasan['persentase'] }}</h3>
                <span class="badge bg-light text-dark border">{{ $ringkasan['keterangan'] }}</span>
            </div>
        </div>
        <div class="d-flex gap-4 text-center">
            <div>
                <div class="fw-bold text-success fs-5">{{ $ringkasan['hadir'] }}</div>
                <small class="text-muted">Hadir</small>
            </div>
            <div>
                <div class="fw-bold text-warning fs-5">{{ $ringkasan['izin_sakit'] }}</div>
                <small class="text-muted">Izin / Sakit</small>
            </div>
            <div>
                <div class="fw-bold text-danger fs-5">{{ $ringkasan['alpha'] }}</div>
                <small class="text-muted">Alpha</small>
            </div>
        </div>
    </div>
</div>

{{-- DAFTAR KARTU JADWAL --}}
<div class="row g-3">
    @forelse ($jadwal as $item)
    @php
        $ucsId = $item->id_jadwal ?? $item->id;
        $ucsSem = $item->mataKuliah->semester ?? $item->semester ?? '-';
    @endphp
    <div class="d-flex align-items-center justify-content-between px-1 mb-1">
        <div class="form-check mb-0">
            <input class="form-check-input jadwal-checkbox" type="checkbox" value="{{ $ucsId }}" id="chk_jadwal_{{ $ucsId }}">
            <label class="form-check-label small text-muted" for="chk_jadwal_{{ $ucsId }}">Pilih</label>
        </div>
        <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle">Sem. {{ $ucsSem }}</span>
    </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <span class="badge bg-light text-primary border">{{ $item->kode_mk }}</span>
                            @php
                                $isPositive = in_array($item->status_presensi, ['Sudah Absen', 'Sesi Aktif']);
                            @endphp
                            <span class="badge bg-{{ $isPositive ? 'success' : 'warning text-dark' }}">
                                {{ $item->status_presensi }}
                            </span>
                        </div>

                        <h5 class="fw-bold mb-1">{{ $item->nama_mk }}</h5>
                        <p class="text-muted small mb-2">
                            <i class="fa-solid fa-user-tie me-1"></i> {{ $item->nama_dosen }}
                        </p>

                        <div class="d-flex flex-wrap gap-3 text-muted small mb-3">
                            <span><i class="fa-regular fa-clock me-1"></i> {{ $item->jam_mulai }} - {{ $item->jam_selesai }}</span>
                            <span><i class="fa-solid fa-location-dot me-1"></i> {{ $item->ruangan }}</span>
                        </div>
                    </div>

                    <div class="pt-2 border-top d-flex flex-wrap gap-2">
                        @if ($role === 'Mahasiswa')
                            <a href="{{ route('presensi.index', ['tab' => 'qr']) }}" class="btn btn-sm btn-purple">
                                <i class="fa-solid fa-qrcode me-1"></i> Scan QR Code
                            </a>
                            <a href="{{ route('presensi.index', ['tab' => 'pin']) }}" class="btn btn-sm btn-outline-primary">
                                <i class="fa-solid fa-key me-1"></i> Masukkan PIN
                            </a>
                        @elseif ($role === 'Dosen')
                            <a href="{{ route('sesi.index', ['mk' => $item->nama_mk]) }}" class="btn btn-sm btn-purple">
                                <i class="fa-solid fa-qrcode me-1"></i> Buka / Kelola Sesi Presensi
                            </a>
                        @elseif ($role === 'Admin')
                            <a href="{{ route('jadwal.edit', $item->id_jadwal) }}" class="btn btn-sm btn-warning">
                                Edit
                            </a>
                            <form action="{{ route('jadwal.destroy', $item->id_jadwal) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus jadwal ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="card border-0 shadow-sm p-4 text-center text-muted">
                Tidak ada jadwal perkuliahan pada hari <strong>{{ $filterHari }}</strong>.
            </div>
        </div>
    @endforelse
</div>

@if ($role === 'Mahasiswa')
    <div class="alert alert-light border mt-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <strong>Berhalangan hadir kuliah?</strong>
            <span class="text-muted small d-block">Pantau status kehadiran atau hubungi dosen pengampu untuk pencatatan izin/sakit.</span>
        </div>
        <a href="{{ route('presensi.index', ['tab' => 'izin']) }}" class="btn btn-sm btn-purple"><i class="fa-solid fa-file-medical me-1"></i> Ajukan Izin / Sakit</a>
    </div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Filter Semester pada Modal + Tambah Jadwal
    const semModal = document.getElementById('modal_tambah_filter_semester');
    const mkSelect = document.querySelector('select[name="kode_mk"]');
    if (semModal && mkSelect) {
        const allMkOpts = Array.from(mkSelect.querySelectorAll('option[data-semester]'));
        semModal.addEventListener('change', function () {
            const val = this.value;
            mkSelect.value = '';
            allMkOpts.forEach(opt => {
                const match = !val || opt.dataset.semester === val;
                opt.hidden = !match;
                opt.disabled = !match;
            });
        });
    }

    // 2. Checkbox & Aksi Borongan (Lepas Pengampu & Hapus Jadwal)
    const checkAll = document.getElementById('checkAllJadwal');
    const checkboxes = Array.from(document.querySelectorAll('.jadwal-checkbox'));
    const btnLepas = document.getElementById('btnBulkLepas');
    const btnHapus = document.getElementById('btnBulkHapus');
    const countSpans = Array.from(document.querySelectorAll('.bulk-count'));
    const formBulk = document.getElementById('formBulkAction');
    const hiddenWrap = document.getElementById('bulkHiddenInputs');

    function syncBulkState() {
        const selected = checkboxes.filter(c => c.checked);
        countSpans.forEach(el => el.textContent = selected.length);
        if (btnLepas) btnLepas.disabled = selected.length === 0;
        if (btnHapus) btnHapus.disabled = selected.length === 0;
        if (checkAll && checkboxes.length > 0) {
            checkAll.checked = selected.length === checkboxes.length;
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            checkboxes.forEach(c => c.checked = checkAll.checked);
            syncBulkState();
        });
    }

    checkboxes.forEach(c => c.addEventListener('change', syncBulkState));

    function submitBulk(actionUrl, confirmMsg) {
        const selected = checkboxes.filter(c => c.checked).map(c => c.value);
        if (selected.length === 0) return;
        if (!confirm(confirmMsg)) return;

        hiddenWrap.innerHTML = '';
        selected.forEach(id => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'ids[]';
            inp.value = id;
            hiddenWrap.appendChild(inp);
        });
        formBulk.action = actionUrl;
        formBulk.submit();
    }

    if (btnLepas) {
        btnLepas.addEventListener('click', function () {
            submitBulk(
                "{{ route('jadwal.bulkLepas') }}",
                "Lepas dosen pengampu dari " + checkboxes.filter(c => c.checked).length + " jadwal terpilih?"
            );
        });
    }

    if (btnHapus) {
        btnHapus.addEventListener('click', function () {
            submitBulk(
                "{{ route('jadwal.bulkHapus') }}",
                "Hapus " + checkboxes.filter(c => c.checked).length + " jadwal terpilih secara permanen? (Jadwal yang sudah memiliki riwayat absensi mahasiswa akan dilindungi otomatis)."
            );
        });
    }
});
</script>
@endsection