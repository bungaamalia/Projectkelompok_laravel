<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-1">Ajukan Izin Tidak Hadir</h5>
                <p class="text-muted small mb-0">
                    Pilih mata kuliah, kategori izin (Sakit atau Kesibukan), keterangan, serta unggah foto bukti pendukung.
                </p>
            </div>
            @if(!empty($ucsMhsProfile))
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill">
                    NIM: {{ $ucsMhsProfile->nim }} &bull; Semester {{ $ucsMhsProfile->semester ?? '-' }}
                </span>
            @endif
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
        @if($errors->hasAny(['kode_mk', 'jenis_izin', 'keterangan', 'bukti_foto']))
            <div class="alert alert-danger rounded-3 py-2 small">
                <ul class="mb-0 ps-3">
                    @foreach($errors->only(['kode_mk', 'jenis_izin', 'keterangan', 'bukti_foto']) as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('presensi.izin.ajukan') }}" method="POST" enctype="multipart/form-data" class="row g-3">
            @csrf
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Mata Kuliah / Sesi Kuliah <span class="text-danger">*</span></label>
                <select name="kode_mk" id="ucs_mhs_kode_mk" class="form-select" required>
                    <option value="">-- Pilih Mata Kuliah --</option>
                    @foreach(($ucsMhsMatkuls ?? collect()) as $mk)
                        <option value="{{ $mk->kode_mk }}"
                                data-sesi="{{ $mk->active_id_sesi ?? '' }}"
                                {{ old('kode_mk') === $mk->kode_mk ? 'selected' : '' }}>
                            [Sem. {{ $mk->semester }}] {{ $mk->kode_mk }} — {{ $mk->nama_mk }}
                            @if(!empty($mk->pertemuan_ke)) (Pertemuan {{ $mk->pertemuan_ke }}) @endif
                        </option>
                    @endforeach
                </select>
                <input type="hidden" name="id_sesi" id="ucs_mhs_id_sesi" value="{{ old('id_sesi') }}">
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-semibold">Jenis Izin <span class="text-danger">*</span></label>
                <select name="jenis_izin" id="ucs_mhs_jenis_izin" class="form-select" required>
                    <option value="Sakit" {{ old('jenis_izin') === 'Sakit' ? 'selected' : '' }}>Izin Sakit</option>
                    <option value="Kesibukan" {{ old('jenis_izin') === 'Kesibukan' ? 'selected' : '' }}>Izin Kesibukan / Kegiatan</option>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-semibold" id="ucs_label_bukti">
                    Foto Bukti Izin Sakit (JPG/PNG, Maks. 3MB) <span class="text-danger" id="ucs_req_bukti">*</span>
                </label>
                <input type="file" name="bukti_foto" id="ucs_mhs_bukti_foto" accept="image/jpeg,image/png,image/webp" class="form-control" required>
            </div>

            <div class="col-md-9">
                <label class="form-label small fw-semibold">Keterangan Lengkap <span class="text-danger">*</span></label>
                <textarea name="keterangan" rows="2" class="form-control" required
                          placeholder="Tuliskan keterangan kondisi sakit atau detail kesibukan/kegiatan...">{{ old('keterangan') }}</textarea>
            </div>

            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
                    Kirim Pengajuan Izin
                </button>
            </div>

            <div class="col-12 d-none" id="ucs_preview_wrap">
                <div class="border rounded-3 p-2 bg-light d-inline-flex align-items-center gap-3">
                    <img id="ucs_preview_img" src="" alt="Preview Bukti" style="max-height: 90px; border-radius: 8px;">
                    <div class="small text-muted">Preview foto bukti yang akan diunggah</div>
                </div>
            </div>
        </form>

        @if(($ucsMhsRiwayatIzin ?? collect())->isNotEmpty())
            <hr class="my-4">
            <h6 class="fw-bold mb-3">Riwayat Pengajuan Izin Saya</h6>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>No.</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Keterangan</th>
                            <th>Foto Bukti</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ucsMhsRiwayatIzin as $idx => $rz)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td>
                                    <span class="badge bg-secondary-subtle text-secondary me-1">Sem. {{ $rz->semester_tampil }}</span>
                                    <span class="fw-semibold">{{ $rz->nama_mk ?? $rz->kode_mk }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $rz->jenis_izin === 'Sakit' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-info-subtle text-info-emphasis' }}">
                                        {{ $rz->jenis_izin }}
                                    </span>
                                </td>
                                <td class="small">{{ $rz->keterangan }}</td>
                                <td>
                                    @if(!empty($rz->bukti_foto))
                                        <a href="{{ route('presensi.izin.bukti', basename($rz->bukti_foto)) }}" target="_blank" class="btn btn-xs btn-outline-primary btn-sm py-0 px-2">
                                            Lihat Foto
                                        </a>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                                <td>
                                    @php $st = $rz->status ?? 'Menunggu'; @endphp
                                    <span class="badge {{ $st === 'Disetujui' ? 'bg-success' : ($st === 'Ditolak' ? 'bg-danger' : 'bg-secondary') }}">
                                        {{ $st }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const mkSel = document.getElementById('ucs_mhs_kode_mk');
    const sesiInp = document.getElementById('ucs_mhs_id_sesi');
    const jenisSel = document.getElementById('ucs_mhs_jenis_izin');
    const fileInp = document.getElementById('ucs_mhs_bukti_foto');
    const lblBukti = document.getElementById('ucs_label_bukti');
    const prevWrap = document.getElementById('ucs_preview_wrap');
    const prevImg = document.getElementById('ucs_preview_img');

    if (mkSel && sesiInp) {
        mkSel.addEventListener('change', function () {
            const opt = mkSel.options[mkSel.selectedIndex];
            sesiInp.value = opt ? (opt.getAttribute('data-sesi') || '') : '';
        });
    }

    if (jenisSel && fileInp && lblBukti) {
        jenisSel.addEventListener('change', function () {
            if (jenisSel.value === 'Sakit') {
                fileInp.required = true;
                lblBukti.innerHTML = 'Foto Bukti Izin Sakit (JPG/PNG, Maks. 3MB) <span class="text-danger">*</span>';
            } else {
                fileInp.required = false;
                lblBukti.innerHTML = 'Foto Bukti Kesibukan / Surat Tugas (Opsional, Maks. 3MB)';
            }
        });
    }

    if (fileInp && prevWrap && prevImg) {
        fileInp.addEventListener('change', function () {
            const f = fileInp.files && fileInp.files[0];
            if (!f) {
                prevWrap.classList.add('d-none');
                return;
            }
            const reader = new FileReader();
            reader.onload = e => {
                prevImg.src = e.target.result;
                prevWrap.classList.remove('d-none');
            };
            reader.readAsDataURL(f);
        });
    }
});
</script>
{{-- [UCS_MHS_IZIN_START] --}}
@include('presensi.partials.form_izin_mahasiswa')
{{-- [UCS_MHS_IZIN_END] --}}
