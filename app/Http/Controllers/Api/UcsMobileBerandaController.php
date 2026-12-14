<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UcsMobileBerandaController extends Controller
{
    private function resolveAuthContext(Request $request): array
    {
        $user = $request->user() ?? Auth::user();

        $bearer = $request->bearerToken() ?: trim((string) $request->input('token', ''));
        if (!$user && $bearer !== '' && class_exists(\Laravel\Sanctum\PersonalAccessToken::class)) {
            $pat = \Laravel\Sanctum\PersonalAccessToken::findToken($bearer);
            if ($pat && $pat->tokenable) {
                $user = $pat->tokenable;
            }
        }

        $uid       = trim((string) $request->input('user_id', ''));
        $uname     = trim((string) $request->input('username', ''));
        $nimParam  = trim((string) $request->input('nim', ''));
        $nidnParam = trim((string) $request->input('nidn', ''));
        $email     = trim((string) $request->input('email', ''));
        $namaReq   = trim((string) $request->input('name', ''));

        if (!$user && $uid !== '' && is_numeric($uid)) {
            $user = DB::table('users')->where('id', (int) $uid)->first();
        }
        if (!$user && $uname !== '') {
            $user = DB::table('users')->where('username', $uname)->first();
        }
        if (!$user && $nimParam !== '') {
            $user = DB::table('users')->where('username', $nimParam)->first();
            if (!$user && Schema::hasTable('mahasiswas')) {
                $mRow = DB::table('mahasiswas')->where('nim', $nimParam)->first();
                if ($mRow) {
                    $fk = $mRow->id_user ?? ($mRow->user_id ?? null);
                    if ($fk) $user = DB::table('users')->where('id', $fk)->first();
                }
            }
        }
        if (!$user && $nidnParam !== '') {
            $user = DB::table('users')->where('username', $nidnParam)->first();
            if (!$user && Schema::hasTable('dosens')) {
                $dRow = DB::table('dosens')->where('nidn', $nidnParam)->first();
                if ($dRow) {
                    $fk = $dRow->id_user ?? ($dRow->user_id ?? null);
                    if ($fk) $user = DB::table('users')->where('id', $fk)->first();
                }
            }
        }
        if (!$user && $email !== '' && Schema::hasColumn('users', 'email')) {
            $user = DB::table('users')->where('email', $email)->first();
        }
        if (!$user && $namaReq !== '') {
            $user = DB::table('users')->where('name', $namaReq)->first();
        }

        $role = strtolower(trim((string) ($user->role ?? $request->input('role', 'mahasiswa'))));
        if ($role === '') $role = 'mahasiswa';

        $mhs = null;
        if (Schema::hasTable('mahasiswas')) {
            if ($user) {
                $mhs = DB::table('mahasiswas')->where(function ($q) use ($user, $nimParam) {
                    if (Schema::hasColumn('mahasiswas', 'id_user')) $q->orWhere('id_user', $user->id);
                    if (Schema::hasColumn('mahasiswas', 'user_id')) $q->orWhere('user_id', $user->id);
                    if (!empty($user->username)) $q->orWhere('nim', $user->username);
                    if ($nimParam !== '') $q->orWhere('nim', $nimParam);
                })->first();
            } elseif ($nimParam !== '' || $uname !== '') {
                $lookupNim = $nimParam !== '' ? $nimParam : $uname;
                $mhs = DB::table('mahasiswas')->where('nim', $lookupNim)->first();
            }
        }

        $dosen = null;
        if (Schema::hasTable('dosens')) {
            if ($user) {
                $dosen = DB::table('dosens')->where(function ($q) use ($user, $nidnParam) {
                    if (Schema::hasColumn('dosens', 'id_user')) $q->orWhere('id_user', $user->id);
                    if (Schema::hasColumn('dosens', 'user_id')) $q->orWhere('user_id', $user->id);
                    if (!empty($user->username)) $q->orWhere('nidn', $user->username);
                    if ($nidnParam !== '') $q->orWhere('nidn', $nidnParam);
                })->first();
            } elseif ($nidnParam !== '' || $uname !== '') {
                $lookupNidn = $nidnParam !== '' ? $nidnParam : $uname;
                $dosen = DB::table('dosens')->where('nidn', $lookupNidn)->first();
            }
        }

        if ($dosen && !$mhs && empty($user->role)) {
            $role = 'dosen';
        }

        return [$user, $mhs, $dosen, $role];
    }

    private function tanggalIndonesia(): array
    {
        $hariMap = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        ];
        $bulanMap = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $hariIni = $hariMap[date('l')] ?? 'Senin';
        $tanggalLengkap = $hariIni . ', ' . date('j') . ' ' . ($bulanMap[(int) date('n')] ?? date('F')) . ' ' . date('Y');
        return [$hariIni, $tanggalLengkap, date('H:i')];
    }

    private function kodeMkDosen(string $nidn): array
    {
        $codes = [];
        if ($nidn === '') return $codes;

        if (Schema::hasTable('mata_kuliahs') && Schema::hasColumn('mata_kuliahs', 'nidn')) {
            $codes = array_merge($codes, DB::table('mata_kuliahs')->where('nidn', $nidn)->pluck('kode_mk')->all());
        }
        $jadwalTbl = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])->first(fn($t) => Schema::hasTable($t));
        if ($jadwalTbl && Schema::hasColumn($jadwalTbl, 'nidn')) {
            $codes = array_merge($codes, DB::table($jadwalTbl)->where('nidn', $nidn)->pluck('kode_mk')->all());
        }
        if (Schema::hasTable('sesi_presensis') && Schema::hasColumn('sesi_presensis', 'nidn')) {
            $codes = array_merge($codes, DB::table('sesi_presensis')->where('nidn', $nidn)->pluck('kode_mk')->all());
        }
        return array_values(array_unique(array_filter($codes)));
    }

    private function normalisasiHari(?string $raw): string
    {
        $h = strtolower(trim((string) $raw));
        $h = str_replace(["'", "`"], '', $h);
        return match ($h) {
            'senin', 'monday'       => 'Senin',
            'selasa', 'tuesday'     => 'Selasa',
            'rabu', 'wednesday'     => 'Rabu',
            'kamis', 'thursday'     => 'Kamis',
            'jumat', 'friday'       => 'Jumat',
            'sabtu', 'saturday'     => 'Sabtu',
            'minggu', 'ahad', 'sunday' => 'Minggu',
            default                 => $raw !== null && trim($raw) !== '' ? ucfirst(strtolower(trim($raw))) : 'Senin',
        };
    }

    public function jadwalLengkap(Request $request)
    {
        return $this->beranda($request);
    }

    public function beranda(Request $request)
    {
        if (Schema::hasTable('sesi_presensis') && Schema::hasColumn('sesi_presensis', 'tanggal')) {
            DB::table('sesi_presensis')
                ->whereRaw("LOWER(status) = 'aktif'")
                ->whereDate('tanggal', '<', date('Y-m-d'))
                ->update(['status' => 'Selesai', 'updated_at' => now()]);
        }
        [$user, $mhs, $dosen, $role] = $this->resolveAuthContext($request);
        [$hariIni, $tanggalLengkap, $jamSekarang] = $this->tanggalIndonesia();

        $fotoUrl = null;
        if ($user && !empty($user->foto_profil)) {
            $fotoUrl = url('/storage/' . ltrim((string) $user->foto_profil, '/'));
        }

        if ($role === 'admin') {
// semua_jadwal_admin_ready
            $jadwalTblAdmin = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])->first(fn($t) => Schema::hasTable($t));
            $semuaJadwalAdmin = collect();
            if ($jadwalTblAdmin && Schema::hasTable('mata_kuliahs')) {
                $semuaJadwalAdmin = DB::table($jadwalTblAdmin . ' as jp')
                    ->leftJoin('mata_kuliahs as mk', 'jp.kode_mk', '=', 'mk.kode_mk')
                    ->select(
                        'jp.kode_mk',
                        DB::raw('COALESCE(mk.nama_mk, jp.kode_mk) as nama_mk'),
                        DB::raw('COALESCE(mk.semester, 1) as semester'),
                        'jp.hari',
                        'jp.jam_mulai',
                        'jp.jam_selesai',
                        Schema::hasColumn($jadwalTblAdmin, 'ruang') ? 'jp.ruang' : DB::raw("'-' as ruang")
                    )
                    ->orderBy('jp.jam_mulai')
                    ->get()
                    ->map(function ($j) {
                        $j->hari = $this->normalisasiHari($j->hari ?? '');
                        $j->jam_mulai = substr((string) ($j->jam_mulai ?? '00:00'), 0, 5);
                        $j->jam_selesai = substr((string) ($j->jam_selesai ?? '23:59'), 0, 5);
                        return $j;
                    })->values();
            }

            return response()->json($this->attachLatestFotoPayload([
                'status'          => true,
                'role'            => 'admin',
                'nama'            => $user->name ?? 'Administrator',
                'username'        => $user->username ?? 'admin',
                'hari_ini'        => $hariIni,
                'tanggal_lengkap' => $tanggalLengkap,
                'foto_profil_url' => (function () use ($fotoUrl, $user, $mhs, $dosen) {
                    // ucsSyncFotoBerandaHook: baca foto terbaru dari users/mahasiswas/dosens sebagai base64 agar bebas CORS
                    $rawF = '';
                    foreach ([$user, $mhs, $dosen] as $o) {
                        if (!$o) continue;
                        foreach (['foto', 'foto_profil', 'avatar', 'gambar', 'photo'] as $c) {
                            if (!empty($o->$c)) { $rawF = trim((string) $o->$c); break 2; }
                        }
                    }
                    if ($rawF !== '') {
                        if (str_starts_with($rawF, 'data:image/')) return $rawF;
                        $rel = ltrim(preg_replace('#^https?://[^/]+/#', '', $rawF), '/');
                        foreach ([public_path($rel), public_path('storage/' . $rel), storage_path('app/public/' . $rel)] as $fp) {
                            if (is_file($fp) && is_readable($fp)) {
                                $mime = mime_content_type($fp) ?: 'image/jpeg';
                                $bin = file_get_contents($fp);
                                if ($bin !== false) return 'data:' . $mime . ';base64,' . base64_encode($bin);
                            }
                        }
                    }
                    return $fotoUrl;
                })(),
                'semua_jadwal'    => $semuaJadwalAdmin,
                'ringkasan_admin' => [
                    'total_mahasiswa' => Schema::hasTable('mahasiswas') ? DB::table('mahasiswas')->count() : 0,
                    'total_dosen'     => Schema::hasTable('dosens') ? DB::table('dosens')->count() : 0,
                    'total_matkul'    => Schema::hasTable('mata_kuliahs') ? DB::table('mata_kuliahs')->count() : 0,
                    'sesi_aktif'      => Schema::hasTable('sesi_presensis') ? DB::table('sesi_presensis')->whereRaw("LOWER(status) = 'aktif'")->count() : 0,
                    'izin_menunggu'   => Schema::hasTable('pengajuan_izins') ? DB::table('pengajuan_izins')->whereRaw("LOWER(status) = 'menunggu'")->count() : 0,
                    'total_user'      => Schema::hasTable('users') ? DB::table('users')->count() : 0,
                ],
            ], $request));
        }

        $sesiAktifMap = Schema::hasTable('sesi_presensis')
            ? DB::table('sesi_presensis')
                ->whereRaw("LOWER(status) = 'aktif'")
                ->orderByDesc('id_sesi')
                ->get()
                ->keyBy(fn($s) => strtoupper(trim((string) $s->kode_mk)))
            : collect();

        $jadwalTbl = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])
            ->first(fn($t) => Schema::hasTable($t));

        if ($role === 'dosen') {
            $nidn = $dosen->nidn ?? ($user->username ?? '');
            $namaDosen = $dosen->nama ?? ($user->name ?? 'Dosen');
            $kodeDiampu = $this->kodeMkDosen($nidn);

            $matkulDiampu = collect();
            if (Schema::hasTable('mata_kuliahs')) {
                $qMk = DB::table('mata_kuliahs');
                if (!empty($kodeDiampu)) {
                    $qMk->whereIn('kode_mk', $kodeDiampu);
                } elseif (Schema::hasColumn('mata_kuliahs', 'nidn') && $nidn !== '') {
                    $qMk->where('nidn', $nidn);
                }
                $matkulDiampu = $qMk->orderBy('nama_mk')->get()->map(function ($mk) use ($sesiAktifMap) {
                    $aktif = $sesiAktifMap->get(strtoupper(trim((string) $mk->kode_mk)));
                    return [
                        'kode_mk'       => $mk->kode_mk,
                        'nama_mk'       => $mk->nama_mk,
                        'semester'      => (int) ($mk->semester ?? 1),
                        'sks'           => (int) ($mk->sks ?? 3),
                        'sesi_aktif'    => $aktif !== null,
                        'id_sesi_aktif' => $aktif->id_sesi ?? null,
                        'metode' => $aktif->metode ?? 'QR', 'pertemuan' => $aktif->pertemuan ?? 1, 'jam_tutup' => $aktif->jam_tutup ?? ($aktif->waktu_selesai ?? '23:59'), 'kode_presensi' => $aktif->kode_presensi ?? ($aktif->token ?? ''), 'qr_payload' => $aktif !== null ? ('UCS|' . $aktif->id_sesi . '|' . ($aktif->kode_presensi ?? ($aktif->token ?? ''))) : '',
                    ];
                })->values();
            }

            $jadwalsDosen = collect();
            if ($jadwalTbl && Schema::hasTable('mata_kuliahs')) {
                $qJ = DB::table($jadwalTbl . ' as jp')
                    ->join('mata_kuliahs as mk', 'jp.kode_mk', '=', 'mk.kode_mk');

                if (!empty($kodeDiampu)) {
                    $qJ->whereIn('mk.kode_mk', $kodeDiampu);
                } elseif ($nidn !== '' && Schema::hasColumn($jadwalTbl, 'nidn')) {
                    $qJ->where('jp.nidn', $nidn);
                }

                $jadwalsDosen = $qJ->select(
                    'mk.kode_mk',
                    'mk.nama_mk',
                    DB::raw('COALESCE(mk.semester, 1) as semester'),
                    'jp.hari',
                    'jp.jam_mulai',
                    'jp.jam_selesai',
                    Schema::hasColumn($jadwalTbl, 'ruang') ? 'jp.ruang' : DB::raw("'-' as ruang")
                )->orderBy('jp.jam_mulai')->get()->map(function ($j) use ($hariIni, $jamSekarang, $sesiAktifMap) {
                    $mulai = substr((string) ($j->jam_mulai ?? '00:00'), 0, 5);
                    $selesai = substr((string) ($j->jam_selesai ?? '23:59'), 0, 5);
                    $sesiAktif = $sesiAktifMap->get(strtoupper(trim((string) $j->kode_mk)));
                    $inTime = (strcasecmp(trim((string) $j->hari), $hariIni) === 0) && ($jamSekarang >= $mulai && $jamSekarang <= $selesai);
                    $j->hari = $this->normalisasiHari($j->hari ?? ""); $j->jam_mulai = $mulai;
                    $j->jam_selesai = $selesai;
                    $j->sedang_berlangsung = ($sesiAktif !== null) || $inTime;
                    $j->id_sesi_aktif = $sesiAktif->id_sesi ?? null;
                    return $j;
                });
            }

            $jadwalHariIniDosen = $jadwalsDosen->filter(function ($j) use ($hariIni) {
                return strcasecmp(trim((string) $j->hari), $hariIni) === 0;
            })->values();

            $izinList = $this->queryIzinDosen($kodeDiampu, false);

            return response()->json([
                'status'           => true,
                'role'             => 'dosen',
                'nama'             => $namaDosen,
                'nidn'             => $nidn,
                'hari_ini'         => $hariIni,
                'tanggal_lengkap'  => $tanggalLengkap,
                'foto_profil_url'  => $fotoUrl,
                'jadwal_hari_ini'  => $jadwalHariIniDosen,
                'semua_jadwal'     => $jadwalsDosen->values(),
                'matkul_diampu'    => $matkulDiampu,
                'izin_menunggu'    => $izinList,
            ]);
        }

        // ROLE MAHASISWA
        $nim = $mhs->nim ?? ($user->username ?? $request->input('nim', ''));
        $namaMhs = $user->name ?? ($mhs->nama ?? $request->input('name', 'Mahasiswa'));
        $semester = (int) ($mhs->semester ?? 5);
        $prodi = $mhs->prodi ?? ($mhs->jurusan ?? 'Teknik Informatika');

        $jadwals = collect();
        if ($jadwalTbl && Schema::hasTable('mata_kuliahs')) {
            $qJadwal = DB::table($jadwalTbl . ' as jp')
                ->join('mata_kuliahs as mk', 'jp.kode_mk', '=', 'mk.kode_mk');

            if (Schema::hasTable('dosens')) {
                $qJadwal->leftJoin('dosens as d', 'jp.nidn', '=', 'd.nidn');
                if (Schema::hasColumn('dosens', 'id_user') && Schema::hasTable('users')) {
                    $qJadwal->leftJoin('users as ud', 'd.id_user', '=', 'ud.id');
                }
            }

            if (Schema::hasColumn('mata_kuliahs', 'semester')) {
                $qJadwal->where('mk.semester', $semester);
            }

            $dosenCol = Schema::hasTable('users') && Schema::hasColumn('dosens', 'id_user')
                ? DB::raw('COALESCE(ud.name, jp.nidn) as nama_dosen')
                : DB::raw('jp.nidn as nama_dosen');

            $jadwals = $qJadwal->select(
                'mk.kode_mk',
                'mk.nama_mk',
                DB::raw('COALESCE(mk.semester, ' . $semester . ') as semester'),
                'jp.hari',
                'jp.jam_mulai',
                'jp.jam_selesai',
                Schema::hasColumn($jadwalTbl, 'ruang') ? 'jp.ruang' : DB::raw("'-' as ruang"),
                $dosenCol
            )->orderBy('jp.jam_mulai')->get()->map(function ($j) use ($hariIni, $jamSekarang, $sesiAktifMap) {
                $kodeUpper = strtoupper(trim((string) $j->kode_mk));
                $mulai = substr((string) ($j->jam_mulai ?? '00:00'), 0, 5);
                $selesai = substr((string) ($j->jam_selesai ?? '23:59'), 0, 5);
                $sesiAktif = $sesiAktifMap->get($kodeUpper);
                $inTime = (strcasecmp(trim((string) $j->hari), $hariIni) === 0) && ($jamSekarang >= $mulai && $jamSekarang <= $selesai);

                $j->hari = $this->normalisasiHari($j->hari ?? ""); $j->jam_mulai = $mulai;
                $j->jam_selesai = $selesai;
                $j->sedang_berlangsung = ($sesiAktif !== null) || $inTime;
                $j->id_sesi_aktif = $sesiAktif->id_sesi ?? null;
                return $j;
            });
        }

        $jadwalHariIni = $jadwals->filter(function ($j) use ($hariIni) {
            return strcasecmp(trim((string) $j->hari), $hariIni) === 0;
        })->values();

        $matkuls = Schema::hasTable('mata_kuliahs')
            ? DB::table('mata_kuliahs')
                ->when(Schema::hasColumn('mata_kuliahs', 'semester'), fn($q) => $q->where('semester', $semester))
                ->orderBy('nama_mk')
                ->get()
            : collect();

        $totHadir = 0; $totIzin = 0; $totSakit = 0; $totAlpha = 0; $totPertemuan = 0;

        $statistik = $matkuls->map(function ($mk) use ($nim, $semester, $sesiAktifMap, &$totHadir, &$totIzin, &$totSakit, &$totAlpha, &$totPertemuan) {
            $sesiIds = Schema::hasTable('sesi_presensis')
                ? DB::table('sesi_presensis')->where('kode_mk', $mk->kode_mk)->pluck('id_sesi')
                : collect();

            $hadir = ($nim !== '' && $sesiIds->isNotEmpty() && Schema::hasTable('presensis'))
                ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Hadir')->count() : 0;
            $izin = ($nim !== '' && $sesiIds->isNotEmpty() && Schema::hasTable('presensis'))
                ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Izin')->count() : 0;
            $sakit = ($nim !== '' && $sesiIds->isNotEmpty() && Schema::hasTable('presensis'))
                ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Sakit')->count() : 0;
            $alpha = ($nim !== '' && $sesiIds->isNotEmpty() && Schema::hasTable('presensis'))
                ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Alpha')->count() : 0;

            $total = max($sesiIds->count(), ($hadir + $izin + $sakit + $alpha));
            $persen = $total > 0 ? round(($hadir / $total) * 100) : 100;

            $totHadir += $hadir;
            $totIzin += $izin;
            $totSakit += $sakit;
            $totAlpha += $alpha;
            $totPertemuan += $total;

            return [
                'kode_mk'         => $mk->kode_mk,
                'nama_mk'         => $mk->nama_mk,
                'semester'        => (int) ($mk->semester ?? $semester),
                'hadir'           => $hadir,
                'izin'            => $izin,
                'sakit'           => $sakit,
                'alpha'           => $alpha,
                'total_pertemuan' => $total,
                'persentase'      => $persen,
                'sedang_dimulai'  => $sesiAktifMap->has(strtoupper(trim((string) $mk->kode_mk))),
            ];
        })->values();

        $persenTotal = $totPertemuan > 0 ? round(($totHadir / $totPertemuan) * 100) : 100;

        return response()->json([
            'status'           => true,
            'role'             => 'mahasiswa',
            'nama'             => $namaMhs,
            'nim'              => $nim,
            'prodi'            => $prodi,
            'semester'         => $semester,
            'hari_ini'         => $hariIni,
            'tanggal_lengkap'  => $tanggalLengkap,
            'foto_profil_url'  => $fotoUrl,
            'jadwal_hari_ini'  => $jadwalHariIni,
            'semua_jadwal'     => $jadwals->values(),
            'statistik_total'  => [
                'hadir'           => $totHadir,
                'izin'            => $totIzin,
                'sakit'           => $totSakit,
                'alpha'           => $totAlpha,
                'total_pertemuan' => $totPertemuan,
                'persentase'      => $persenTotal,
            ],
            'statistik_matkul' => $statistik,
        ]);
    }

    // ==================== PENGAJUAN IZIN MAHASISWA ====================
    public function opsiIzinMahasiswa(Request $request)
    {
        [$user, $mhs] = $this->resolveAuthContext($request);
        $nim = trim((string) ($mhs->nim ?? $user->username ?? $request->input('nim', '')));
        $semester = (int) ($mhs->semester ?? 0);

        $opsi = [];
        $seenKeys = [];

        // 1. Semua sesi presensi yang sedang Aktif / dibuka oleh dosen
        if (Schema::hasTable('sesi_presensis') && Schema::hasTable('mata_kuliahs')) {
            $qSesi = DB::table('sesi_presensis as sp')
                ->join('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
                ->whereRaw("LOWER(sp.status) = 'aktif'");

            if ($semester > 0 && Schema::hasColumn('mata_kuliahs', 'semester')) {
                $qSesiSem = (clone $qSesi)->where('mk.semester', $semester)->select('sp.*', 'mk.nama_mk', 'mk.semester')->orderByDesc('sp.id_sesi')->get();
                $sesiRows = $qSesiSem->isNotEmpty()
                    ? $qSesiSem
                    : $qSesi->select('sp.*', 'mk.nama_mk', 'mk.semester')->orderByDesc('sp.id_sesi')->get();
            } else {
                $sesiRows = $qSesi->select('sp.*', 'mk.nama_mk', 'mk.semester')->orderByDesc('sp.id_sesi')->get();
            }

            foreach ($sesiRows as $s) {
                $key = 'sesi_' . $s->id_sesi;
                if (isset($seenKeys[$key])) continue;
                $seenKeys[$key] = true;

                $pert = $s->pertemuan ?? ($s->pertemuan_ke ?? '');
                $pertLabel = ($pert !== '' && $pert !== null) ? " • Pertemuan {$pert}" : '';
                $opsi[] = [
                    'key'       => $key,
                    'tipe'      => 'sesi_aktif',
                    'id_sesi'   => (int) $s->id_sesi,
                    'kode_mk'   => (string) $s->kode_mk,
                    'nama_mk'   => (string) ($s->nama_mk ?? $s->kode_mk),
                    'tanggal'   => (string) ($s->tanggal ?? date('Y-m-d')),
                    'label'     => '[Sesi Dibuka] ' . ($s->nama_mk ?? $s->kode_mk) . $pertLabel,
                ];
            }
        }

        // 2. Daftar mata kuliah semester mahasiswa
        if (Schema::hasTable('mata_kuliahs')) {
            $qMk = DB::table('mata_kuliahs');
            if ($semester > 0 && Schema::hasColumn('mata_kuliahs', 'semester')) {
                $mkSem = (clone $qMk)->where('semester', $semester)->orderBy('nama_mk')->get();
                $mkRows = $mkSem->isNotEmpty() ? $mkSem : DB::table('mata_kuliahs')->orderBy('nama_mk')->get();
            } else {
                $mkRows = $qMk->orderBy('nama_mk')->get();
            }

            foreach ($mkRows as $mk) {
                $key = 'mk_' . $mk->kode_mk;
                if (isset($seenKeys[$key])) continue;
                $seenKeys[$key] = true;

                $opsi[] = [
                    'key'     => $key,
                    'tipe'    => 'mata_kuliah',
                    'id_sesi' => null,
                    'kode_mk' => (string) $mk->kode_mk,
                    'nama_mk' => (string) $mk->nama_mk,
                    'tanggal' => date('Y-m-d'),
                    'label'   => $mk->nama_mk . ' (' . $mk->kode_mk . ')',
                ];
            }
        }

        // 3. Riwayat pengajuan izin mahasiswa
        $riwayat = [];
        if ($nim !== '' && Schema::hasTable('pengajuan_izins')) {
            $pkCol = Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';
            $rows = DB::table('pengajuan_izins as pi')
                ->leftJoin('mata_kuliahs as mk', 'pi.kode_mk', '=', 'mk.kode_mk')
                ->where('pi.nim', $nim)
                ->select('pi.*', DB::raw('COALESCE(mk.nama_mk, pi.kode_mk) as nama_mk'))
                ->orderByDesc("pi.{$pkCol}")
                ->limit(25)
                ->get();

            foreach ($rows as $r) {
                $buktiPath = $r->bukti ?? ($r->file_bukti ?? ($r->lampiran ?? ''));
                $riwayat[] = [
                    'id_izin'    => $r->{$pkCol} ?? 0,
                    'kode_mk'    => $r->kode_mk ?? '',
                    'nama_mk'    => $r->nama_mk ?? ($r->kode_mk ?? 'Mata Kuliah'),
                    'id_sesi'    => $r->id_sesi ?? null,
                    'jenis_izin' => $r->jenis_izin ?? ($r->jenis ?? 'Izin'),
                    'alasan'     => $r->alasan ?? ($r->keterangan ?? ''),
                    'tanggal'    => $r->tanggal ?? ($r->tanggal_izin ?? (!empty($r->created_at) ? date('Y-m-d', strtotime((string) $r->created_at)) : '')),
                    'status'     => $r->status ?? 'Menunggu',
                    'bukti_url'  => $buktiPath !== '' ? url('/storage/' . ltrim((string) $buktiPath, '/')) : '',
                ];
            }
        }

        return response()->json([
            'status'       => true,
            'nim'          => $nim,
            'semester'     => $semester,
            'opsi_matkul'  => $opsi,
            'riwayat_izin' => $riwayat,
        ]);
    }

    public function ajukanIzinMahasiswa(Request $request)
    {
        [$user, $mhs] = $this->resolveAuthContext($request);
        $nim = trim((string) ($mhs->nim ?? $user->username ?? $request->input('nim', '')));

        if ($nim === '') {
            return response()->json(['status' => false, 'message' => 'Identitas NIM mahasiswa tidak ditemukan. Silakan login ulang.'], 422);
        }
        if (!Schema::hasTable('pengajuan_izins')) {
            return response()->json(['status' => false, 'message' => 'Tabel pengajuan_izins belum tersedia di database.'], 500);
        }

        $pilihan   = trim((string) $request->input('pilihan', ''));
        $kodeMk    = trim((string) $request->input('kode_mk', ''));
        $idSesiRaw = trim((string) $request->input('id_sesi', ''));
        $idSesi    = is_numeric($idSesiRaw) ? (int) $idSesiRaw : null;

        if ($pilihan !== '') {
            if (str_starts_with($pilihan, 'sesi_')) {
                $idSesi = (int) substr($pilihan, 5);
                if (Schema::hasTable('sesi_presensis')) {
                    $sesiRow = DB::table('sesi_presensis')->where('id_sesi', $idSesi)->first();
                    if ($sesiRow && $kodeMk === '') {
                        $kodeMk = (string) $sesiRow->kode_mk;
                    }
                }
            } elseif (str_starts_with($pilihan, 'mk_')) {
                $kodeMk = substr($pilihan, 3);
            } elseif ($kodeMk === '') {
                $kodeMk = $pilihan;
            }
        }

        // Jika memilih berdasarkan mata kuliah tetapi ada sesi yang sedang dibuka dosen, otomatis tautkan id_sesi aktif
        if ($idSesi === null && $kodeMk !== '' && Schema::hasTable('sesi_presensis')) {
            $sesiAktif = DB::table('sesi_presensis')
                ->where('kode_mk', $kodeMk)
                ->whereRaw("LOWER(status) = 'aktif'")
                ->orderByDesc('id_sesi')
                ->first();
            if ($sesiAktif) {
                $idSesi = (int) $sesiAktif->id_sesi;
            }
        }

        $jenisIzin = trim((string) $request->input('jenis_izin', 'Izin'));
        if (!in_array($jenisIzin, ['Izin', 'Sakit'], true)) {
            $jenisIzin = 'Izin';
        }
        $alasan  = trim((string) $request->input('alasan', ''));
        $tanggal = trim((string) $request->input('tanggal', date('Y-m-d')));
        if ($tanggal === '') $tanggal = date('Y-m-d');

        if ($kodeMk === '') {
            return response()->json(['status' => false, 'message' => 'Pilih mata kuliah atau sesi kuliah terlebih dahulu.'], 422);
        }
        if ($alasan === '') {
            return response()->json(['status' => false, 'message' => 'Alasan tidak masuk wajib diisi.'], 422);
        }

        // Cek duplikasi pengajuan yang masih Menunggu pada sesi/mata kuliah & tanggal sama
        $dupQ = DB::table('pengajuan_izins')
            ->where('nim', $nim)
            ->where('kode_mk', $kodeMk)
            ->whereRaw("LOWER(status) = 'menunggu'");
        if ($idSesi !== null && Schema::hasColumn('pengajuan_izins', 'id_sesi')) {
            $dupQ->where('id_sesi', $idSesi);
        } elseif (Schema::hasColumn('pengajuan_izins', 'tanggal')) {
            $dupQ->where('tanggal', $tanggal);
        }
        if ($dupQ->exists()) {
            return response()->json([
                'status'  => false,
                'message' => 'Anda sudah mengajukan izin untuk mata kuliah/sesi ini dan sedang menunggu persetujuan dosen.',
            ], 422);
        }

        $buktiPath = null;
        if ($request->hasFile('bukti')) {
            $buktiPath = $request->file('bukti')->store('bukti_izin', 'public');
        }

        $insert = [
            'nim'     => $nim,
            'kode_mk' => $kodeMk,
            'status'  => 'Menunggu',
        ];
        if ($idSesi !== null && Schema::hasColumn('pengajuan_izins', 'id_sesi')) {
            $insert['id_sesi'] = $idSesi;
        }
        if (Schema::hasColumn('pengajuan_izins', 'tanggal')) {
            $insert['tanggal'] = $tanggal;
        } elseif (Schema::hasColumn('pengajuan_izins', 'tanggal_izin')) {
            $insert['tanggal_izin'] = $tanggal;
        }
        if (Schema::hasColumn('pengajuan_izins', 'jenis_izin')) {
            $insert['jenis_izin'] = $jenisIzin;
        } elseif (Schema::hasColumn('pengajuan_izins', 'jenis')) {
            $insert['jenis'] = $jenisIzin;
        }
        if (Schema::hasColumn('pengajuan_izins', 'alasan')) {
            $insert['alasan'] = $alasan;
        } elseif (Schema::hasColumn('pengajuan_izins', 'keterangan')) {
            $insert['keterangan'] = $alasan;
        }
        if ($buktiPath !== null) {
            if (Schema::hasColumn('pengajuan_izins', 'bukti')) {
                $insert['bukti'] = $buktiPath;
            } elseif (Schema::hasColumn('pengajuan_izins', 'file_bukti')) {
                $insert['file_bukti'] = $buktiPath;
            } elseif (Schema::hasColumn('pengajuan_izins', 'lampiran')) {
                $insert['lampiran'] = $buktiPath;
            }
        }
        if (Schema::hasColumn('pengajuan_izins', 'created_at')) {
            $insert['created_at'] = now();
        }
        if (Schema::hasColumn('pengajuan_izins', 'updated_at')) {
            $insert['updated_at'] = now();
        }

        DB::table('pengajuan_izins')->insert($insert);

        return response()->json([
            'status'  => true,
            'message' => 'Pengajuan izin berhasil dikirim ke dosen pengampu.',
        ]);
    }

    // ==================== PERSUTUJUAN IZIN DOSEN ====================
    private function queryIzinDosen(array $kodeDiampu, bool $semuaStatus = true)
    {
        if (!Schema::hasTable('pengajuan_izins')) return collect();
        $pkCol = Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';

        $q = DB::table('pengajuan_izins as pi')
            ->leftJoin('mata_kuliahs as mk', 'pi.kode_mk', '=', 'mk.kode_mk')
            ->leftJoin('mahasiswas as m', 'pi.nim', '=', 'm.nim');

        if (Schema::hasColumn('mahasiswas', 'id_user') && Schema::hasTable('users')) {
            $q->leftJoin('users as um', 'm.id_user', '=', 'um.id');
        }

        if (!empty($kodeDiampu) && Schema::hasColumn('pengajuan_izins', 'kode_mk')) {
            $q->whereIn('pi.kode_mk', $kodeDiampu);
        }
        if (!$semuaStatus) {
            $q->whereRaw("LOWER(pi.status) = 'menunggu'");
        }

        $namaMhsExpr = (Schema::hasColumn('mahasiswas', 'id_user') && Schema::hasTable('users'))
            ? DB::raw('COALESCE(um.name, pi.nim) as nama_mahasiswa')
            : DB::raw('pi.nim as nama_mahasiswa');

        return $q->select(
            "pi.{$pkCol} as id_izin",
            'pi.*',
            $namaMhsExpr,
            DB::raw('COALESCE(mk.nama_mk, pi.kode_mk) as nama_mk')
        )
        ->orderByRaw("CASE WHEN LOWER(pi.status) = 'menunggu' THEN 0 ELSE 1 END")
        ->orderByDesc("pi.{$pkCol}")
        ->limit(50)
        ->get()
        ->map(function ($iz) {
            $buktiPath = $iz->bukti ?? ($iz->file_bukti ?? ($iz->lampiran ?? ''));
            return [
                'id_izin'        => (int) ($iz->id_izin ?? 0),
                'nim'            => (string) ($iz->nim ?? ''),
                'nama_mahasiswa' => (string) ($iz->nama_mahasiswa ?? $iz->nim ?? 'Mahasiswa'),
                'kode_mk'        => (string) ($iz->kode_mk ?? ''),
                'nama_mk'        => (string) ($iz->nama_mk ?? $iz->kode_mk ?? 'Mata Kuliah'),
                'id_sesi'        => $iz->id_sesi ?? null,
                'jenis_izin'     => (string) ($iz->jenis_izin ?? ($iz->jenis ?? 'Izin')),
                'alasan'         => (string) ($iz->alasan ?? ($iz->keterangan ?? '')),
                'tanggal'        => (string) ($iz->tanggal ?? ($iz->tanggal_izin ?? (!empty($iz->created_at) ? date('Y-m-d', strtotime((string) $iz->created_at)) : ''))),
                'status'         => (string) ($iz->status ?? 'Menunggu'),
                'bukti_url'      => $buktiPath !== '' ? url('/storage/' . ltrim((string) $buktiPath, '/')) : '',
            ];
        })->values();
    }

    public function dosenDaftarIzin(Request $request)
    {
        [$user, $mhs, $dosen] = $this->resolveAuthContext($request);
        $nidn = trim((string) ($dosen->nidn ?? $user->username ?? $request->input('nidn', '')));
        $kodeDiampu = $this->kodeMkDosen($nidn);

        $data = $this->queryIzinDosen($kodeDiampu, true);
        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function dosenProsesIzin(Request $request)
    {
        $idIzin     = (int) $request->input('id_izin', 0);
        $statusBaru = trim((string) $request->input('status', 'Disetujui'));
        $catatan    = trim((string) $request->input('catatan_dosen', ''));

        if (!in_array($statusBaru, ['Disetujui', 'Ditolak'], true)) {
            $statusBaru = 'Disetujui';
        }
        if ($idIzin <= 0 || !Schema::hasTable('pengajuan_izins')) {
            return response()->json(['status' => false, 'message' => 'Data pengajuan izin tidak valid.'], 422);
        }

        $pkCol = Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';
        $izinRow = DB::table('pengajuan_izins')->where($pkCol, $idIzin)->first();
        if (!$izinRow) {
            return response()->json(['status' => false, 'message' => 'Data pengajuan izin tidak ditemukan.'], 404);
        }

        $upd = ['status' => $statusBaru];
        if ($catatan !== '' && Schema::hasColumn('pengajuan_izins', 'catatan_dosen')) {
            $upd['catatan_dosen'] = $catatan;
        }
        if (Schema::hasColumn('pengajuan_izins', 'updated_at')) {
            $upd['updated_at'] = now();
        }
        DB::table('pengajuan_izins')->where($pkCol, $idIzin)->update($upd);

        // Jika Disetujui, sinkronkan ke tabel presensis (status Izin / Sakit) pada sesi terkait
        if ($statusBaru === 'Disetujui' && Schema::hasTable('presensis') && !empty($izinRow->nim)) {
            $targetSesiId = $izinRow->id_sesi ?? null;
            if (!$targetSesiId && !empty($izinRow->kode_mk) && Schema::hasTable('sesi_presensis')) {
                $sesiTerkait = DB::table('sesi_presensis')
                    ->where('kode_mk', $izinRow->kode_mk)
                    ->orderByRaw("CASE WHEN LOWER(status) = 'aktif' THEN 0 ELSE 1 END")
                    ->orderByDesc('id_sesi')
                    ->first();
                if ($sesiTerkait) {
                    $targetSesiId = $sesiTerkait->id_sesi;
                }
            }

            if ($targetSesiId) {
                $jenisRaw = strtolower(trim((string) ($izinRow->jenis_izin ?? ($izinRow->jenis ?? 'izin'))));
                $statusPresensi = ($jenisRaw === 'sakit') ? 'Sakit' : 'Izin';

                $existing = DB::table('presensis')
                    ->where('id_sesi', $targetSesiId)
                    ->where('nim', $izinRow->nim)
                    ->first();

                if ($existing) {
                    $pUpd = ['status' => $statusPresensi];
                    if (Schema::hasColumn('presensis', 'updated_at')) $pUpd['updated_at'] = now();
                    DB::table('presensis')
                        ->where('id_sesi', $targetSesiId)
                        ->where('nim', $izinRow->nim)
                        ->update($pUpd);
                } else {
                    $pIns = [
                        'id_sesi' => $targetSesiId,
                        'nim'     => $izinRow->nim,
                        'status'  => $statusPresensi,
                    ];
                    if (Schema::hasColumn('presensis', 'waktu_presensi')) $pIns['waktu_presensi'] = now();
                    if (Schema::hasColumn('presensis', 'created_at')) $pIns['created_at'] = now();
                    if (Schema::hasColumn('presensis', 'updated_at')) $pIns['updated_at'] = now();
                    DB::table('presensis')->insert($pIns);
                }
            }
        }

        return response()->json([
            'status'  => true,
            'message' => $statusBaru === 'Disetujui'
                ? 'Pengajuan izin diterima & kehadiran mahasiswa otomatis tercatat.'
                : 'Pengajuan izin mahasiswa ditolak.',
        ]);
    }

    public function notifikasi(Request $request)
    {
        [$user, $mhs, $dosen, $role] = $this->resolveAuthContext($request);
        $items = [];

        if ($role === 'dosen') {
            $nidn = $dosen->nidn ?? ($user->username ?? '');
            $kodeDiampu = $this->kodeMkDosen($nidn);
            foreach ($this->queryIzinDosen($kodeDiampu, false) as $iz) {
                $items[] = [
                    'tipe'  => 'izin_masuk',
                    'judul' => 'Pengajuan ' . $iz['jenis_izin'] . ' Baru',
                    'pesan' => $iz['nama_mahasiswa'] . ' (' . $iz['nim'] . ') mengajukan izin pada ' . $iz['nama_mk'],
                    'waktu' => $iz['tanggal'],
                    'badge' => 'Menunggu',
                ];
            }
            return response()->json(['status' => true, 'count' => count($items), 'data' => $items]);
        }

        $nim = $mhs->nim ?? ($user->username ?? $request->input('nim', ''));
        $semester = (int) ($mhs->semester ?? 5);

        if (Schema::hasTable('sesi_presensis') && Schema::hasTable('mata_kuliahs')) {
            $sesiDimulai = DB::table('sesi_presensis as sp')
                ->join('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
                ->whereRaw("LOWER(sp.status) = 'aktif'")
                ->when(Schema::hasColumn('mata_kuliahs', 'semester'), fn($q) => $q->where('mk.semester', $semester))
                ->select('sp.*', 'mk.nama_mk')
                ->orderByDesc('sp.id_sesi')
                ->get();

            foreach ($sesiDimulai as $sd) {
                $waktu = !empty($sd->created_at) ? date('H:i', strtotime((string) $sd->created_at)) : date('H:i');
                $items[] = [
                    'tipe'  => 'sesi_dimulai',
                    'judul' => 'Sesi presensi aktif',
                    'pesan' => $sd->nama_mk . ' telah dimulai. Segera lakukan presensi atau ajukan izin jika berhalangan.',
                    'waktu' => $waktu,
                    'badge' => 'Dimulai',
                ];
            }
        }

        if ($nim !== '' && Schema::hasTable('pengajuan_izins')) {
            $pkCol = Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';
            $izins = DB::table('pengajuan_izins as pi')
                ->leftJoin('mata_kuliahs as mk', 'pi.kode_mk', '=', 'mk.kode_mk')
                ->where('pi.nim', $nim)
                ->select('pi.*', 'mk.nama_mk')
                ->orderByDesc("pi.{$pkCol}")
                ->limit(15)
                ->get();

            foreach ($izins as $iz) {
                $st = (string) ($iz->status ?? 'Menunggu');
                $mkLabel = $iz->nama_mk ?? ($iz->kode_mk ?? 'Mata Kuliah');
                $jenis = $iz->jenis_izin ?? ($iz->jenis ?? 'Izin');
                $waktu = !empty($iz->updated_at) ? date('H:i', strtotime((string) $iz->updated_at)) : '';
                $items[] = [
                    'tipe'  => 'izin',
                    'judul' => $st === 'Disetujui'
                        ? 'Pengajuan Izin Disetujui'
                        : ($st === 'Ditolak' ? 'Pengajuan Izin Ditolak' : 'Pengajuan Izin Menunggu'),
                    'pesan' => "Pengajuan {$jenis} pada {$mkLabel} berstatus {$st}.",
                    'waktu' => $waktu,
                    'badge' => $st,
                ];
            }
        }

        return response()->json([
            'status' => true,
            'count'  => count($items),
            'data'   => $items,
        ]);
    }

    public function updateFotoProfil(Request $request)
    {
        $request->validate([
            'foto_profil' => 'required|image|mimes:jpg,jpeg,png,webp|max:3072',
        ]);

        [$user] = $this->resolveAuthContext($request);
        $path = $request->file('foto_profil')->store('foto_profil', 'public');

        if ($user && Schema::hasTable('users') && Schema::hasColumn('users', 'foto_profil')) {
            DB::table('users')->where('id', $user->id)->update(['foto_profil' => $path]);
        }

        return response()->json([
            'status'          => true,
            'message'         => 'Foto profil berhasil diperbarui.',
            'foto_profil_url' => url('/storage/' . ltrim($path, '/')),
        ]);
    }

        public function dosenToggleSesi(Request $request)
    {
        try {
            [$user, $mhs, $dosen] = $this->resolveAuthContext($request);
            $kodeMk    = trim((string) $request->input('kode_mk', ''));
            $aksi      = strtolower(trim((string) $request->input('aksi', 'buka')));
            $metode    = strtoupper(trim((string) $request->input('metode', 'QR')));
            if (!in_array($metode, ['QR', 'PIN', 'GPS'], true)) {
                $metode = 'QR';
            }
            $pertemuan = (int) $request->input('pertemuan', 0);
            $jamTutup  = trim((string) $request->input('jam_tutup', '23:59'));
            if ($jamTutup === '') {
                $jamTutup = '23:59';
            }

            if ($kodeMk === '' || !Schema::hasTable('sesi_presensis')) {
                return response()->json(['status' => false, 'message' => 'Mata kuliah tidak valid.'], 422);
            }

            // Tutup otomatis sesi tanggal lampau yang masih tertinggal aktif
            if (Schema::hasColumn('sesi_presensis', 'tanggal')) {
                DB::table('sesi_presensis')
                    ->whereRaw("LOWER(status) = 'aktif'")
                    ->whereDate('tanggal', '<', date('Y-m-d'))
                    ->update(['status' => 'Selesai', 'updated_at' => now()]);
            }

            if ($aksi === 'tutup') {
                DB::table('sesi_presensis')
                    ->where('kode_mk', $kodeMk)
                    ->whereRaw("LOWER(status) = 'aktif'")
                    ->update(['status' => 'Selesai', 'updated_at' => now()]);

                return response()->json(['status' => true, 'message' => 'Sesi presensi berhasil ditutup.']);
            }

            $sudahAktif = DB::table('sesi_presensis')
                ->where('kode_mk', $kodeMk)
                ->whereRaw("LOWER(status) = 'aktif'")
                ->orderByDesc('id_sesi')
                ->first();

            if ($sudahAktif) {
                $pinExist = $sudahAktif->kode_presensi
                    ?? ($sudahAktif->kode_pin
                    ?? ($sudahAktif->token
                    ?? ($sudahAktif->pin
                    ?? ($sudahAktif->kode_qr ?? ''))));

                return response()->json([
                    'status'        => true,
                    'message'       => 'Sesi presensi sudah aktif hari ini.',
                    'id_sesi'       => $sudahAktif->id_sesi,
                    'kode_mk'       => $kodeMk,
                    'metode'        => $sudahAktif->metode ?? $metode,
                    'pertemuan'     => $sudahAktif->pertemuan ?? 1,
                    'kode_presensi' => $pinExist,
                    'qr_payload'    => 'UCS|' . $sudahAktif->id_sesi . '|' . $pinExist,
                    'jam_tutup'     => $sudahAktif->jam_tutup ?? ($sudahAktif->waktu_selesai ?? '23:59'),
                ]);
            }

            if ($pertemuan <= 0) {
                $lastPert = Schema::hasColumn('sesi_presensis', 'pertemuan')
                    ? (int) DB::table('sesi_presensis')->where('kode_mk', $kodeMk)->max('pertemuan')
                    : DB::table('sesi_presensis')->where('kode_mk', $kodeMk)->count();
                $pertemuan = $lastPert + 1;
            }

            $pinKode   = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
            $nidnVal   = trim((string) ($dosen->nidn ?? ($request->input('nidn') ?? '')));
            $idDosen   = $dosen->id_dosen ?? null;
            if ($nidnVal === '' || $idDosen === null) {
                $jadwalTblLookup = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])
                    ->first(fn($t) => Schema::hasTable($t));
                if ($jadwalTblLookup && Schema::hasColumn($jadwalTblLookup, 'nidn')) {
                    $jRow = DB::table($jadwalTblLookup)->where('kode_mk', $kodeMk)->whereNotNull('nidn')->first();
                    if ($jRow && !empty($jRow->nidn)) {
                        $nidnVal = trim((string) $jRow->nidn);
                    }
                }
                if ($nidnVal === '' && Schema::hasTable('mata_kuliahs') && Schema::hasColumn('mata_kuliahs', 'nidn')) {
                    $mkOwner = DB::table('mata_kuliahs')->where('kode_mk', $kodeMk)->first();
                    if ($mkOwner && !empty($mkOwner->nidn)) {
                        $nidnVal = trim((string) $mkOwner->nidn);
                    }
                }
                if ($nidnVal !== '' && Schema::hasTable('dosens')) {
                    $dRow = DB::table('dosens')->where('nidn', $nidnVal)->first();
                    if ($dRow && isset($dRow->id_dosen)) {
                        $idDosen = $dRow->id_dosen;
                    }
                }
            }
            if ($nidnVal === '') {
                $nidnVal = trim((string) ($user->username ?? ''));
            }
            if ($idDosen === null) {
                $idDosen = $user->id ?? 1;
            }
            $hariMap   = ['Sunday'=>'Minggu','Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu'];
            $hariIni   = $hariMap[date('l')] ?? 'Senin';

            // Baca seluruh metadata kolom sesi_presensis agar semua kolom NOT NULL & tipe waktu/tanggal terisi akurat
            $columns = DB::select(
                "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'sesi_presensis'"
            );

            $insert = [];
            foreach ($columns as $col) {
                $name     = $col->COLUMN_NAME;
                $dataType = strtolower((string) $col->DATA_TYPE);
                $extra    = strtolower((string) $col->EXTRA);
                $nullable = strtoupper((string) $col->IS_NULLABLE) === 'YES';
                $hasDef   = $col->COLUMN_DEFAULT !== null;
                $maxLen   = (int) ($col->CHARACTER_MAXIMUM_LENGTH ?? 255);

                if (str_contains($extra, 'auto_increment')) {
                    continue;
                }

                if ($name === 'kode_mk') {
                    $insert[$name] = $kodeMk;
                } elseif ($name === 'nidn' || $name === 'nip') {
                    if ($nidnVal !== '' || !$nullable) {
                        $insert[$name] = $nidnVal !== '' ? $nidnVal : '0000000000';
                    }
                } elseif ($name === 'id_dosen') {
                    $insert[$name] = (int) $idDosen;
                } elseif ($name === 'status') {
                    $insert[$name] = 'Aktif';
                } elseif ($name === 'tanggal' || $name === 'tgl') {
                    $insert[$name] = date('Y-m-d');
                } elseif ($name === 'hari') {
                    $insert[$name] = $hariIni;
                } elseif ($name === 'pertemuan' || $name === 'pertemuan_ke') {
                    $insert[$name] = $pertemuan;
                } elseif ($name === 'metode') {
                    $insert[$name] = ($maxLen > 0 && strlen($metode) > $maxLen) ? substr($metode, 0, $maxLen) : $metode;
                } elseif (in_array($name, ['kode_presensi', 'kode_pin', 'pin', 'token', 'kode_qr', 'token_qr', 'kode'], true)) {
                    $insert[$name] = $pinKode;
                } elseif (in_array($name, ['jam_mulai', 'waktu_mulai', 'mulai', 'opened_at'], true)) {
                    if (in_array($dataType, ['datetime', 'timestamp'], true)) {
                        $insert[$name] = date('Y-m-d H:i:s');
                    } elseif ($dataType === 'time') {
                        $insert[$name] = date('H:i:s');
                    } else {
                        $insert[$name] = ($maxLen > 0 && $maxLen <= 5) ? date('H:i') : date('H:i:s');
                    }
                } elseif (in_array($name, ['jam_tutup', 'jam_selesai', 'waktu_selesai', 'waktu_tutup', 'selesai', 'expired_at', 'closed_at'], true)) {
                    $jamNorm = strlen($jamTutup) === 5 ? ($jamTutup . ':00') : $jamTutup;
                    if (in_array($dataType, ['datetime', 'timestamp'], true)) {
                        $insert[$name] = date('Y-m-d') . ' ' . $jamNorm;
                    } elseif ($dataType === 'time') {
                        $insert[$name] = $jamNorm;
                    } else {
                        $insert[$name] = ($maxLen > 0 && $maxLen <= 5) ? substr($jamTutup, 0, 5) : $jamTutup;
                    }
                } elseif ($name === 'latitude' || $name === 'lat') {
                    $insert[$name] = $request->filled('latitude') ? (float) $request->input('latitude') : -7.8166;
                } elseif ($name === 'longitude' || $name === 'lng' || $name === 'lon') {
                    $insert[$name] = $request->filled('longitude') ? (float) $request->input('longitude') : 112.0114;
                } elseif ($name === 'radius') {
                    $insert[$name] = (int) $request->input('radius', 100);
                } elseif ($name === 'created_at' || $name === 'updated_at') {
                    $insert[$name] = now();
                } elseif (!$nullable && !$hasDef) {
                    if (in_array($dataType, ['int', 'bigint', 'smallint', 'tinyint', 'mediumint', 'decimal', 'float', 'double'], true)) {
                        $insert[$name] = 0;
                    } elseif ($dataType === 'date') {
                        $insert[$name] = date('Y-m-d');
                    } elseif (in_array($dataType, ['datetime', 'timestamp'], true)) {
                        $insert[$name] = now();
                    } elseif ($dataType === 'time') {
                        $insert[$name] = '23:59:00';
                    } else {
                        $insert[$name] = '-';
                    }
                }
            }

            $idSesi = DB::table('sesi_presensis')->insertGetId($insert);

            return response()->json([
                'status'        => true,
                'message'       => "Sesi {$metode} Pertemuan {$pertemuan} berhasil dibuka.",
                'id_sesi'       => $idSesi,
                'kode_mk'       => $kodeMk,
                'metode'        => $metode,
                'pertemuan'     => $pertemuan,
                'kode_presensi' => $pinKode,
                'qr_payload'    => 'UCS|' . $idSesi . '|' . $pinKode,
                'jam_tutup'     => $jamTutup,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Gagal membuka sesi: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function adminMenuData(Request $request, string $menu)
    {
        switch ($menu) {
            case 'mahasiswa':
                if (!Schema::hasTable('mahasiswas')) return response()->json(['status' => true, 'data' => []]);
                $rows = DB::table('mahasiswas as m')
                    ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
                    ->select('m.*', DB::raw('COALESCE(u.name, m.nim) as nama'), 'u.email')
                    ->orderBy('m.nim')
                    ->get();
                return response()->json(['status' => true, 'data' => $rows]);

            case 'dosen':
                if (!Schema::hasTable('dosens')) return response()->json(['status' => true, 'data' => []]);
                $rows = DB::table('dosens as d')
                    ->leftJoin('users as u', 'd.id_user', '=', 'u.id')
                    ->select('d.*', DB::raw('COALESCE(u.name, d.nidn) as nama'), 'u.email')
                    ->orderBy('d.nidn')
                    ->get();
                return response()->json(['status' => true, 'data' => $rows]);

            case 'matkul':
                if (!Schema::hasTable('mata_kuliahs')) return response()->json(['status' => true, 'data' => []]);
                $rows = DB::table('mata_kuliahs')->orderBy('semester')->orderBy('nama_mk')->get();
                return response()->json(['status' => true, 'data' => $rows]);

            case 'jadwal':
                $tbl = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])->first(fn($t) => Schema::hasTable($t));
                if (!$tbl) return response()->json(['status' => true, 'data' => []]);
                $rows = DB::table($tbl . ' as jp')
                    ->leftJoin('mata_kuliahs as mk', 'jp.kode_mk', '=', 'mk.kode_mk')
                    ->select('jp.*', DB::raw('COALESCE(mk.nama_mk, jp.kode_mk) as nama_mk'))
                    ->orderBy('jp.hari')->orderBy('jp.jam_mulai')
                    ->get();
                return response()->json(['status' => true, 'data' => $rows]);

            case 'sesi':
                if (!Schema::hasTable('sesi_presensis')) return response()->json(['status' => true, 'data' => []]);
                $rows = DB::table('sesi_presensis as sp')
                    ->leftJoin('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
                    ->select('sp.*', DB::raw('COALESCE(mk.nama_mk, sp.kode_mk) as nama_mk'))
                    ->orderByDesc('sp.id_sesi')
                    ->limit(50)
                    ->get();
                return response()->json(['status' => true, 'data' => $rows]);

            case 'rekap':
                if (!Schema::hasTable('presensis')) return response()->json(['status' => true, 'data' => []]);
                $rows = DB::table('presensis as p')
                    ->leftJoin('sesi_presensis as sp', 'p.id_sesi', '=', 'sp.id_sesi')
                    ->leftJoin('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
                    ->leftJoin('mahasiswas as m', 'p.nim', '=', 'm.nim')
                    ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
                    ->select('p.*', DB::raw('COALESCE(u.name, p.nim) as nama_mahasiswa'), DB::raw('COALESCE(mk.nama_mk, sp.kode_mk) as nama_mk'))
                    ->orderByDesc('p.id_sesi')
                    ->limit(60)
                    ->get();
                return response()->json(['status' => true, 'data' => $rows]);

            case 'izin':
                if (!Schema::hasTable('pengajuan_izins')) return response()->json(['status' => true, 'data' => []]);
                $pkCol = Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';
                $rows = DB::table('pengajuan_izins as pi')
                    ->leftJoin('mata_kuliahs as mk', 'pi.kode_mk', '=', 'mk.kode_mk')
                    ->leftJoin('mahasiswas as m', 'pi.nim', '=', 'm.nim')
                    ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
                    ->select("pi.{$pkCol} as id_izin", 'pi.*', DB::raw('COALESCE(u.name, pi.nim) as nama_mahasiswa'), DB::raw('COALESCE(mk.nama_mk, pi.kode_mk) as nama_mk'))
                    ->orderByDesc("pi.{$pkCol}")
                    ->limit(50)
                    ->get();
                return response()->json(['status' => true, 'data' => $rows]);

            case 'users':
                if (!Schema::hasTable('users')) return response()->json(['status' => true, 'data' => []]);
                $rows = DB::table('users')->select('id', 'name', 'username', 'email', 'role')->orderBy('role')->orderBy('name')->get();
                return response()->json(['status' => true, 'data' => $rows]);

            default:
                return response()->json(['status' => false, 'message' => 'Menu tidak dikenali.'], 404);
        }
    }

    public function scanQrPresensi(Request $request)
    {
        try {
            [$user, $mhs, $dosen] = $this->resolveAuthContext($request);
            $rawQr = trim((string) (
                $request->input('qr_data')
                ?? $request->input('kode_qr')
                ?? $request->input('kode_presensi')
                ?? $request->input('token')
                ?? ''
            ));

            if ($rawQr === '') {
                return response()->json([
                    'status'  => false,
                    'message' => 'Data QR Code atau kode presensi kosong.',
                ], 422);
            }

            if (!Schema::hasTable('sesi_presensis') || !Schema::hasTable('presensis')) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Tabel sesi presensi belum tersedia di database.',
                ], 500);
            }

            // Tutup sesi tanggal lampau yang masih aktif
            if (Schema::hasColumn('sesi_presensis', 'tanggal')) {
                DB::table('sesi_presensis')
                    ->whereRaw("LOWER(status) = 'aktif'")
                    ->whereDate('tanggal', '<', date('Y-m-d'))
                    ->update(['status' => 'Selesai', 'updated_at' => now()]);
            }

            // Parsing fleksibel: UCS-PRESENSI|id_sesi|kode_mk|token, JSON, URL, atau token langsung
            $parsedIdSesi = 0;
            $parsedKodeMk = '';
            $parsedToken  = $rawQr;

            if (str_starts_with($rawQr, '{') && str_ends_with($rawQr, '}')) {
                $jsonQr = json_decode($rawQr, true);
                if (is_array($jsonQr)) {
                    $parsedIdSesi = (int) ($jsonQr['id_sesi'] ?? 0);
                    $parsedKodeMk = trim((string) ($jsonQr['kode_mk'] ?? ''));
                    $parsedToken  = trim((string) ($jsonQr['kode_presensi'] ?? ($jsonQr['token'] ?? ($jsonQr['pin'] ?? ''))));
                }
            } elseif (str_contains($rawQr, '://') && str_contains($rawQr, '?')) {
                $qStr = parse_url($rawQr, PHP_URL_QUERY);
                parse_str((string) $qStr, $qArr);
                $parsedIdSesi = (int) ($qArr['id_sesi'] ?? 0);
                $parsedKodeMk = trim((string) ($qArr['kode_mk'] ?? ''));
                $parsedToken  = trim((string) ($qArr['token'] ?? ($qArr['kode'] ?? ($qArr['kode_presensi'] ?? $rawQr))));
            } elseif (str_contains($rawQr, '|')) {
                $parts = array_map('trim', explode('|', $rawQr));
                if (strtoupper($parts[0]) === 'UCS' && count($parts) >= 3) {
                    $parsedIdSesi = (int) $parts[1];
                    $parsedToken  = $parts[2];
                } elseif (strtoupper($parts[0]) === 'UCS-PRESENSI') {
                    $parsedIdSesi = isset($parts[1]) ? (int) $parts[1] : 0;
                    $parsedKodeMk = $parts[2] ?? '';
                    $parsedToken  = $parts[3] ?? '';
                } elseif (count($parts) >= 2) {
                    $parsedIdSesi = (int) $parts[0];
                    $parsedToken  = $parts[count($parts) - 1];
                }
            }

            $tokenCols = array_values(array_filter(
                ['kode_presensi', 'kode_pin', 'pin', 'token', 'kode_qr', 'token_qr', 'kode'],
                fn($c) => Schema::hasColumn('sesi_presensis', $c)
            ));

            $sesi = null;
            if ($parsedIdSesi > 0) {
                $cand = DB::table('sesi_presensis')
                    ->where('id_sesi', $parsedIdSesi)
                    ->whereRaw("LOWER(status) = 'aktif'")
                    ->first();
                if ($cand) {
                    $tokenOk = ($parsedToken === '' || empty($tokenCols));
                    foreach ($tokenCols as $tc) {
                        $dbTok = strtoupper(trim((string) ($cand->$tc ?? '')));
                        if ($dbTok !== '' && $dbTok === strtoupper($parsedToken)) {
                            $tokenOk = true;
                            break;
                        }
                    }
                    if ($tokenOk) {
                        $sesi = $cand;
                    }
                }
            }

            if (!$sesi && $parsedToken !== '' && !empty($tokenCols)) {
                $sesi = DB::table('sesi_presensis')
                    ->whereRaw("LOWER(status) = 'aktif'")
                    ->where(function ($q) use ($tokenCols, $parsedToken) {
                        foreach ($tokenCols as $tc) {
                            $q->orWhereRaw("UPPER(TRIM({$tc})) = ?", [strtoupper($parsedToken)]);
                        }
                    })
                    ->orderByDesc('id_sesi')
                    ->first();
            }

            if (!$sesi && $parsedKodeMk !== '') {
                $sesi = DB::table('sesi_presensis')
                    ->where('kode_mk', $parsedKodeMk)
                    ->whereRaw("LOWER(status) = 'aktif'")
                    ->orderByDesc('id_sesi')
                    ->first();
            }

            if (!$sesi) {
                return response()->json([
                    'status'  => false,
                    'message' => 'QR Code tidak valid atau sesi presensi sudah ditutup.',
                ], 404);
            }

            // Tentukan NIM mahasiswa
            $nim = trim((string) (
                $mhs->nim
                ?? $request->input('nim')
                ?? ($user->username ?? '')
            ));

            if ($nim === '' && Schema::hasTable('mahasiswas')) {
                $firstMhs = DB::table('mahasiswas')->first();
                $nim = $firstMhs->nim ?? '';
            }

            if ($nim === '') {
                return response()->json([
                    'status'  => false,
                    'message' => 'Identitas NIM mahasiswa tidak ditemukan. Silakan login ulang.',
                ], 422);
            }

            $namaMk = $sesi->kode_mk ?? '-';
            if (Schema::hasTable('mata_kuliahs') && !empty($sesi->kode_mk)) {
                $mkRow = DB::table('mata_kuliahs')->where('kode_mk', $sesi->kode_mk)->first();
                if ($mkRow && !empty($mkRow->nama_mk)) {
                    $namaMk = $mkRow->nama_mk;
                }
            }

            $existing = DB::table('presensis')
                ->where('id_sesi', $sesi->id_sesi)
                ->where('nim', $nim)
                ->first();

            if ($existing) {
                return response()->json([
                    'status'  => true,
                    'already' => true,
                    'message' => "Anda sudah tercatat {$existing->status} pada mata kuliah {$namaMk}.",
                    'data'    => [
                        'id_sesi'   => $sesi->id_sesi,
                        'kode_mk'   => $sesi->kode_mk ?? '',
                        'nama_mk'   => $namaMk,
                        'pertemuan' => $sesi->pertemuan ?? 1,
                        'metode'    => $existing->metode ?? 'QR',
                        'status'    => $existing->status ?? 'Hadir',
                    ],
                ]);
            }

            $metodeSesi = strtoupper(trim((string) ($sesi->metode ?? 'QR')));
            if (!in_array($metodeSesi, ['QR', 'PIN', 'GPS'], true)) {
                $metodeSesi = 'QR';
            }

            $cols = DB::select(
                "SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'presensis'"
            );

            $ins = [];
            foreach ($cols as $c) {
                $cn = $c->COLUMN_NAME;
                $dt = strtolower((string) $c->DATA_TYPE);
                $ex = strtolower((string) $c->EXTRA);
                $nu = strtoupper((string) $c->IS_NULLABLE) === 'YES';
                $hd = $c->COLUMN_DEFAULT !== null;

                if (str_contains($ex, 'auto_increment')) continue;

                if ($cn === 'id_sesi') {
                    $ins[$cn] = (int) $sesi->id_sesi;
                } elseif ($cn === 'nim') {
                    $ins[$cn] = $nim;
                } elseif ($cn === 'id_mahasiswa') {
                    $mhsIdVal = $mhs->id_mahasiswa ?? null;
                    if ($mhsIdVal === null && Schema::hasTable('mahasiswas') && Schema::hasColumn('mahasiswas', 'id_mahasiswa')) {
                        $mLookup = DB::table('mahasiswas')->where('nim', $nim)->first();
                        $mhsIdVal = $mLookup->id_mahasiswa ?? 0;
                    }
                    $ins[$cn] = (int) ($mhsIdVal ?? 0);
                } elseif ($cn === 'kode_mk') {
                    $ins[$cn] = (string) ($sesi->kode_mk ?? '-');
                } elseif ($cn === 'nidn') {
                    $ins[$cn] = (string) ($sesi->nidn ?? '-');
                } elseif ($cn === 'status') {
                    $ins[$cn] = 'Hadir';
                } elseif ($cn === 'metode') {
                    $ins[$cn] = $metodeSesi;
                } elseif (in_array($cn, ['waktu_presensi', 'waktu_absen', 'jam_presensi', 'created_at', 'updated_at'], true)) {
                    $ins[$cn] = ($dt === 'time') ? date('H:i:s') : now();
                } elseif ($cn === 'tanggal') {
                    $ins[$cn] = !empty($sesi->tanggal) ? (string) $sesi->tanggal : date('Y-m-d');
                } elseif (!$nu && !$hd) {
                    $ins[$cn] = in_array($dt, ['int', 'bigint', 'smallint', 'tinyint', 'decimal', 'float', 'double'], true) ? 0 : '-';
                }
            }

            DB::table('presensis')->insert($ins);

            return response()->json([
                'status'  => true,
                'message' => "Presensi berhasil! Anda tercatat Hadir pada {$namaMk}.",
                'data'    => [
                    'id_sesi'   => $sesi->id_sesi,
                    'kode_mk'   => $sesi->kode_mk ?? '',
                    'nama_mk'   => $namaMk,
                    'pertemuan' => $sesi->pertemuan ?? 1,
                    'metode'    => $metodeSesi,
                    'status'    => 'Hadir',
                    'waktu'     => date('H:i:s'),
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Gagal memproses QR Code: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function riwayatPresensiUniversal(Request $request)
    {
        [$user, $mhs, $dosen] = $this->resolveAuthContext($request);
        $role = strtolower(trim((string) ($user->role ?? '')));
        if ($dosen !== null || $role === 'dosen' || $role === 'admin') {
            return $this->dosenRiwayatPresensi($request);
        }

        $nim = trim((string) ($mhs->nim ?? ($request->query('nim') ?? ($user->username ?? ''))));
        if ($nim === '' || !Schema::hasTable('presensis')) {
            return response()->json([
                'status'  => true,
                'role'    => 'mahasiswa',
                'riwayat' => [],
                'total'   => 0,
            ]);
        }

        $rows = DB::table('presensis as p')
            ->leftJoin('sesi_presensis as sp', 'p.id_sesi', '=', 'sp.id_sesi')
            ->leftJoin('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
            ->where('p.nim', $nim)
            ->select(
                'p.*',
                'sp.kode_mk',
                'sp.pertemuan',
                'sp.tanggal as tanggal_sesi',
                DB::raw('COALESCE(mk.nama_mk, sp.kode_mk, "-") as nama_mk')
            )
            ->orderByDesc('p.id_sesi')
            ->get();

        return response()->json([
            'status'  => true,
            'role'    => 'mahasiswa',
            'nim'     => $nim,
            'riwayat' => $rows,
            'total'   => $rows->count(),
        ]);
    }

    

    private function deteksiRoleDanEntitas(Request $request): array
    {
        [$user, $mhs, $dosen] = $this->resolveAuthContext($request);
        $reqRole = strtolower(trim((string) ($request->input('role') ?? $request->query('role') ?? '')));
        $userRole = strtolower(trim((string) ($user->role ?? ($user->level ?? ''))));

        // Cocokkan ulang dosen/mahasiswa jika belum tertaut
        if (!$dosen && Schema::hasTable('dosens')) {
            $nidnQ = trim((string) ($request->input('nidn') ?? $request->query('nidn') ?? ''));
            $unameQ = trim((string) ($user->username ?? $request->input('username') ?? $request->query('username') ?? ''));
            $emailQ = trim((string) ($user->email ?? $request->input('email') ?? $request->query('email') ?? ''));
            $dq = DB::table('dosens');
            $hasCond = false;
            if ($nidnQ !== '' && Schema::hasColumn('dosens', 'nidn')) { $dq->orWhere('nidn', $nidnQ); $hasCond = true; }
            if ($unameQ !== '' && Schema::hasColumn('dosens', 'nidn')) { $dq->orWhere('nidn', $unameQ); $hasCond = true; }
            if ($emailQ !== '' && Schema::hasColumn('dosens', 'email')) { $dq->orWhere('email', $emailQ); $hasCond = true; }
            if ($user && isset($user->id) && Schema::hasColumn('dosens', 'id_user')) { $dq->orWhere('id_user', $user->id); $hasCond = true; }
            if ($hasCond) $dosen = $dq->first();
        }

        if (!$mhs && Schema::hasTable('mahasiswas')) {
            $nimQ = trim((string) ($request->input('nim') ?? $request->query('nim') ?? ''));
            $unameQ = trim((string) ($user->username ?? $request->input('username') ?? $request->query('username') ?? ''));
            $emailQ = trim((string) ($user->email ?? $request->input('email') ?? $request->query('email') ?? ''));
            $mq = DB::table('mahasiswas');
            $hasCond = false;
            if ($nimQ !== '' && Schema::hasColumn('mahasiswas', 'nim')) { $mq->orWhere('nim', $nimQ); $hasCond = true; }
            if ($unameQ !== '' && Schema::hasColumn('mahasiswas', 'nim')) { $mq->orWhere('nim', $unameQ); $hasCond = true; }
            if ($emailQ !== '' && Schema::hasColumn('mahasiswas', 'email')) { $mq->orWhere('email', $emailQ); $hasCond = true; }
            if ($user && isset($user->id) && Schema::hasColumn('mahasiswas', 'id_user')) { $mq->orWhere('id_user', $user->id); $hasCond = true; }
            if ($hasCond) $mhs = $mq->first();
        }

        $role = 'mahasiswa';
        if (in_array($userRole, ['admin', 'administrator', 'superadmin'], true) || in_array($reqRole, ['admin', 'administrator'], true)) {
            $role = 'admin';
            $mhs = null;
            $dosen = null;
        } elseif ($userRole === 'dosen' || $reqRole === 'dosen' || ($dosen !== null && $userRole !== 'mahasiswa')) {
            $role = 'dosen';
            $mhs = null;
        } elseif ($userRole === 'mahasiswa' || $mhs !== null) {
            $role = 'mahasiswa';
            $dosen = null;
        }

        return [$user, $mhs, $dosen, $role];
    }

    public function profilDetail(Request $request)
    {
        try {
            [$user, $mhs, $dosen, $role] = $this->deteksiRoleDanEntitas($request);

            $rawFoto = '';
            $targets = $role === 'dosen' ? [$dosen, $user] : ($role === 'admin' ? [$user] : [$mhs, $user]);
            foreach ($targets as $obj) {
                if (!$obj) continue;
                foreach (['foto', 'foto_profil', 'avatar', 'gambar', 'photo'] as $col) {
                    if (!empty($obj->$col)) {
                        $rawFoto = trim((string) $obj->$col);
                        break 2;
                    }
                }
            }

            $fotoUrl = '';
            $fotoBase64 = '';
            if ($rawFoto !== '') {
                if (str_starts_with($rawFoto, 'data:image/')) {
                    $fotoBase64 = $rawFoto;
                } elseif (str_starts_with($rawFoto, 'http://') || str_starts_with($rawFoto, 'https://')) {
                    $fotoUrl = $rawFoto;
                } else {
                    $cleanRel = ltrim($rawFoto, '/');
                    $fotoUrl = url($cleanRel);
                    foreach ([public_path($cleanRel), public_path('storage/' . $cleanRel), storage_path('app/public/' . $cleanRel)] as $fp) {
                        if (is_file($fp) && is_readable($fp)) {
                            $mime = mime_content_type($fp) ?: 'image/jpeg';
                            $bin = file_get_contents($fp);
                            if ($bin !== false) {
                                $fotoBase64 = 'data:' . $mime . ';base64,' . base64_encode($bin);
                            }
                            break;
                        }
                    }
                }
            }

            if ($role === 'admin') {
                $nama = $user->name ?? ($user->username ?? 'Administrator');
            } elseif ($role === 'dosen') {
                $nama = $dosen->nama ?? ($dosen->nama_dosen ?? ($user->name ?? ($user->username ?? 'Dosen')));
            } else {
                $nama = $mhs->nama ?? ($mhs->nama_mahasiswa ?? ($user->name ?? ($user->username ?? 'Mahasiswa')));
            }

            $noHp = '';
            foreach ($targets as $obj) {
                if (!$obj) continue;
                foreach (['no_hp', 'telepon', 'no_telp', 'phone', 'hp'] as $hc) {
                    if (!empty($obj->$hc)) {
                        $noHp = trim((string) $obj->$hc);
                        break 2;
                    }
                }
            }

            return response()->json([
                'status'      => true,
                'role'        => $role,
                'nama'        => $nama,
                'username'    => $user->username ?? '',
                'email'       => $user->email ?? ($dosen->email ?? ($mhs->email ?? '')),
                'no_hp'       => $noHp,
                'nim'         => $role === 'mahasiswa' ? ($mhs->nim ?? '') : '',
                'nidn'        => $role === 'dosen' ? ($dosen->nidn ?? '') : '',
                'prodi'       => $role === 'dosen'
                    ? ($dosen->prodi ?? ($dosen->fakultas ?? 'Teknik Informatika'))
                    : ($role === 'mahasiswa' ? ($mhs->prodi ?? ($mhs->jurusan ?? 'Teknik Informatika')) : 'Administrasi Sistem'),
                'semester'    => $role === 'mahasiswa' ? ($mhs->semester ?? '-') : '',
                'foto'        => $rawFoto,
                'foto_url'    => $fotoBase64 !== '' ? $fotoBase64 : $fotoUrl,
                'foto_base64' => $fotoBase64,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Gagal memuat profil: ' . $e->getMessage(),
            ], 500);
        }
    }

    

    private function attachLatestFotoPayload($payload, Request $request)
    {
        if (!is_array($payload)) {
            return $payload;
        }

        [$user, $mhs, $dosen] = $this->resolveAuthContext($request);
        $rawFoto = '';
        foreach ([$user, $mhs, $dosen] as $obj) {
            if (!$obj) continue;
            foreach (['foto', 'foto_profil', 'avatar', 'gambar', 'photo'] as $col) {
                if (!empty($obj->$col)) {
                    $rawFoto = trim((string) $obj->$col);
                    break 2;
                }
            }
        }

        if ($rawFoto !== '') {
            $fotoResolved = $rawFoto;
            if (!str_starts_with($rawFoto, 'data:image/') && !str_starts_with($rawFoto, 'http://') && !str_starts_with($rawFoto, 'https://')) {
                $cleanRel = ltrim($rawFoto, '/');
                $fotoResolved = str_contains($cleanRel, 'uploads/profil/') ? url('api/ucs-mobile-v2/foto-file/' . basename($cleanRel)) : url($cleanRel);
                foreach ([public_path($cleanRel), public_path('storage/' . $cleanRel), storage_path('app/public/' . $cleanRel)] as $fp) {
                    if (is_file($fp) && is_readable($fp)) {
                        $mime = mime_content_type($fp) ?: 'image/jpeg';
                        $bin = file_get_contents($fp);
                        if ($bin !== false) {
                            $fotoResolved = 'data:' . $mime . ';base64,' . base64_encode($bin);
                        }
                        break;
                    }
                }
            }

            $payload['foto'] = $rawFoto;
            $payload['foto_url'] = $fotoResolved;
            $payload['foto_profil_url'] = $fotoResolved;
            $payload['foto_base64'] = str_starts_with($fotoResolved, 'data:image/') ? $fotoResolved : '';
            if (isset($payload['user']) && is_array($payload['user'])) {
                $payload['user']['foto'] = $fotoResolved;
                $payload['user']['foto_url'] = $fotoResolved;
                $payload['user']['foto_profil_url'] = $fotoResolved;
            }
        }

        return $payload;
    }

    public function uploadFotoProfil(Request $request)
    {
        try {
            [$user, $mhs, $dosen, $role] = method_exists($this, 'deteksiRoleDanEntitas')
                ? $this->deteksiRoleDanEntitas($request)
                : [...$this->resolveAuthContext($request), 'mahasiswa'];

            $binary = null;
            $ext = 'jpg';

            // Terima file dari nama field apa pun: foto_profil, foto, avatar, gambar, photo
            $uploadedFile = null;
            foreach (['foto_profil', 'foto', 'avatar', 'gambar', 'photo'] as $fKey) {
                if ($request->hasFile($fKey) && $request->file($fKey)->isValid()) {
                    $uploadedFile = $request->file($fKey);
                    break;
                }
            }

            if ($uploadedFile !== null) {
                $binary = file_get_contents($uploadedFile->getRealPath());
                $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'jpg');
            } elseif ($request->filled('foto_base64')) {
                $rawB64 = trim((string) $request->input('foto_base64'));
                if (str_contains($rawB64, ',')) {
                    [$meta, $b64Part] = explode(',', $rawB64, 2);
                    if (str_contains($meta, 'png')) $ext = 'png';
                    elseif (str_contains($meta, 'webp')) $ext = 'webp';
                    $rawB64 = $b64Part;
                }
                $binary = base64_decode($rawB64, true);
            }

            if ($binary === false || $binary === null || strlen($binary) < 32) {
                return response()->json([
                    'status'  => false,
                    'message' => 'File gambar tidak terbaca atau kosong.',
                ], 422);
            }

            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $ext = 'jpg';
            }

            $uploadDir = public_path('uploads/profil');
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $storageDir = storage_path('app/public/uploads/profil');
            if (!is_dir($storageDir)) {
                mkdir($storageDir, 0755, true);
            }

            $idTag = $user->id ?? ($dosen->nidn ?? ($mhs->nim ?? 'user'));
            $fileName = 'profil_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $idTag) . '_' . time() . '.' . $ext;
            $fullPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
            file_put_contents($fullPath, $binary);
            file_put_contents($storageDir . DIRECTORY_SEPARATOR . $fileName, $binary);

            $relPath = 'uploads/profil/' . $fileName;
            $fotoUrl = url('api/ucs-mobile-v2/foto-file/' . basename($relPath));
            $mime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
            $fotoBase64 = 'data:' . $mime . ';base64,' . base64_encode($binary);

            $fotoCols = ['foto', 'foto_profil', 'avatar', 'gambar', 'photo'];

            if ((!$user || !isset($user->id)) && Schema::hasTable('users')) {
                $uSearch = DB::table('users');
                $hasUCond = false;
                $emailIn = trim((string) ($request->input('email') ?? ''));
                $unameIn = trim((string) ($request->input('username') ?? ($request->input('nim') ?? ($request->input('nidn') ?? ''))));
                if ($emailIn !== '' && Schema::hasColumn('users', 'email')) { $uSearch->orWhere('email', $emailIn); $hasUCond = true; }
                if ($unameIn !== '' && Schema::hasColumn('users', 'username')) { $uSearch->orWhere('username', $unameIn); $hasUCond = true; }
                if ($hasUCond) { $user = $uSearch->first(); }
            }
            if ($user && isset($user->id) && Schema::hasTable('users')) {
                $uUpd = [];
                foreach ($fotoCols as $fc) {
                    if (Schema::hasColumn('users', $fc)) $uUpd[$fc] = $relPath;
                }
                if (!empty($uUpd)) {
                    if (Schema::hasColumn('users', 'updated_at')) $uUpd['updated_at'] = now();
                    DB::table('users')->where('id', $user->id)->update($uUpd);
                }
            }

            if (Schema::hasTable('mahasiswas')) {
                $mUpd = [];
                foreach ($fotoCols as $fc) {
                    if (Schema::hasColumn('mahasiswas', $fc)) $mUpd[$fc] = $relPath;
                }
                if (!empty($mUpd)) {
                    if (Schema::hasColumn('mahasiswas', 'updated_at')) $mUpd['updated_at'] = now();
                    $mq = DB::table('mahasiswas');
                    if ($mhs && !empty($mhs->nim)) {
                        $mq->where('nim', $mhs->nim)->update($mUpd);
                    } elseif ($user && isset($user->id) && Schema::hasColumn('mahasiswas', 'id_user')) {
                        $mq->where('id_user', $user->id)->update($mUpd);
                    } elseif ($user && !empty($user->username) && Schema::hasColumn('mahasiswas', 'nim')) {
                        $mq->where('nim', $user->username)->update($mUpd);
                    }
                }
            }

            if (Schema::hasTable('dosens')) {
                $dUpd = [];
                foreach ($fotoCols as $fc) {
                    if (Schema::hasColumn('dosens', $fc)) $dUpd[$fc] = $relPath;
                }
                if (!empty($dUpd)) {
                    if (Schema::hasColumn('dosens', 'updated_at')) $dUpd['updated_at'] = now();
                    $dq = DB::table('dosens');
                    if ($dosen && !empty($dosen->nidn)) {
                        $dq->where('nidn', $dosen->nidn)->update($dUpd);
                    } elseif ($user && isset($user->id) && Schema::hasColumn('dosens', 'id_user')) {
                        $dq->where('id_user', $user->id)->update($dUpd);
                    } elseif ($user && !empty($user->username) && Schema::hasColumn('dosens', 'nidn')) {
                        $dq->where('nidn', $user->username)->update($dUpd);
                    }
                }
            }

            return response()->json([
                'status'          => true,
                'role'            => $role,
                'message'         => 'Foto profil berhasil diperbarui & sinkron ke Beranda!',
                'foto'            => $relPath,
                'foto_url'        => $fotoBase64,
                'foto_profil_url' => $fotoBase64,
                'foto_raw_url'    => $fotoUrl,
                'foto_base64'     => $fotoBase64,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Gagal mengunggah foto profil: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function streamFoto($filename)
    {
        $safeName = basename((string) $filename);
        $candidates = [
            public_path('uploads/profil/' . $safeName),
            storage_path('app/public/uploads/profil/' . $safeName),
            public_path('storage/uploads/profil/' . $safeName),
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                $mime = mime_content_type($path) ?: 'image/jpeg';
                return response()->file($path, [
                    'Content-Type'                => $mime,
                    'Access-Control-Allow-Origin' => '*',
                    'Cache-Control'               => 'no-store, no-cache, must-revalidate, max-age=0',
                ]);
            }
        }

        return response()->json(['status' => false, 'message' => 'Foto tidak ditemukan'], 404);
    }
}