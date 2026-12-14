<div class="card border-0 shadow-sm rounded-4 mb-4" id="ucsPanelVerifikasiIzin">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-1">Daftar Pengajuan Izin Mahasiswa</h5>
                <p class="text-muted small mb-0">
                    Sortir pengajuan izin sakit atau kesibukan berdasarkan semester mahasiswa dan mata kuliah, lalu verifikasi bukti foto.
                </p>
            </div>
            @php
                $jmlMenunggu = ($ucsPengajuanIzins ?? collect())->where('status', 'Menunggu')->count();
            @endphp
            <span class="badge {{ $jmlMenunggu > 0 ? 'bg-warning text-dark' : 'bg-secondary-subtle text-secondary' }} px-3 py-2 rounded-pill">
                Menunggu Verifikasi: {{ $jmlMenunggu }}
            </span>
        </div>

        @if(session('izin_success'))
            <div class="alert alert-success alert-dismissible fade show rounded-3 py-2" role="alert">
                {{ session('izin_success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('izin_error'))
            <div class="alert alert-danger alert-dismissible fade show rounded-3 py-2" role="alert">
                {{ session('izin_error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <!-- Bar Filter & Sortir Bertingkat: Semester Mahasiswa -> Mata Kuliah -> Status -->
        <div class="row g-2 align-items-end mb-3 bg-light p-3 rounded-3">
            <div class="col-md-3 col-sm-6">
                <label for="izin_filter_semester" class="form-label small fw-semibold text-secondary mb-1">
                    1. Semester Mahasiswa
                </label>
                <select id="izin_filter_semester" class="form-select form-select-sm">
                    <option value="">-- Semua Semester --</option>
                    @foreach(($ucsIzinSemesters ?? collect()) as $sem)
                        <option value="{{ $sem }}">Semester {{ $sem }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-4 col-sm-6">
                <label for="izin_filter_mk" class="form-label small fw-semibold text-secondary mb-1">
                    2. Mata Kuliah
                </label>
                <select id="izin_filter_mk" class="form-select form-select-sm">
                    <option value="">-- Semua Mata Kuliah --</option>
                    @foreach(($ucsIzinMatkuls ?? collect()) as $mk)
                        <option value="{{ $mk->kode_mk }}" data-semester="{{ $mk->semester }}">
                            [Sem. {{ $mk->semester }}] {{ $mk->nama_mk }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-3 col-sm-6">
                <label for="izin_filter_status" class="form-label small fw-semibold text-secondary mb-1">
                    3. Status Pengajuan
                </label>
                <select id="izin_filter_status" class="form-select form-select-sm">
                    <option value="">-- Semua Status --</option>
                    <option value="Menunggu">Menunggu</option>
                    <option value="Disetujui">Disetujui</option>
                    <option value="Ditolak">Ditolak</option>
                </select>
            </div>

            <div class="col-md-2 col-sm-6">
                <button type="button" id="izin_btn_reset" class="btn btn-sm btn-outline-secondary w-100">
                    Reset Sortir
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="ucsTablePengajuanIzin">
                <thead class="table-light">
                    <tr>
                        <th>No.</th>
                        <th>Mahasiswa</th>
                        <th>Semester</th>
                        <th>Mata Kuliah</th>
                        <th>Jenis & Keterangan</th>
                        <th>Foto Bukti</th>
                        <th>Status</th>
                        <th class="text-end">Aksi Verifikasi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(($ucsPengajuanIzins ?? collect()) as $i => $iz)
                        @php
                            $semVal = (string) ($iz->semester_tampil ?? '');
                            $mkVal  = (string) ($iz->kode_mk ?? '');
                            $stVal  = (string) ($iz->status ?? 'Menunggu');
                            $buktiUrl = !empty($iz->bukti_foto) ? route('presensi.izin.bukti', basename($iz->bukti_foto)) : '';
                        @endphp
                        <tr class="ucs-izin-row"
                            data-semester="{{ $semVal }}"
                            data-kode-mk="{{ $mkVal }}"
                            data-status="{{ $stVal }}">
                            <td>{{ $i + 1 }}</td>
                            <td>
                                <div class="fw-semibold">{{ $iz->nama_mahasiswa ?? $iz->nim }}</div>
                                <div class="text-muted small">{{ $iz->nim }}</div>
                            </td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                    Semester {{ $semVal !== '' ? $semVal : '-' }}
                                </span>
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $iz->nama_mk ?? $mkVal }}</div>
                                @if(!empty($iz->pertemuan_ke))
                                    <div class="text-muted small">Pertemuan ke-{{ $iz->pertemuan_ke }}</div>
                                @endif
                            </td>
                            <td style="max-width: 260px;">
                                <span class="badge mb-1 {{ ($iz->jenis_izin ?? 'Sakit') === 'Sakit' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-info-subtle text-info-emphasis' }}">
                                    {{ $iz->jenis_izin ?? 'Izin' }}
                                </span>
                                <div class="small text-dark">{{ $iz->keterangan ?? '-' }}</div>
                            </td>
                            <td>
                                @if($buktiUrl !== '')
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary py-1 px-2"
                                            onclick="ucsShowBuktiIzin('{{ $buktiUrl }}', '{{ addslashes($iz->nama_mahasiswa ?? $iz->nim) }}', '{{ addslashes($iz->jenis_izin ?? 'Izin') }}', '{{ addslashes($iz->keterangan ?? '') }}')">
                                        Lihat Bukti
                                    </button>
                                @else
                                    <span class="text-muted small">Tidak ada foto</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $stVal === 'Disetujui' ? 'bg-success' : ($stVal === 'Ditolak' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                    {{ $stVal }}
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <form action="{{ route('presensi.izin.terima', $iz->pk_id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                class="btn btn-sm {{ $stVal === 'Disetujui' ? 'btn-success' : 'btn-outline-success' }} fw-semibold"
                                                {{ $stVal === 'Disetujui' ? 'disabled' : '' }}
                                                onclick="return confirm('Terima pengajuan izin mahasiswa ini dan catat ke presensi?')">
                                            Terima
                                        </button>
                                    </form>
                                    <form action="{{ route('presensi.izin.tolak', $iz->pk_id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                class="btn btn-sm {{ $stVal === 'Ditolak' ? 'btn-danger' : 'btn-outline-danger' }} fw-semibold"
                                                {{ $stVal === 'Ditolak' ? 'disabled' : '' }}
                                                onclick="return confirm('Tolak pengajuan izin mahasiswa ini?')">
                                            Tolak
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr id="ucsIzinEmptyDefault">
                            <td colspan="8" class="text-center text-muted py-4">
                                Belum ada data pengajuan izin mahasiswa.
                            </td>
                        </tr>
                    @endforelse
                    <tr id="ucsIzinNoMatchRow" class="d-none">
                        <td colspan="8" class="text-center text-muted py-4">
                            Tidak ada pengajuan izin yang sesuai dengan filter semester / mata kuliah terpilih.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Preview Foto Bukti Izin -->
<div class="modal fade" id="ucsModalBuktiIzin" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="ucsModalBuktiTitle">Bukti Pengajuan Izin</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center bg-light">
                <img id="ucsModalBuktiImg" src="" alt="Foto Bukti Izin" class="img-fluid rounded-3 shadow-sm mb-3" style="max-height: 460px;">
                <p class="small text-dark mb-0" id="ucsModalBuktiKet"></p>
            </div>
        </div>
    </div>
</div>

<script>
function ucsShowBuktiIzin(url, nama, jenis, ket) {
    document.getElementById('ucsModalBuktiTitle').textContent = 'Bukti ' + jenis + ' — ' + nama;
    document.getElementById('ucsModalBuktiImg').src = url;
    document.getElementById('ucsModalBuktiKet').textContent = ket ? ('Keterangan: ' + ket) : '';
    const modalEl = document.getElementById('ucsModalBuktiIzin');
    if (window.bootstrap && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    } else {
        window.open(url, '_blank');
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const semSel = document.getElementById('izin_filter_semester');
    const mkSel  = document.getElementById('izin_filter_mk');
    const stSel  = document.getElementById('izin_filter_status');
    const btnReset = document.getElementById('izin_btn_reset');
    const rows = Array.from(document.querySelectorAll('#ucsTablePengajuanIzin tbody tr.ucs-izin-row'));
    const noMatchRow = document.getElementById('ucsIzinNoMatchRow');
    if (!semSel || !mkSel || !stSel) return;

    const mkOpts = Array.from(mkSel.querySelectorAll('option[data-semester]'));

    function syncMkDropdown(resetMk) {
        const chosenSem = semSel.value;
        if (resetMk) mkSel.value = '';
        mkOpts.forEach(opt => {
            const ok = !chosenSem || opt.getAttribute('data-semester') === chosenSem;
            opt.hidden = !ok;
            opt.disabled = !ok;
            if (!ok && opt.selected) mkSel.value = '';
        });
    }

    function applyIzinFilter() {
        const s = semSel.value;
        const m = mkSel.value;
        const st = stSel.value;
        let visibleCount = 0;

        rows.forEach(tr => {
            const matchSem = !s || tr.getAttribute('data-semester') === s;
            const matchMk  = !m || tr.getAttribute('data-kode-mk') === m;
            const matchSt  = !st || tr.getAttribute('data-status') === st;
            const show = matchSem && matchMk && matchSt;
            tr.classList.toggle('d-none', !show);
            if (show) visibleCount++;
        });

        if (noMatchRow && rows.length > 0) {
            noMatchRow.classList.toggle('d-none', visibleCount > 0);
        }
    }

    semSel.addEventListener('change', function () {
        syncMkDropdown(true);
        applyIzinFilter();
    });
    mkSel.addEventListener('change', applyIzinFilter);
    stSel.addEventListener('change', applyIzinFilter);

    if (btnReset) {
        btnReset.addEventListener('click', function () {
            semSel.value = '';
            stSel.value = '';
            syncMkDropdown(true);
            applyIzinFilter();
        });
    }
});
</script>