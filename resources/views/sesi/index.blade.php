@extends('layouts.app')

@section('title', 'Kelola Sesi Presensi')
@section('page-title', 'Kelola Sesi Presensi')

@section('content')
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Buka Sesi Presensi Baru</h5>

            <form method="POST" action="{{ route('sesi.store') }}">
                @csrf

                <div class="mb-3">
                    <label class="form-label fw-semibold">Jadwal Perkuliahan (Opsional)</label>
                    <select name="id_jadwal" class="form-select">
                        <option value="">-- Pilih Jadwal --</option>
                        @foreach ($jadwals as $j)
                            <option value="{{ $j->id_jadwal }}">
                                {{ $j->hari }} ({{ substr((string)$j->jam_mulai, 0, 5) }}-{{ substr((string)$j->jam_selesai, 0, 5) }}) — {{ $j->mataKuliah->nama_mk ?? $j->kode_mk }} [Sem. {{ $j->mataKuliah->semester ?? 1 }}]
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Mata Kuliah</label>
                    <select name="kode_mk" class="form-select" required>
                        <option value="">-- Pilih Mata Kuliah --</option>
                        @foreach ($mataKuliahs as $mk)
                            <option value="{{ $mk->kode_mk }}" @selected(isset($selectedMk) && $selectedMk === $mk->nama_mk)>
                                {{ $mk->kode_mk }} - {{ $mk->nama_mk }} (Sem. {{ $mk->semester ?? 1 }} • {{ $mk->program_studi ?? 'TI' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">Pertemuan Ke-</label>
                        <input type="number" name="pertemuan_ke" class="form-control" min="1" max="30" value="{{ old('pertemuan_ke', 1) }}" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">Tanggal</label>
                        <input type="date" name="tanggal" class="form-control" value="{{ old('tanggal', date('Y-m-d')) }}" required>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">Waktu Buka</label>
                        <input type="time" name="waktu_buka" class="form-control" value="{{ old('waktu_buka', '08:00') }}" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">Waktu Tutup</label>
                        <input type="time" name="waktu_tutup" class="form-control" value="{{ old('waktu_tutup', '23:59') }}" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Metode Presensi</label>
                    <select name="metode" id="select-metode-sesi" class="form-select" onchange="toggleLokasiFields()">
                        <option value="qr">QR Code (Tampilkan di Layar / Scan HP)</option>
                        <option value="pin">PIN (6 Karakter)</option>
                        <option value="lokasi">Lokasi (GPS Kampus)</option>
                    </select>
                </div>

                <div id="box-lokasi-sesi" class="border rounded p-3 bg-light mb-3" style="display: none;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-primary">Pengaturan Radius Lokasi Kampus</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="isiLokasiDosen()">Ambil GPS Saya</button>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <input type="text" name="latitude" id="sesi-lat" class="form-control form-control-sm" placeholder="Latitude (contoh: -7.816)">
                        </div>
                        <div class="col-6">
                            <input type="text" name="longitude" id="sesi-lng" class="form-control form-control-sm" placeholder="Longitude (contoh: 112.011)">
                        </div>
                        <div class="col-12">
                            <input type="number" name="radius_meter" class="form-control form-control-sm" value="100" min="10" max="5000" placeholder="Radius maksimal (meter)">
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-purple w-100 py-2">
                    <i class="fa-solid fa-door-open me-1"></i> Buka Sesi Presensi
                </button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card p-4 border-0 shadow-sm">
            <h5 class="fw-bold mb-3">Daftar Sesi Presensi</h5>

            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Mata Kuliah</th>
                            <th>Pert. & Tanggal</th>
                            <th>PIN / QR Code</th>
                            <th>Metode</th>
                            <th>Masuk</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sesis as $s)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $s->mataKuliah->nama_mk ?? $s->kode_mk }}</div>
                                    <small class="text-muted">Sem. {{ $s->mataKuliah->semester ?? 1 }} • {{ substr((string)$s->waktu_buka, 0, 5) }} - {{ substr((string)$s->waktu_tutup, 0, 5) }}</small>
                                </td>
                                <td>
                                    <div>Pert. {{ $s->pertemuan_ke }}</div>
                                    <small class="text-muted">{{ $s->tanggal }}</small>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-dark fs-6">{{ $s->token_pin }}</span>
                                        @if ($s->status === 'Aktif' && $s->token_qr)
                                            <button type="button"
                                                    id="btn-qr-{{ $s->id_sesi }}"
                                                    class="btn btn-sm btn-outline-primary"
                                                    onclick="bukaModalQr({
                                                        id: '{{ $s->id_sesi }}',
                                                        matkul: @js($s->mataKuliah->nama_mk ?? $s->kode_mk),
                                                        pertemuan: '{{ $s->pertemuan_ke }}',
                                                        tanggal: '{{ $s->tanggal }}',
                                                        tutup: '{{ substr((string)$s->waktu_tutup, 0, 5) }}',
                                                        pin: '{{ $s->token_pin }}',
                                                        qr: '{{ $s->token_qr }}',
                                                        actionUrl: '{{ route('sesi.token', $s->id_sesi) }}'
                                                    })">
                                                <i class="fa-solid fa-qrcode me-1"></i> QR
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-uppercase small fw-semibold">
                                    {{ $s->metode }}
                                    @if ($s->metode === 'lokasi')
                                        <div class="text-muted fw-normal" style="font-size: 11px;">Max {{ $s->radius_meter ?? 100 }}m</div>
                                    @endif
                                </td>
                                <td><span class="badge bg-primary">{{ $s->presensis_count ?? 0 }}</span></td>
                                <td>
                                    @if ($s->status === 'Aktif')
                                        <span class="badge bg-success">Aktif</span>
                                    @else
                                        <span class="badge bg-secondary">Selesai</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($s->status === 'Aktif')
                                        <form method="POST" action="{{ route('sesi.tutup', $s->id_sesi) }}"
                                              onsubmit="return confirm('Tutup sesi ini? Mahasiswa yang belum absen otomatis dicatat Alpha.')">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-danger">Tutup</button>
                                        </form>
                                    @else
                                        <span class="text-muted small">Ditutup</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada sesi presensi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- MODAL PROYEKTOR QR CODE VISUAL --}}
<div class="modal fade" id="modalQrProyektor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="qr-modal-matkul">QR Code Presensi</h5>
                    <small class="text-white-50" id="qr-modal-sub">Pertemuan 1</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center p-4">
                <p class="text-muted small mb-3">
                    Arahkan kamera aplikasi mobile <strong>Flutter</strong> atau pemindai QR ke kode di bawah ini:
                </p>

                <div class="d-inline-block p-3 bg-white border rounded-3 shadow-sm mb-3">
                    <div id="qr-canvas-container" class="d-flex justify-content-center align-items-center" style="min-width: 300px; min-height: 300px;"></div>
                </div>

                <div class="bg-light border rounded-3 p-3 mb-3">
                    <div class="text-muted small fw-semibold">PIN ALTERNATIF (6 KARAKTER)</div>
                    <div class="fs-2 fw-bold text-primary tracking-widest" id="qr-modal-pin" style="letter-spacing: 6px;">------</div>
                    <div class="text-muted mt-1" style="font-size: 11px;">
                        Token QR: <code id="qr-modal-uuid">-</code>
                        <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-decoration-none" onclick="salinTokenQr()">Salin</button>
                    </div>
                </div>

                <div class="d-flex justify-content-center gap-2">
                    <form method="POST" id="form-rotasi-qr" action="#">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary btn-sm">
                            <i class="fa-solid fa-rotate me-1"></i> Perbarui QR & PIN
                        </button>
                    </form>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup Layar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    function toggleLokasiFields() {
        const metode = document.getElementById('select-metode-sesi').value;
        document.getElementById('box-lokasi-sesi').style.display = (metode === 'lokasi') ? 'block' : 'none';
    }

    function isiLokasiDosen() {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('sesi-lat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('sesi-lng').value = pos.coords.longitude.toFixed(7);
        });
    }

    function bukaModalQr(data) {
        document.getElementById('qr-modal-matkul').textContent = data.matkul;
        document.getElementById('qr-modal-sub').textContent =
            'Pertemuan ' + data.pertemuan + ' • ' + data.tanggal + ' (Tutup pukul ' + data.tutup + ')';
        document.getElementById('qr-modal-pin').textContent = data.pin;
        document.getElementById('qr-modal-uuid').textContent = data.qr;
        document.getElementById('form-rotasi-qr').action = data.actionUrl;

        const container = document.getElementById('qr-canvas-container');
        container.innerHTML = '';

        if (typeof QRCode !== 'undefined') {
            new QRCode(container, {
                text: data.qr,
                width: 300,
                height: 300,
                colorDark: '#111827',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.L
            });
        } else {
            container.innerHTML = '<div class="text-danger small p-3">Library QR gagal dimuat. Gunakan PIN 6 karakter di bawah.</div>';
        }

        const modalEl = document.getElementById('modalQrProyektor');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    }

    function salinTokenQr() {
        const uuid = document.getElementById('qr-modal-uuid').textContent;
        if (navigator.clipboard && uuid) {
            navigator.clipboard.writeText(uuid);
            alert('Token QR berhasil disalin: ' + uuid);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        @if (session('open_qr_sesi_id'))
            const autoBtn = document.getElementById('btn-qr-{{ session('open_qr_sesi_id') }}');
            if (autoBtn) {
                autoBtn.click();
            }
        @endif
    });
</script>
@endsection