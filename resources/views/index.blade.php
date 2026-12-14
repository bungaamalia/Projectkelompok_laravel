@extends('layouts.app')

@section('title', 'Presensi Perkuliahan')
@section('page-title', 'Presensi & Riwayat Kehadiran')

@section('content')
@php
    $tab = request()->query('tab', 'qr');
    if (!in_array($tab, ['qr', 'pin', 'lokasi'])) {
        $tab = 'qr';
    }
@endphp

<div class="container-fluid py-2">
    <div class="mb-4">
        <h3 class="fw-bold mb-1">Presensi & Riwayat Kehadiran</h3>
        <p class="text-muted mb-0">
            @if ($isAdmin)
                Rekap seluruh data presensi mahasiswa.
            @elseif ($isDosen)
                Kelola token presensi aktif dan status kehadiran mahasiswa.
            @else
                Catat kehadiran perkuliahan dan pantau riwayat presensi pribadi.
            @endif
        </p>
    </div>

    {{-- KARTU RINGKASAN KEHADIRAN --}}
    <div class="row g-3 mb-4">
        @foreach (['Hadir' => 'success', 'Izin' => 'info', 'Sakit' => 'warning', 'Alpha' => 'danger'] as $itemStatus => $color)
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">{{ $itemStatus }}</div>
                        <h3 class="fw-bold text-{{ $color }} mb-0">{{ $counts[$itemStatus] ?? 0 }}</h3>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- TOKEN PRESENSI AKTIF (ADMIN & DOSEN) --}}
    @if ($isAdmin || $isDosen)
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="text-muted small fw-bold">
                        TOKEN PRESENSI AKTIF
                        @if ($sesiAktif)
                            — {{ $sesiAktif->mataKuliah->nama_mk ?? $sesiAktif->kode_mk }} (Pertemuan {{ $sesiAktif->pertemuan_ke }})
                        @endif
                    </div>
                    <h3 class="fw-bold text-primary mb-1">{{ $token }}</h3>
                    <small class="text-muted">Bagikan PIN atau QR Code ini kepada mahasiswa untuk presensi.</small>
                </div>

                @if ($sesiAktif)
                    <form method="POST" action="{{ route('presensi.perbaruiToken') }}">
                        @csrf
                        <button class="btn btn-purple" type="submit">
                            <i class="fa-solid fa-rotate me-1"></i> Buat Token Baru
                        </button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    {{-- FORM PENCATATAN PRESENSI (MAHASISWA) --}}
    @if ($isMahasiswa)
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-bold mb-3">Catat Presensi</h5>

                <ul class="nav nav-pills nav-fill gap-2 mb-4">
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'qr' ? 'active' : '' }}"
                           href="{{ route('presensi.index', ['tab' => 'qr']) }}">
                            <i class="fa-solid fa-qrcode me-1"></i> QR Code
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'pin' ? 'active' : '' }}"
                           href="{{ route('presensi.index', ['tab' => 'pin']) }}">
                            <i class="fa-solid fa-key me-1"></i> PIN
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'lokasi' ? 'active' : '' }}"
                           href="{{ route('presensi.index', ['tab' => 'lokasi']) }}">
                            <i class="fa-solid fa-location-dot me-1"></i> Lokasi
                        </a>
                    </li>
                </ul>

                @if ($tab === 'qr')
                    <div class="text-center py-2">
                        <div class="d-flex justify-content-center my-3">
                            <div id="qr-preview" class="p-3 bg-white border rounded"></div>
                        </div>
                        <p class="text-muted small mb-0">Masukkan token sesi dari QR Code yang ditampilkan dosen.</p>
                    </div>
                @elseif ($tab === 'lokasi')
                    <div class="text-center py-3">
                        <button type="button" class="btn btn-outline-primary" onclick="ambilLokasi()">
                            <i class="fa-solid fa-location-crosshairs me-1"></i> Ambil Koordinat Lokasi Saya
                        </button>
                        <div id="hasil-lokasi" class="mt-2 text-muted small">Lokasi belum diperiksa.</div>
                    </div>
                @endif

                <hr>

                <form method="POST" action="{{ route('presensi.catat') }}">
                    @csrf
                    <input type="hidden" name="metode" value="{{ $tab === 'qr' ? 'QR Code' : ($tab === 'pin' ? 'PIN' : 'Lokasi') }}">
                    <input type="hidden" name="latitude" id="input-latitude">
                    <input type="hidden" name="longitude" id="input-longitude">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            {{ $tab === 'pin' ? 'Masukkan PIN Presensi' : 'Masukkan Token Presensi' }}
                        </label>
                        <input type="text" name="token" class="form-control text-uppercase fw-bold"
                               placeholder="Contoh: A1B2C3"
                               value="{{ old('token') }}" required>
                    </div>

                    <button type="submit" class="btn btn-purple w-100 py-2">
                        <i class="fa-solid fa-check me-1"></i> Catat Presensi
                    </button>
                </form>
            </div>
        </div>
    @endif

    {{-- TABEL RIWAYAT & FILTER --}}
    <div class="card border-0 shadow-sm">
{{-- [UCS_IZIN_PANEL_START] --}}
@include('presensi.partials.panel_pengajuan_izin')
{{-- [UCS_IZIN_PANEL_END] --}}

        <div class="card-header bg-white py-3">
            <strong>{{ $isMahasiswa ? 'Riwayat Presensi Saya' : 'Daftar Riwayat Presensi Mahasiswa' }}</strong>
        </div>

        <div class="card-body">
            <form action="{{ route('presensi.index') }}" method="GET" class="row g-2 mb-4">
                <input type="hidden" name="tab" value="{{ $tab }}">

                <div class="col-md-4">
                    <input type="text" name="keyword" class="form-control"
                           placeholder="Cari nama, NIM, atau mata kuliah..."
                           value="{{ $keyword }}">
                </div>

                <div class="col-md-3">
                    <select name="status" class="form-select">
                        <option value="">Semua Status</option>
                        @foreach ($statuses as $itemStatus)
                            <option value="{{ $itemStatus }}" @selected($status === $itemStatus)>
                                {{ $itemStatus }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3">
                    <select name="matkul" class="form-select">
                        <option value="">Semua Mata Kuliah</option>
                        @foreach ($matkulList as $itemMatkul)
                            <option value="{{ $itemMatkul }}" @selected($matkul === $itemMatkul)>
                                {{ $itemMatkul }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-purple w-100">Filter</button>
                    <a href="{{ route('presensi.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>No.</th>
                            @if (!$isMahasiswa)
                                <th>NIM</th>
                                <th>Nama Mahasiswa</th>
                            @endif
                            <th>Mata Kuliah</th>
                            <th>Tanggal</th>
                            <th>Waktu</th>
                            <th>Metode</th>
                            <th>Status</th>
                            <th>Alasan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse ($riwayatPresensi as $row)
                            <tr>
                                <td>{{ $loop->iteration }}</td>

                                @if (!$isMahasiswa)
                                    <td>{{ $row['nim'] }}</td>
                                    <td>{{ $row['nama'] }}</td>
                                @endif

                                <td>{{ $row['matkul'] }}</td>
                                <td>{{ $row['tanggal'] }}</td>
                                <td>{{ $row['waktu'] }}</td>
                                <td>{{ $row['metode'] }}</td>

                                <td>
                                    @php
                                        $badgeClass = match ($row['status']) {
                                            'Hadir' => 'success',
                                            'Izin'  => 'info',
                                            'Sakit' => 'warning',
                                            'Alpha' => 'danger',
                                            default => 'secondary',
                                        };
                                    @endphp
                                    <span class="badge bg-{{ $badgeClass }}">{{ $row['status'] }}</span>
                                </td>

                                <td>{{ $row['alasan'] ?: '—' }}</td>

                                <td style="min-width: 190px;">
                                    @if ($isDosen || $isAdmin)
                                        <form action="{{ route('presensi.updateStatus', $row['id']) }}" method="POST" class="mb-1">
                                            @csrf
                                            <div class="input-group input-group-sm mb-1">
                                                <select name="status" class="form-select" required>
                                                    @foreach ($statuses as $itemStatus)
                                                        <option value="{{ $itemStatus }}" @selected($row['status'] === $itemStatus)>
                                                            {{ $itemStatus }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-primary">Simpan</button>
                                            </div>
                                            <input type="text" name="alasan" class="form-control form-control-sm"
                                                   placeholder="Catatan/alasan..." value="{{ $row['alasan'] }}">
                                        </form>
                                    @endif

                                    <a href="{{ route('presensi.detail', $row['id']) }}" class="btn btn-sm btn-outline-secondary w-100">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isMahasiswa ? 8 : 10 }}" class="text-center text-muted py-4">
                                    Belum ada data presensi yang sesuai.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="text-muted small mt-2">
                Total data: <strong>{{ $total }}</strong> | Persentase hadir: <strong>{{ $persentase }}%</strong>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    const tokenPresensi = @json($token);

    document.addEventListener('DOMContentLoaded', function () {
        const qrElement = document.getElementById('qr-preview');
        if (qrElement && typeof QRCode !== 'undefined') {
            new QRCode(qrElement, {
                text: tokenPresensi,
                width: 160,
                height: 160
            });
        }
    });

    function ambilLokasi() {
        const hasil = document.getElementById('hasil-lokasi');
        if (!navigator.geolocation) {
            hasil.textContent = 'Browser tidak mendukung fitur lokasi.';
            return;
        }

        hasil.textContent = 'Mengambil koordinat lokasi...';
        navigator.geolocation.getCurrentPosition(
            function (posisi) {
                document.getElementById('input-latitude').value = posisi.coords.latitude;
                document.getElementById('input-longitude').value = posisi.coords.longitude;
                hasil.innerHTML = 'Latitude: ' + posisi.coords.latitude +
                    ' | Longitude: ' + posisi.coords.longitude +
                    ' <span class="text-success fw-semibold">(Koordinat tersimpan)</span>';
            },
            function () {
                hasil.textContent = 'Gagal membaca lokasi. Izinkan akses lokasi pada browser.';
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    }
</script>
@endsection