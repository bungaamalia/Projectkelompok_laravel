@extends('layouts.app')

@section('title', 'Presensi & Riwayat')
@section('page-title', 'Presensi & Riwayat Kehadiran')

@section('content')
@php
    $tab = request()->query('tab', 'pin');
    if (!in_array($tab, ['qr', 'pin', 'lokasi', 'izin'])) {
        $tab = 'pin';
    }
@endphp

<div class="container-fluid py-2">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-1">Presensi & Riwayat Kehadiran</h3>
            <p class="text-muted mb-0">
                @if ($isAdmin)
                    Rekap seluruh data presensi mahasiswa dan kelayakan UAS.
                @elseif ($isDosen)
                    Kelola QR Code & PIN presensi aktif, verifikasi surat izin/sakit, dan rekap kehadiran kelas.
                @else
                    Catat kehadiran perkuliahan via PIN, QR Code, atau Lokasi, unggah bukti izin/sakit, dan pantau kelayakan UAS.
                @endif
            </p>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('presensi.exportCsv', ['keyword' => $keyword, 'status' => $status, 'matkul' => $matkul]) }}"
               class="btn btn-outline-success btn-sm fw-semibold">
                <i class="fa-solid fa-file-csv me-1"></i> Export Rekap CSV
            </a>
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm fw-semibold">
                <i class="fa-solid fa-print me-1"></i> Cetak Halaman
            </button>
        </div>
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

    {{-- TOKEN & QR CODE PRESENSI AKTIF (ADMIN & DOSEN) --}}
    @if ($isAdmin || $isDosen)
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    @if ($sesiAktif && $sesiAktif->token_qr)
                        <div class="p-3 bg-white border rounded shadow-sm text-center">
                            <div id="qr-preview-dosen" style="width: 140px; height: 140px;"></div>
                        </div>
                    @endif

                    <div>
                        <div class="text-muted small fw-bold">
                            TOKEN & QR PRESENSI AKTIF
                            @if ($sesiAktif)
                                — {{ $sesiAktif->mataKuliah->nama_mk ?? $sesiAktif->kode_mk }} (Pertemuan {{ $sesiAktif->pertemuan_ke }})
                            @endif
                        </div>
                        <h3 class="fw-bold text-primary mb-1" style="letter-spacing: 3px;">{{ $token }}</h3>
                        <small class="text-muted d-block">
                            Klik <strong>Buat Token Baru</strong> jika ingin memperbarui ke format QR jarak jauh beresolusi tinggi.
                        </small>
                    </div>
                </div>

                @if ($sesiAktif)
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalQrPresensiAktif">
                            <i class="fa-solid fa-expand me-1"></i> Perbesar QR
                        </button>
                        <form method="POST" action="{{ route('presensi.perbaruiToken') }}">
                            @csrf
                            <button class="btn btn-purple" type="submit">
                                <i class="fa-solid fa-rotate me-1"></i> Buat Token Baru
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </div>

        @if ($sesiAktif && $sesiAktif->token_qr)
            <div class="modal fade" id="modalQrPresensiAktif" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg">
                        <div class="modal-header bg-dark text-white">
                            <h5 class="modal-title fw-bold">
                                {{ $sesiAktif->mataKuliah->nama_mk ?? $sesiAktif->kode_mk }} (Pert. {{ $sesiAktif->pertemuan_ke }})
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body text-center p-4">
                            <div class="d-inline-block p-4 bg-white border rounded-3 shadow-sm mb-3">
                                <div id="qr-modal-dosen-besar" style="width: 300px; height: 300px;"></div>
                            </div>
                            <div class="fs-2 fw-bold text-primary" style="letter-spacing: 6px;">{{ $sesiAktif->token_pin }}</div>
                            <small class="text-muted">Tutup pukul {{ substr((string)$sesiAktif->waktu_tutup, 0, 5) }}</small>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endif

    {{-- FORM PENCATATAN PRESENSI & PENGAJUAN IZIN (MAHASISWA) --}}
    @if ($isMahasiswa)
        <div class="alert alert-light border shadow-sm mb-4">
            <div class="fw-bold mb-2">
                <i class="fa-solid fa-tower-broadcast text-success me-1"></i> Sesi Perkuliahan Aktif untuk Semester & Prodi Anda:
            </div>
            @if ($daftarSesiAktif->isNotEmpty())
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($daftarSesiAktif as $aktif)
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                            {{ $aktif->mataKuliah->nama_mk ?? $aktif->kode_mk }} (Pert. {{ $aktif->pertemuan_ke }})
                            • Metode: {{ strtoupper((string) $aktif->metode) }} • Tutup {{ substr((string) $aktif->waktu_tutup, 0, 5) }}
                        </span>
                    @endforeach
                </div>
            @else
                <span class="text-muted small">Saat ini belum ada sesi presensi aktif yang sesuai semester/prodi Anda.</span>
            @endif
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-bold mb-3">Catat Kehadiran / Pengajuan Izin</h5>

                <ul class="nav nav-pills nav-fill gap-2 mb-4">
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'pin' ? 'active' : '' }}"
                           href="{{ route('presensi.index', ['tab' => 'pin']) }}">
                            <i class="fa-solid fa-key me-1"></i> PIN
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'qr' ? 'active' : '' }}"
                           href="{{ route('presensi.index', ['tab' => 'qr']) }}">
                            <i class="fa-solid fa-qrcode me-1"></i> QR Code
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'lokasi' ? 'active' : '' }}"
                           href="{{ route('presensi.index', ['tab' => 'lokasi']) }}">
                            <i class="fa-solid fa-location-dot me-1"></i> Lokasi
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === 'izin' ? 'active' : '' }}"
                           href="{{ route('presensi.index', ['tab' => 'izin']) }}">
                            <i class="fa-solid fa-file-medical me-1"></i> Ajukan Izin / Sakit
                        </a>
                    </li>
                </ul>

                @if ($tab === 'izin')
                    <form method="POST" action="{{ route('presensi.ajukanIzin') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Pilih Sesi Mata Kuliah Aktif</label>
                                <select name="id_sesi" class="form-select" required>
                                    <option value="">-- Pilih Mata Kuliah --</option>
@php
    $hariMapWeb = ['Sunday'=>'Minggu','Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu'];
    $hariSekarangWeb = $hariMapWeb[date('l')] ?? 'Senin';
    $mhsWeb = \Illuminate\Support\Facades\DB::table('mahasiswas')->where('id_user', auth()->id())->first();
    $semWeb = $mhsWeb->semester ?? null;
    $jadwalTblWeb = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])->first(fn($t) => \Illuminate\Support\Facades\Schema::hasTable($t));
    $jadwalHariIniIzin = collect();
    if ($jadwalTblWeb && \Illuminate\Support\Facades\Schema::hasTable('mata_kuliahs')) {
        $jadwalHariIniIzin = \Illuminate\Support\Facades\DB::table($jadwalTblWeb . ' as jp')
            ->join('mata_kuliahs as mk', 'jp.kode_mk', '=', 'mk.kode_mk')
            ->whereRaw('LOWER(jp.hari) = ?', [strtolower($hariSekarangWeb)])
            ->when($semWeb && \Illuminate\Support\Facades\Schema::hasColumn('mata_kuliahs', 'semester'), fn($q) => $q->where('mk.semester', $semWeb))
            ->select('mk.kode_mk', 'mk.nama_mk', 'jp.jam_mulai', 'jp.jam_selesai')
            ->orderBy('jp.jam_mulai')
            ->get();
    }
@endphp
@foreach($jadwalHariIniIzin as $jhi)
    <option value="mk_{{ $jhi->kode_mk }}">[Jadwal {{ $hariSekarangWeb }} {{ date('d/m/Y') }}] {{ $jhi->nama_mk }} ({{ substr($jhi->jam_mulai, 0, 5) }} - {{ substr($jhi->jam_selesai, 0, 5) }})</option>
@endforeach
                                    @foreach ($daftarSesiAktif as $aktif)
                                        <option value="{{ $aktif->id_sesi }}">
                                            {{ $aktif->mataKuliah->nama_mk ?? $aktif->kode_mk }} — Pertemuan {{ $aktif->pertemuan_ke }} ({{ $aktif->tanggal }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Jenis Keterangan</label>
                                <select name="status" class="form-select" required>
                                    <option value="Izin">Izin</option>
                                    <option value="Sakit">Sakit</option>
                                </select>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label fw-semibold">Alasan / Keterangan Singkat</label>
                                <input type="text" name="alasan" class="form-control"
                                       placeholder="Contoh: Sakit demam / tugas lomba kampus"
                                       value="{{ old('alasan') }}" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label fw-semibold">Lampiran Bukti (JPG/PNG/PDF, maks. 3MB)</label>
                                <input type="file" name="file_bukti" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-purple w-100 py-2" @disabled($daftarSesiAktif->isEmpty())>
                                    <i class="fa-solid fa-paper-plane me-1"></i> Kirim Pengajuan Izin / Sakit
                                </button>
                            </div>
                        </div>
                    </form>
                @else
                    @if ($tab === 'qr')
                        <div class="border rounded p-3 bg-light text-center mb-3">
                            <div id="status-scan-qr" class="small fw-semibold text-primary mb-2">
                                <i class="fa-solid fa-spinner fa-spin me-1"></i> Menyiapkan pemindai kamera HD otomatis...
                            </div>

                            <div class="d-flex justify-content-center align-items-center flex-wrap gap-2 mb-3">
                                <select id="pilih-kamera-qr" class="form-select form-select-sm" style="max-width: 240px; display: none;" onchange="gantiKameraQr()"></select>

                                <button type="button" id="btn-mulai-kamera" class="btn btn-sm btn-primary" onclick="mulaiScanKamera()">
                                    <i class="fa-solid fa-camera me-1"></i> Nyalakan Kamera
                                </button>
                                <button type="button" id="btn-stop-kamera" class="btn btn-sm btn-outline-danger" style="display:none;" onclick="hentikanScanKamera()">
                                    Matikan Kamera
                                </button>
                                <label for="input-file-qr" class="btn btn-sm btn-outline-secondary mb-0" style="cursor: pointer;">
                                    <i class="fa-solid fa-image me-1"></i> Scan dari Gambar QR
                                </label>
                                <input type="file" id="input-file-qr" accept="image/*" class="d-none" onchange="scanDariFileGambar(this)">
                            </div>

                            <div id="qr-reader-mhs" class="mx-auto rounded overflow-hidden border bg-dark" style="max-width: 520px; min-height: 280px;"></div>

                            <div id="box-zoom-kamera" class="mx-auto mt-2 px-3 py-2 bg-white border rounded" style="max-width: 520px; display: none;">
                                <div class="d-flex justify-content-between small text-muted mb-1">
                                    <span><i class="fa-solid fa-magnifying-glass-plus me-1"></i> Zoom Kamera Jarak Jauh</span>
                                    <span id="label-zoom-val" class="fw-bold text-primary">1.0x</span>
                                </div>
                                <input type="range" id="slider-zoom-qr" class="form-range" min="1" max="3" step="0.1" value="1" oninput="aturZoomKamera(this.value)">
                            </div>

                            <div id="qr-file-reader" style="display: none;"></div>
                        </div>
                    @elseif ($tab === 'lokasi')
                        <div class="text-center py-2 mb-3">
                            <button type="button" class="btn btn-outline-primary" onclick="ambilLokasi()">
                                <i class="fa-solid fa-location-crosshairs me-1"></i> Ambil Koordinat Lokasi Saya
                            </button>
                            <div id="hasil-lokasi" class="mt-2 text-muted small">Lokasi belum diperiksa.</div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('presensi.catat') }}" id="form-catat-presensi">
                        @csrf
                        <input type="hidden" name="metode" value="{{ $tab === 'qr' ? 'qr' : ($tab === 'pin' ? 'pin' : 'lokasi') }}">
                        <input type="hidden" name="latitude" id="input-latitude">
                        <input type="hidden" name="longitude" id="input-longitude">

                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                {{ $tab === 'pin' ? 'Masukkan PIN Presensi (6 Karakter dari Dosen)' : 'Token Sesi Presensi (Otomatis Terisi Saat QR Terdeteksi)' }}
                            </label>
                            <input type="text" name="token" id="input-token-presensi"
                                   class="form-control form-control-lg text-center fw-bold {{ $tab === 'pin' ? 'text-uppercase' : '' }}"
                                   placeholder="{{ $tab === 'pin' ? 'Contoh: A1B2C3' : 'Arahkan QR Code ke kamera...' }}"
                                   value="{{ old('token') }}" required>
                        </div>

                        <button type="submit" class="btn btn-purple w-100 py-2">
                            <i class="fa-solid fa-check me-1"></i> Catat Presensi Hadir
                        </button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    {{-- DAFTAR PENGAJUAN SURAT IZIN / SAKIT BERBUKTI --}}
    @if (isset($pengajuanIzins) && $pengajuanIzins->isNotEmpty())
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <strong>Daftar Pengajuan Izin / Sakit & Lampiran Bukti</strong>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mahasiswa</th>
                                <th>Mata Kuliah</th>
                                <th>Jenis</th>
                                <th>Alasan</th>
                                <th>Bukti</th>
                                <th>Status</th>
                                @if ($isDosen || $isAdmin)
                                    <th>Verifikasi Dosen</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pengajuanIzins as $pz)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $pz->nama_mahasiswa }}</div>
                                        <small class="text-muted">{{ $pz->nim }}</small>
                                    </td>
                                    <td>{{ $pz->nama_mk ?? '-' }} (Pert. {{ $pz->pertemuan_ke ?? '-' }})</td>
                                    <td><span class="badge bg-info text-dark">{{ $pz->jenis }}</span></td>
                                    <td>{{ $pz->alasan }}</td>
                                    <td>
                                        @if (!empty($pz->file_bukti))
                                            <a href="{{ (str_starts_with((string)($pz->file_bukti), 'uploads/') ? asset($pz->file_bukti) : asset('storage/' . ltrim((string)($pz->file_bukti), '/'))) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                Lihat Bukti
                                            </a>
                                        @else
                                            <span class="text-muted small">Tidak ada file</span>
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $pzBadge = match ($pz->status) {
                                                'Approved' => 'success',
                                                'Rejected' => 'danger',
                                                default    => 'warning',
                                            };
                                        @endphp
                                        <span class="badge bg-{{ $pzBadge }}">{{ $pz->status }}</span>
                                    </td>
                                    @if ($isDosen || $isAdmin)
                                        <td>
                                            @if ($pz->status === 'Pending')
                                                <form method="POST" action="{{ route('presensi.verifikasiIzin', $pz->id_izin) }}" class="d-flex gap-1">
                                                    @csrf
                                                    <button type="submit" name="keputusan" value="Approved" class="btn btn-sm btn-success">Setujui</button>
                                                    <button type="submit" name="keputusan" value="Rejected" class="btn btn-sm btn-danger">Tolak</button>
                                                </form>
                                            @else
                                                <small class="text-muted">{{ $pz->catatan ?: 'Selesai' }}</small>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- TABEL RIWAYAT & FILTER --}}
    <div class="card border-0 shadow-sm">
        
{{-- [UCS_IZIN_PANEL_START] --}}
@include('presensi.partials.panel_pengajuan_izin')
{{-- [UCS_IZIN_PANEL_END] --}}

<div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <strong>{{ $isMahasiswa ? 'Riwayat Presensi Saya' : 'Daftar Riwayat Presensi Mahasiswa' }}</strong>
            <span class="badge {{ $persentase >= 75 ? 'bg-success' : 'bg-danger' }}">
                Persentase Hadir: {{ $persentase }}% — {{ $persentase >= 75 ? 'Layak UAS (>= 75%)' : 'Perlu Perhatian (< 75%)' }}
            </span>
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

                {{-- [UCS_INLINE_SEM_START] --}}
<div class="col-md-3">
                    <select name="semester" id="ucs_filter_semester" class="form-select">
        <option value="">Semua Semester</option>
        @foreach (($ucsSemesters ?? collect()) as $ucsSem)
            <option value="{{ $ucsSem }}" {{ (string) request('semester') === (string) $ucsSem ? 'selected' : '' }}>
                Semester {{ $ucsSem }}
            </option>
        @endforeach
    </select>
                </div>
{{-- [UCS_INLINE_SEM_END] --}}
<div class="col-md-3">
                    <select name="matkul" class="form-select">
        <option value="">Semua Mata Kuliah</option>
        @foreach (($ucsDosenMatkuls ?? collect()) as $ucsMk)
            <option value="{{ $ucsMk->nama_mk }}"
                    data-semester="{{ $ucsMk->semester }}"
                    {{ (string) request('matkul') === (string) $ucsMk->nama_mk ? 'selected' : '' }}>
                [Sem. {{ $ucsMk->semester }}] {{ $ucsMk->nama_mk }}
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
                                <td class="text-uppercase">{{ $row['metode'] }}</td>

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
@if ($isMahasiswa && $tab === 'qr')
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
@endif

<script>
    document.addEventListener('DOMContentLoaded', function () {
        @if (($isAdmin || $isDosen) && $sesiAktif && $sesiAktif->token_qr)
            if (typeof QRCode !== 'undefined') {
                const previewEl = document.getElementById('qr-preview-dosen');
                if (previewEl) {
                    new QRCode(previewEl, {
                        text: @js($sesiAktif->token_qr),
                        width: 140,
                        height: 140,
                        colorDark: '#111827',
                        colorLight: '#ffffff',
                        correctLevel: QRCode.CorrectLevel.L
                    });
                }

                const modalEl = document.getElementById('qr-modal-dosen-besar');
                if (modalEl) {
                    new QRCode(modalEl, {
                        text: @js($sesiAktif->token_qr),
                        width: 300,
                        height: 300,
                        colorDark: '#111827',
                        colorLight: '#ffffff',
                        correctLevel: QRCode.CorrectLevel.L
                    });
                }
            }
        @endif

        @if ($isMahasiswa && $tab === 'qr')
            mulaiScanKamera();
        @endif
    });

    let html5QrScanner = null;
    let qrSudahTerdeteksi = false;

    function prosesTokenQrTerdeteksi(decodedText) {
        if (qrSudahTerdeteksi) return;
        const tokenBersih = String(decodedText || '').trim();
        if (!tokenBersih) return;

        qrSudahTerdeteksi = true;
        const statusEl = document.getElementById('status-scan-qr');
        if (statusEl) {
            statusEl.className = 'small fw-bold text-success mb-2';
            statusEl.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> QR Code terdeteksi! Mencatat kehadiran...';
        }

        const inputToken = document.getElementById('input-token-presensi');
        if (inputToken) {
            inputToken.value = tokenBersih;
        }

        hentikanScanKamera();
        setTimeout(function () {
            document.getElementById('form-catat-presensi').submit();
        }, 200);
    }

    function buatInstanceScanner() {
        const configEngine = {
            verbose: false,
            experimentalFeatures: {
                useBarCodeDetectorIfSupported: true
            }
        };
        if (typeof Html5QrcodeSupportedFormats !== 'undefined') {
            configEngine.formatsToSupport = [Html5QrcodeSupportedFormats.QR_CODE];
        }
        return new Html5Qrcode('qr-reader-mhs', configEngine);
    }

    function siapkanKontrolKameraLanjutan() {
        if (!html5QrScanner) return;
        try {
            const caps = html5QrScanner.getRunningTrackCapabilities ? html5QrScanner.getRunningTrackCapabilities() : {};
            const boxZoom = document.getElementById('box-zoom-kamera');
            const sliderZoom = document.getElementById('slider-zoom-qr');

            if (caps && caps.zoom && boxZoom && sliderZoom) {
                sliderZoom.min = caps.zoom.min || 1;
                sliderZoom.max = Math.min(caps.zoom.max || 4, 5);
                sliderZoom.step = caps.zoom.step || 0.1;
                sliderZoom.value = caps.zoom.min || 1;
                document.getElementById('label-zoom-val').textContent = parseFloat(sliderZoom.value).toFixed(1) + 'x';
                boxZoom.style.display = 'block';
            }

            if (caps && caps.focusMode && Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
                html5QrScanner.applyVideoConstraints({
                    advanced: [{ focusMode: 'continuous' }]
                }).catch(function () {});
            }
        } catch (e) {}
    }

    function aturZoomKamera(nilai) {
        document.getElementById('label-zoom-val').textContent = parseFloat(nilai).toFixed(1) + 'x';
        if (html5QrScanner && html5QrScanner.applyVideoConstraints) {
            html5QrScanner.applyVideoConstraints({
                advanced: [{ zoom: parseFloat(nilai) }]
            }).catch(function () {});
        }
    }

    async function mulaiScanKamera(cameraIdDipilih = null) {
        const statusEl = document.getElementById('status-scan-qr');
        if (typeof Html5Qrcode === 'undefined') {
            if (statusEl) {
                statusEl.className = 'small fw-semibold text-danger mb-2';
                statusEl.textContent = 'Library pemindai QR gagal dimuat. Periksa koneksi internet atau masukkan token manual.';
            }
            return;
        }

        if (html5QrScanner) {
            await hentikanScanKamera();
        }

        qrSudahTerdeteksi = false;
        document.getElementById('btn-mulai-kamera').style.display = 'none';
        document.getElementById('btn-stop-kamera').style.display = 'inline-block';

        try {
            let targetKamera = cameraIdDipilih;
            const selectKamera = document.getElementById('pilih-kamera-qr');

            if (!targetKamera) {
                const cameras = await Html5Qrcode.getCameras();
                if (cameras && cameras.length > 0) {
                    if (selectKamera) {
                        selectKamera.innerHTML = '';
                        cameras.forEach(function (cam, idx) {
                            const opt = document.createElement('option');
                            opt.value = cam.id;
                            opt.textContent = cam.label || ('Kamera ' + (idx + 1));
                            selectKamera.appendChild(opt);
                        });
                        selectKamera.style.display = cameras.length > 1 ? 'inline-block' : 'none';
                    }

                    const backCam = cameras.find(c => /back|rear|environment/i.test(c.label));
                    const nonVirtualCam = cameras.find(c => !/obs|virtual/i.test(c.label));
                    const chosen = backCam || nonVirtualCam || cameras[0];
                    targetKamera = chosen.id;
                    if (selectKamera) selectKamera.value = targetKamera;
                } else {
                    targetKamera = { facingMode: 'environment' };
                }
            }

            html5QrScanner = buatInstanceScanner();

            // Meminta resolusi Full HD / HD ideal agar QR tetap tajam meski agak jauh dari kamera
            await html5QrScanner.start(
                targetKamera,
                {
                    fps: 15,
                    disableFlip: false,
                    videoConstraints: {
                        width: { ideal: 1920 },
                        height: { ideal: 1080 }
                    }
                },
                function (decodedText) {
                    prosesTokenQrTerdeteksi(decodedText);
                },
                function () {}
            );

            siapkanKontrolKameraLanjutan();

            if (statusEl) {
                statusEl.className = 'small fw-semibold text-success mb-2';
                statusEl.innerHTML = '<i class="fa-solid fa-qrcode me-1"></i> Kamera HD aktif — QR Code dapat dipindai dari jarak dekat maupun agak jauh.';
            }
        } catch (err) {
            if (statusEl) {
                statusEl.className = 'small fw-semibold text-danger mb-2';
                statusEl.textContent = 'Kamera tidak dapat diakses (' + err + '). Izinkan kamera di browser atau gunakan tombol "Scan dari Gambar QR".';
            }
            document.getElementById('btn-mulai-kamera').style.display = 'inline-block';
            document.getElementById('btn-stop-kamera').style.display = 'none';
        }
    }

    function gantiKameraQr() {
        const selectKamera = document.getElementById('pilih-kamera-qr');
        if (selectKamera && selectKamera.value) {
            mulaiScanKamera(selectKamera.value);
        }
    }

    async function hentikanScanKamera() {
        if (html5QrScanner) {
            try {
                await html5QrScanner.stop();
                html5QrScanner.clear();
            } catch (e) {}
            html5QrScanner = null;
        }
        const btnMulai = document.getElementById('btn-mulai-kamera');
        const btnStop = document.getElementById('btn-stop-kamera');
        const boxZoom = document.getElementById('box-zoom-kamera');
        const statusEl = document.getElementById('status-scan-qr');
        if (btnMulai) btnMulai.style.display = 'inline-block';
        if (btnStop) btnStop.style.display = 'none';
        if (boxZoom) boxZoom.style.display = 'none';
        if (statusEl && !qrSudahTerdeteksi) {
            statusEl.className = 'small text-muted mb-2';
            statusEl.textContent = 'Kamera dimatikan. Klik "Nyalakan Kamera" untuk memindai ulang.';
        }
    }

    async function scanDariFileGambar(inputEl) {
        if (!inputEl.files || inputEl.files.length === 0) return;
        const file = inputEl.files[0];
        const statusEl = document.getElementById('status-scan-qr');

        if (statusEl) {
            statusEl.className = 'small fw-semibold text-primary mb-2';
            statusEl.textContent = 'Membaca kode QR dari gambar...';
        }

        await hentikanScanKamera();

        try {
            const fileScanner = new Html5Qrcode('qr-file-reader', {
                verbose: false,
                experimentalFeatures: { useBarCodeDetectorIfSupported: true }
            });
            const decodedText = await fileScanner.scanFile(file, false);
            fileScanner.clear();
            prosesTokenQrTerdeteksi(decodedText);
        } catch (err) {
            if (statusEl) {
                statusEl.className = 'small fw-semibold text-danger mb-2';
                statusEl.textContent = 'QR Code tidak ditemukan pada gambar tersebut. Pastikan gambar QR jelas dan tidak terpotong.';
            }
        }
    }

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
                    ' <span class="text-success fw-semibold">(Koordinat siap dikirim)</span>';
            },
            function () {
                hasil.textContent = 'Gagal membaca lokasi. Izinkan akses lokasi pada browser.';
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    }
</script>
{{-- [UCS_INLINE_JS_START] --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    const semSel = document.getElementById('ucs_filter_semester');
    const mkSel  = document.querySelector('select[name="matkul"]');
    if (!semSel || !mkSel) return;

    const mkOpts = Array.from(mkSel.querySelectorAll('option[data-semester]'));

    function syncMkOptions(resetSelection) {
        const chosen = semSel.value;
        if (resetSelection) mkSel.value = '';
        mkOpts.forEach(opt => {
            const match = !chosen || opt.getAttribute('data-semester') === chosen;
            opt.hidden = !match;
            opt.disabled = !match;
            if (!match && opt.selected) mkSel.value = '';
        });
    }

    syncMkOptions(false);
    semSel.addEventListener('change', function () {
        syncMkOptions(true);
        if (semSel.form) semSel.form.submit();
    });
});
</script>
{{-- [UCS_INLINE_JS_END] --}}
@endsection
<script>
// ucsWebQrScannerEnhance: Perbaikan deteksi QR Code (kamera laptop + upload gambar QR + payload UCS-PRESENSI)
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    async function kirimHasilQrKeServer(decodedText, statusEl) {
        if (!decodedText) return;
        if (statusEl) {
            statusEl.innerHTML = '<span class="text-primary fw-semibold">Memverifikasi QR Code: ' + decodedText + '...</span>';
        }
        try {
            const resp = await fetch('/presensi/scan-qr', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ qr_data: decodedText })
            });
            const data = await resp.json();
            if (data.status) {
                if (statusEl) {
                    statusEl.innerHTML = '<div class="alert alert-success py-2 mb-0">' + (data.message || 'Presensi QR berhasil!') + '</div>';
                }
                setTimeout(() => window.location.reload(), 1100);
            } else {
                if (statusEl) {
                    statusEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">' + (data.message || 'QR Code tidak valid.') + '</div>';
                }
            }
        } catch (err) {
            if (statusEl) {
                statusEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Gagal mengirim data QR ke server.</div>';
            }
        }
    }

    // Sisipkan panel "Upload Gambar QR" pada area reader QR web jika tersedia
    const readerEl = document.getElementById('reader') || document.getElementById('qr-reader');
    if (readerEl && !document.getElementById('ucs-qr-file-box')) {
        const box = document.createElement('div');
        box.id = 'ucs-qr-file-box';
        box.className = 'mt-3 p-3 border rounded bg-light text-center';
        box.innerHTML = `
            <div class="small text-muted mb-2">Atau pindai QR Code langsung dari file gambar / tangkapan layar:</div>
            <input type="file" id="ucs-qr-file-input" accept="image/*" class="form-control form-control-sm mb-2">
            <div id="ucs-qr-scan-status" class="small"></div>
        `;
        readerEl.parentNode.insertBefore(box, readerEl.nextSibling);

        const fileInput = document.getElementById('ucs-qr-file-input');
        const statusEl = document.getElementById('ucs-qr-scan-status');

        fileInput.addEventListener('change', async function (e) {
            const file = e.target.files && e.target.files[0];
            if (!file) return;
            if (typeof Html5Qrcode !== 'undefined') {
                try {
                    const html5Qr = new Html5Qrcode('ucs-qr-temp-hidden');
                    const text = await html5Qr.scanFile(file, true);
                    await kirimHasilQrKeServer(text, statusEl);
                } catch (scanErr) {
                    statusEl.innerHTML = '<div class="alert alert-warning py-2 mb-0">QR Code tidak terbaca pada gambar tersebut. Pastikan gambar QR jelas dan tidak terpotong.</div>';
                }
            } else {
                statusEl.innerHTML = '<div class="alert alert-warning py-2 mb-0">Library Html5Qrcode belum dimuat di halaman ini.</div>';
            }
        });

        const hiddenDiv = document.createElement('div');
        hiddenDiv.id = 'ucs-qr-temp-hidden';
        hiddenDiv.style.display = 'none';
        document.body.appendChild(hiddenDiv);
    }
});
</script>
<script>
// ucsZxingFullFrameFix: Paksa ZXing decoder full-frame pada webcam laptop & auto-isi token
(function () {
    if (typeof Html5Qrcode !== 'undefined' && !Html5Qrcode.__ucsPatched) {
        const OrigHtml5Qrcode = Html5Qrcode;
        window.Html5Qrcode = function (elementId, configOrVerbose) {
            let cfg = { verbose: false, experimentalFeatures: { useBarCodeDetectorIfSupported: false } };
            if (typeof configOrVerbose === 'object' && configOrVerbose !== null) {
                cfg = Object.assign({}, configOrVerbose, {
                    experimentalFeatures: { useBarCodeDetectorIfSupported: false }
                });
            }
            return new OrigHtml5Qrcode(elementId, cfg);
        };
        window.Html5Qrcode.getCameras = OrigHtml5Qrcode.getCameras.bind(OrigHtml5Qrcode);
        window.Html5Qrcode.prototype = OrigHtml5Qrcode.prototype;
        window.Html5Qrcode.__ucsPatched = true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const tokenInput = document.querySelector('input[name="kode_qr"], input[name="kode_presensi"], input[name="token"], input[placeholder*="Arahkan QR"]');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
        let alreadySent = false;

        async function submitDetectedQr(val) {
            const clean = (val || '').trim();
            if (!clean || clean.startsWith('Arahkan') || alreadySent) return;
            alreadySent = true;

            if (tokenInput) {
                tokenInput.value = clean;
            }

            try {
                const resp = await fetch('/presensi/scan-qr', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ qr_data: clean })
                });
                const res = await resp.json();
                const statusBox = document.getElementById('ucs-qr-scan-status');
                if (res.status) {
                    if (statusBox) {
                        statusBox.innerHTML = '<div class="alert alert-success py-2 mb-0">' + (res.message || 'Presensi QR berhasil dicatat!') + '</div>';
                    }
                    setTimeout(() => window.location.reload(), 900);
                } else {
                    alreadySent = false;
                    if (statusBox) {
                        statusBox.innerHTML = '<div class="alert alert-danger py-2 mb-0">' + (res.message || 'QR tidak valid.') + '</div>';
                    }
                }
            } catch (e) {
                alreadySent = false;
            }
        }

        // Pantau apabila scanner bawaan mengisi kolom token input
        if (tokenInput) {
            let lastVal = tokenInput.value;
            setInterval(function () {
                if (tokenInput.value && tokenInput.value !== lastVal) {
                    lastVal = tokenInput.value;
                    submitDetectedQr(lastVal);
                }
            }, 350);
        }
    });
})();
</script>