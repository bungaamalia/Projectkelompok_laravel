<?php

namespace App\Http\Controllers;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PresensiController extends Controller
{
    private function hitungJarakMeter(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        return 2 * $earthRadius * asin(min(1, sqrt($a)));
    }

    private function buildRiwayatCollection($baseQuery, string $status, string $matkul, string $keyword)
    {
        return (clone $baseQuery)
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($matkul !== '', function ($q) use ($matkul) {
                $q->whereHas('sesiPresensi.mataKuliah', fn ($mkq) => $mkq->where('nama_mk', $matkul));
            })
            ->when($keyword !== '', function ($q) use ($keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('nim', 'like', "%{$keyword}%")
                        ->orWhereHas('mahasiswa.user', fn ($u) => $u->where('name', 'like', "%{$keyword}%"))
                        ->orWhereHas('sesiPresensi.mataKuliah', fn ($mkq) => $mkq->where('nama_mk', 'like', "%{$keyword}%"));
                });
            })
            ->orderByDesc('id')
            ->get()
            ->map(function ($p) {
                return [
                    'id'      => $p->id,
                    'nim'     => $p->nim,
                    'nama'    => $p->mahasiswa->user->name ?? $p->mahasiswa->nama_lengkap ?? $p->nim,
                    'matkul'  => $p->sesiPresensi->mataKuliah->nama_mk ?? $p->sesiPresensi->kode_mk ?? '-',
                    'tanggal' => $p->sesiPresensi->tanggal ?? $p->created_at?->toDateString() ?? '-',
                    'waktu'   => $p->waktu_hadir ? substr((string) $p->waktu_hadir, 0, 5) : '-',
                    'metode'  => $p->metode ?? 'pin',
                    'status'  => $p->status,
                    'alasan'  => $p->alasan ?? '',
                ];
            })
            ->values();
    }

    public function index(Request $request)
{
        // ucsAutoSyncSesiDosen: Lengkapi nidn/id_dosen pada sesi_presensis yang dibuat dari mobile Flutter
        if (\Illuminate\Support\Facades\Schema::hasTable('sesi_presensis') && \Illuminate\Support\Facades\Schema::hasColumn('sesi_presensis', 'nidn')) {
            $jTblSync = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])->first(fn($t) => \Illuminate\Support\Facades\Schema::hasTable($t));
            if ($jTblSync && \Illuminate\Support\Facades\Schema::hasColumn($jTblSync, 'nidn')) {
                \Illuminate\Support\Facades\DB::statement("UPDATE sesi_presensis sp JOIN {$jTblSync} jp ON sp.kode_mk = jp.kode_mk SET sp.nidn = jp.nidn WHERE (sp.nidn IS NULL OR sp.nidn = '' OR sp.nidn = '0000000000') AND jp.nidn IS NOT NULL AND jp.nidn <> ''");
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('sesi_presensis') && \Illuminate\Support\Facades\Schema::hasColumn('sesi_presensis', 'tanggal')) {
            \Illuminate\Support\Facades\DB::table('sesi_presensis')
                ->whereRaw("LOWER(status) = 'aktif'")
                ->whereDate('tanggal', '<', date('Y-m-d'))
                ->update(['status' => 'Selesai', 'updated_at' => now()]);
        }
        $ucsSemesters = collect();
        $ucsDosenMatkuls = collect();

        $role        = session('user.role', 'Mahasiswa');
        $isAdmin     = $role === 'Admin';
        $isDosen     = $role === 'Dosen';
        $isMahasiswa = $role === 'Mahasiswa';
        $username    = Auth::user()->username ?? session('user.username');

        $keyword    = trim((string) $request->query('keyword', ''));
        $status     = trim((string) $request->query('status', ''));
        $matkul     = trim((string) $request->query('matkul', ''));
        $statuses   = ['Hadir', 'Izin', 'Sakit', 'Alpha'];
        $matkulList = MataKuliah::orderBy('semester')->orderBy('nama_mk')->pluck('nama_mk')->toArray();

        $dosenLogin     = $isDosen ? Dosen::where('nidn', $username)->first() : null;
        $mahasiswaLogin = $isMahasiswa ? Mahasiswa::where('nim', $username)->first() : null;

        $daftarSesiAktif = SesiPresensi::with(['mataKuliah', 'dosen.user'])
            ->where('status', 'Aktif')
            ->when($dosenLogin, fn ($q) => $q->where('nidn', $dosenLogin->nidn))
            ->when($mahasiswaLogin, function ($q) use ($mahasiswaLogin) {
                $q->whereHas('mataKuliah', function ($mk) use ($mahasiswaLogin) {
                    if ($mahasiswaLogin->program_studi) {
                        $mk->where('program_studi', $mahasiswaLogin->program_studi);
                    }
                    if ($mahasiswaLogin->semester) {
                        $mk->where('semester', (int) $mahasiswaLogin->semester);
                    }
                });
            })
            ->orderByDesc('id_sesi')
            ->get();

        $sesiAktif = $daftarSesiAktif->first();
        $token     = $sesiAktif?->token_pin ?? 'BELUM-ADA-SESI';

        $baseQuery = Presensi::with(['mahasiswa.user', 'sesiPresensi.mataKuliah'])
            ->when($mahasiswaLogin, fn ($q) => $q->where('nim', $mahasiswaLogin->nim))
            ->when($dosenLogin, fn ($q) => $q->whereHas('sesiPresensi', fn ($sq) => $sq->where('nidn', $dosenLogin->nidn)));

        $counts = [
            'Hadir' => (clone $baseQuery)->where('status', 'Hadir')->count(),
            'Izin'  => (clone $baseQuery)->where('status', 'Izin')->count(),
            'Sakit' => (clone $baseQuery)->where('status', 'Sakit')->count(),
            'Alpha' => (clone $baseQuery)->where('status', 'Alpha')->count(),
        ];

        $riwayatCollection = $this->buildRiwayatCollection($baseQuery, $status, $matkul, $keyword);
        $riwayatPresensi   = $riwayatCollection->all();

        $total      = count($riwayatPresensi);
        $hadirCount = $riwayatCollection->where('status', 'Hadir')->count();
        $persentase = $total > 0 ? round(($hadirCount / $total) * 100) : 0;

        // Daftar pengajuan surat izin/sakit berbukti dari tabel pengajuan_izins
        $pengajuanIzins = DB::table('pengajuan_izins as pi')
            ->leftJoin('mahasiswas as m', 'pi.nim', '=', 'm.nim')
            ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
            ->leftJoin('sesi_presensis as sp', 'pi.id_sesi', '=', 'sp.id_sesi')
            ->leftJoin('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
            ->when($mahasiswaLogin, fn ($q) => $q->where('pi.nim', $mahasiswaLogin->nim))
            ->when($dosenLogin, fn ($q) => $q->where('sp.nidn', $dosenLogin->nidn))
            ->select(
                'pi.*',
                DB::raw('COALESCE(u.name, pi.nim) as nama_mahasiswa'),
                'mk.nama_mk',
                'sp.pertemuan_ke'
            )
            ->orderByDesc('pi.id_izin')
            ->get();

        
        // [UCS_RIWAYAT_FILTER_START]
        $ucsUser = \Illuminate\Support\Facades\Auth::user();
        if (!$ucsUser && session()->has('user_id')) {
            $ucsUser = \App\Models\User::find(session('user_id'));
        }
        $ucsIsDosen = $ucsUser && strtolower((string) ($ucsUser->role ?? '')) === 'dosen';
        $ucsNidn = isset($nidn) && $nidn ? (string) $nidn : (isset($dosen) && is_object($dosen) && !empty($dosen->nidn) ? (string) $dosen->nidn : null);

        if ($ucsIsDosen && !$ucsNidn) {
            if (\Illuminate\Support\Facades\Schema::hasTable('dosens')) {
                $dsnRow = \Illuminate\Support\Facades\DB::table('dosens')
                    ->where(function ($q) use ($ucsUser) {
                        if (\Illuminate\Support\Facades\Schema::hasColumn('dosens', 'id_user')) {
                            $q->orWhere('id_user', $ucsUser->id);
                        }
                        if (\Illuminate\Support\Facades\Schema::hasColumn('dosens', 'user_id')) {
                            $q->orWhere('user_id', $ucsUser->id);
                        }
                        if (!empty($ucsUser->username)) {
                            $q->orWhere('nidn', $ucsUser->username);
                        }
                        $uName = $ucsUser->name ?? $ucsUser->nama ?? null;
                        if ($uName && \Illuminate\Support\Facades\Schema::hasColumn('dosens', 'nama')) {
                            $q->orWhere('nama', $uName);
                        }
                        if ($uName && \Illuminate\Support\Facades\Schema::hasColumn('dosens', 'nama_dosen')) {
                            $q->orWhere('nama_dosen', $uName);
                        }
                    })->first();
                $ucsNidn = $dsnRow ? (string) $dsnRow->nidn : (string) ($ucsUser->username ?? '');
            } else {
                $ucsNidn = (string) ($ucsUser->username ?? '');
            }
        }

        // Ambil kode_mk khusus yang diampu dosen login (atau semua MK jika Admin)
        $ucsKodeMkDosen = collect();
        if ($ucsIsDosen) {
            $jadwalTbl = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])
                ->first(fn($t) => \Illuminate\Support\Facades\Schema::hasTable($t));
            if ($jadwalTbl && \Illuminate\Support\Facades\Schema::hasColumn($jadwalTbl, 'nidn')) {
                $ucsKodeMkDosen = $ucsKodeMkDosen->merge(
                    \Illuminate\Support\Facades\DB::table($jadwalTbl)
                        ->where('nidn', $ucsNidn ?: '__NONE__')
                        ->pluck('kode_mk')
                );
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('mata_kuliahs') && \Illuminate\Support\Facades\Schema::hasColumn('mata_kuliahs', 'nidn')) {
                $ucsKodeMkDosen = $ucsKodeMkDosen->merge(
                    \Illuminate\Support\Facades\DB::table('mata_kuliahs')
                        ->where('nidn', $ucsNidn ?: '__NONE__')
                        ->pluck('kode_mk')
                );
            }
            $ucsKodeMkDosen = $ucsKodeMkDosen->filter()->map(fn($k) => strtoupper(trim((string) $k)))->unique()->values();
        }

        $ucsDosenMatkuls = \App\Models\MataKuliah::query()
            ->when($ucsIsDosen, fn($q) => $q->whereIn('kode_mk', $ucsKodeMkDosen->isNotEmpty() ? $ucsKodeMkDosen : ['__NONE__']))
            ->orderBy('semester')
            ->orderBy('nama_mk')
            ->get();

        $ucsSemesters = $ucsDosenMatkuls->pluck('semester')->filter()->unique()->sort()->values();

        $reqSemester = request('semester');
        $reqMatkul   = request('matkul') ?? request('kode_mk');

        if ($ucsIsDosen && $reqMatkul) {
            $isOwned = $ucsDosenMatkuls->contains(function ($m) use ($reqMatkul) {
                return strcasecmp(trim((string) $m->nama_mk), trim((string) $reqMatkul)) === 0
                    || strcasecmp(trim((string) $m->kode_mk), trim((string) $reqMatkul)) === 0;
            });
            if (!$isOwned) {
                $reqMatkul = null;
            }
        }

        $ucsFilteredMks = $ucsDosenMatkuls
            ->when($reqSemester !== null && $reqSemester !== '', fn($c) => $c->where('semester', (int) $reqSemester))
            ->when($reqMatkul !== null && $reqMatkul !== '', function ($c) use ($reqMatkul) {
                return $c->filter(function ($m) use ($reqMatkul) {
                    return strcasecmp(trim((string) $m->nama_mk), trim((string) $reqMatkul)) === 0
                        || strcasecmp(trim((string) $m->kode_mk), trim((string) $reqMatkul)) === 0;
                });
            })
            ->values();

        $allowedKodeMks = $ucsFilteredMks->pluck('kode_mk')->map(fn($k) => strtoupper(trim((string) $k)))->all();
        $allowedNamaMks = $ucsFilteredMks->pluck('nama_mk')->map(fn($n) => strtolower(trim((string) $n)))->all();

        $sesiKodeMap = \Illuminate\Support\Facades\Schema::hasTable('sesi_presensis')
            ? \Illuminate\Support\Facades\DB::table('sesi_presensis')->pluck('kode_mk', 'id_sesi')->all()
            : [];

        $ucsMatchRow = function ($row) use ($sesiKodeMap, $allowedKodeMks, $allowedNamaMks) {
            if (!is_object($row) && !is_array($row)) return false;
            $r = is_array($row) ? (object) $row : $row;

            $kode = $r->kode_mk
                ?? ($r->sesi->kode_mk ?? null)
                ?? ($r->sesiPresensi->kode_mk ?? null)
                ?? ($r->jadwal->kode_mk ?? null)
                ?? ($r->mataKuliah->kode_mk ?? null);

            if (!$kode) {
                $sid = $r->id_sesi ?? $r->sesi_id ?? null;
                if ($sid !== null && isset($sesiKodeMap[$sid])) {
                    $kode = $sesiKodeMap[$sid];
                }
            }

            if ($kode && in_array(strtoupper(trim((string) $kode)), $allowedKodeMks, true)) {
                return true;
            }

            $nama = $r->nama_mk
                ?? ($r->matkul ?? null)
                ?? ($r->mata_kuliah ?? null)
                ?? ($r->mataKuliah->nama_mk ?? null)
                ?? ($r->sesi->mataKuliah->nama_mk ?? null);

            if ($nama && in_array(strtolower(trim((string) $nama)), $allowedNamaMks, true)) {
                return true;
            }

            return false;
        };

        $ucsMustFilter = $ucsIsDosen
            || ($reqSemester !== null && $reqSemester !== '')
            || ($reqMatkul !== null && $reqMatkul !== '');

        foreach (get_defined_vars() as $vName => $vVal) {
            if (in_array($vName, ['ucsDosenMatkuls', 'ucsFilteredMks', 'ucsSemesters', 'ucsKodeMkDosen'], true)) continue;

            if ($vVal instanceof \Illuminate\Support\Collection && $vVal->isNotEmpty()) {
                $firstItem = $vVal->first();
                if ($firstItem instanceof \App\Models\MataKuliah) {
                    ${$vName} = $ucsDosenMatkuls
                        ->when($reqSemester !== null && $reqSemester !== '', fn($c) => $c->where('semester', (int) $reqSemester))
                        ->values();
                    continue;
                }
                if (is_string($firstItem) && preg_match('/matkul|mk|kuliah/i', $vName)) {
                    ${$vName} = $ucsDosenMatkuls
                        ->when($reqSemester !== null && $reqSemester !== '', fn($c) => $c->where('semester', (int) $reqSemester))
                        ->pluck('nama_mk')
                        ->unique()
                        ->values();
                    continue;
                }
            }

            if ($ucsMustFilter) {
                if ($vVal instanceof \Illuminate\Pagination\AbstractPaginator) {
                    $col = $vVal->getCollection();
                    if ($col->isNotEmpty() && ($col->first() instanceof \App\Models\Presensi || isset($col->first()->id_sesi) || isset($col->first()->nim))) {
                        $vVal->setCollection($col->filter($ucsMatchRow)->values());
                    }
                } elseif ($vVal instanceof \Illuminate\Support\Collection) {
                    if ($vVal->isNotEmpty() && ($vVal->first() instanceof \App\Models\Presensi || isset($vVal->first()->id_sesi) || isset($vVal->first()->nim))) {
                        ${$vName} = $vVal->filter($ucsMatchRow)->values();
                    }
                }
            }
        }
        // [UCS_RIWAYAT_FILTER_END]

        
        
        // [UCS_IZIN_DATA_START]
        $ucsAuthUser = \Illuminate\Support\Facades\Auth::user();
        if (!$ucsAuthUser && session()->has('user_id')) {
            $ucsAuthUser = \App\Models\User::find(session('user_id'));
        }
        $ucsRole = strtolower((string) ($ucsAuthUser->role ?? ''));

        $ucsPengajuanIzins = collect();
        $ucsIzinSemesters  = collect();
        $ucsIzinMatkuls   = collect();
        $ucsMhsProfile     = null;
        $ucsMhsMatkuls     = collect();
        $ucsMhsRiwayatIzin = collect();

        $izinPkCol = \Illuminate\Support\Facades\Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';

        if ($ucsRole === 'mahasiswa') {
            $ucsMhsProfile = \Illuminate\Support\Facades\DB::table('mahasiswas')
                ->where(function ($q) use ($ucsAuthUser) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('mahasiswas', 'id_user')) {
                        $q->orWhere('id_user', $ucsAuthUser->id);
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn('mahasiswas', 'user_id')) {
                        $q->orWhere('user_id', $ucsAuthUser->id);
                    }
                    if (!empty($ucsAuthUser->username)) {
                        $q->orWhere('nim', $ucsAuthUser->username);
                    }
                })->first();

            $mhsNim = $ucsMhsProfile->nim ?? ($ucsAuthUser->username ?? '');
            $mhsSem = $ucsMhsProfile->semester ?? null;

            $activeSesiByMk = \Illuminate\Support\Facades\Schema::hasTable('sesi_presensis')
                ? \Illuminate\Support\Facades\DB::table('sesi_presensis')
                    ->orderByRaw("CASE WHEN status = 'Aktif' THEN 0 ELSE 1 END")
                    ->orderByDesc('id_sesi')
                    ->get()
                    ->unique('kode_mk')
                    ->keyBy('kode_mk')
                : collect();

            $ucsMhsMatkuls = \App\Models\MataKuliah::query()
                ->when($mhsSem !== null && $mhsSem !== '', fn($q) => $q->where('semester', (int) $mhsSem))
                ->orderBy('semester')
                ->orderBy('nama_mk')
                ->get()
                ->map(function ($mk) use ($activeSesiByMk) {
                    $sesi = $activeSesiByMk->get($mk->kode_mk);
                    $mk->active_id_sesi = $sesi->id_sesi ?? null;
                    $mk->pertemuan_ke   = $sesi->pertemuan_ke ?? null;
                    return $mk;
                });

            if ($mhsNim !== '') {
                $ucsMhsRiwayatIzin = \Illuminate\Support\Facades\DB::table('pengajuan_izins as pi')
                    ->leftJoin('sesi_presensis as sp', 'pi.id_sesi', '=', 'sp.id_sesi')
                    ->leftJoin('mata_kuliahs as mk', function ($join) {
                        $join->on('mk.kode_mk', '=', \Illuminate\Support\Facades\DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'));
                    })
                    ->where('pi.nim', $mhsNim)
                    ->select(
                        "pi.{$izinPkCol} as pk_id",
                        'pi.*',
                        \Illuminate\Support\Facades\DB::raw('COALESCE(pi.kode_mk, sp.kode_mk) as kode_mk'),
                        'mk.nama_mk',
                        \Illuminate\Support\Facades\DB::raw('COALESCE(pi.semester_mahasiswa, mk.semester) as semester_tampil'),
                        'sp.pertemuan_ke'
                    )
                    ->orderByDesc("pi.{$izinPkCol}")
                    ->get();
            }
        } elseif (in_array($ucsRole, ['dosen', 'admin'], true)) {
            $dosenKodeMks = collect();
            if ($ucsRole === 'dosen') {
                $dsnRow = \Illuminate\Support\Facades\DB::table('dosens')
                    ->where(function ($q) use ($ucsAuthUser) {
                        if (\Illuminate\Support\Facades\Schema::hasColumn('dosens', 'id_user')) {
                            $q->orWhere('id_user', $ucsAuthUser->id);
                        }
                        if (\Illuminate\Support\Facades\Schema::hasColumn('dosens', 'user_id')) {
                            $q->orWhere('user_id', $ucsAuthUser->id);
                        }
                        if (!empty($ucsAuthUser->username)) {
                            $q->orWhere('nidn', $ucsAuthUser->username);
                        }
                    })->first();
                $dsnNidn = $dsnRow ? (string) $dsnRow->nidn : (string) ($ucsAuthUser->username ?? '');

                if (\Illuminate\Support\Facades\Schema::hasTable('jadwal_perkuliahans')) {
                    $dosenKodeMks = $dosenKodeMks->merge(
                        \Illuminate\Support\Facades\DB::table('jadwal_perkuliahans')->where('nidn', $dsnNidn)->pluck('kode_mk')
                    );
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('mata_kuliahs', 'nidn')) {
                    $dosenKodeMks = $dosenKodeMks->merge(
                        \Illuminate\Support\Facades\DB::table('mata_kuliahs')->where('nidn', $dsnNidn)->pluck('kode_mk')
                    );
                }
                $dosenKodeMks = $dosenKodeMks->filter()->unique()->values();
            }

            $qIzin = \Illuminate\Support\Facades\DB::table('pengajuan_izins as pi')
                ->leftJoin('mahasiswas as m', 'pi.nim', '=', 'm.nim')
                ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
                ->leftJoin('sesi_presensis as sp', 'pi.id_sesi', '=', 'sp.id_sesi')
                ->leftJoin('mata_kuliahs as mk', function ($join) {
                    $join->on('mk.kode_mk', '=', \Illuminate\Support\Facades\DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'));
                })
                ->select(
                    "pi.{$izinPkCol} as pk_id",
                    'pi.*',
                    \Illuminate\Support\Facades\DB::raw('COALESCE(u.name, pi.nim) as nama_mahasiswa'),
                    \Illuminate\Support\Facades\DB::raw('COALESCE(pi.kode_mk, sp.kode_mk) as kode_mk'),
                    'mk.nama_mk',
                    \Illuminate\Support\Facades\DB::raw('COALESCE(pi.semester_mahasiswa, m.semester, mk.semester) as semester_tampil'),
                    'sp.pertemuan_ke'
                );

            if ($ucsRole === 'dosen') {
                $qIzin->whereIn(\Illuminate\Support\Facades\DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'), $dosenKodeMks->isNotEmpty() ? $dosenKodeMks : ['__NONE__']);
            }

            $ucsPengajuanIzins = $qIzin
                ->orderByRaw("CASE WHEN pi.status = 'Menunggu' THEN 0 ELSE 1 END")
                ->orderBy('semester_tampil')
                ->orderByDesc("pi.{$izinPkCol}")
                ->get();

            $ucsIzinMatkuls = \App\Models\MataKuliah::query()
                ->when($ucsRole === 'dosen', fn($q) => $q->whereIn('kode_mk', $dosenKodeMks->isNotEmpty() ? $dosenKodeMks : ['__NONE__']))
                ->orderBy('semester')
                ->orderBy('nama_mk')
                ->get();

            $ucsIzinSemesters = $ucsPengajuanIzins->pluck('semester_tampil')
                ->merge($ucsIzinMatkuls->pluck('semester'))
                ->filter()
                ->unique()
                ->sort()
                ->values();
        }
        // [UCS_IZIN_DATA_END]

        return view('presensi.index', compact('role',
            'isAdmin',
            'isDosen',
            'isMahasiswa',
            'sesiAktif',
            'daftarSesiAktif',
            'token',
            'statuses',
            'counts',
            'keyword',
            'status',
            'matkul',
            'matkulList',
            'riwayatPresensi',
            'total',
            'persentase',
            'pengajuanIzins', 'ucsSemesters', 'ucsDosenMatkuls', 'ucsPengajuanIzins', 'ucsIzinSemesters', 'ucsIzinMatkuls', 'ucsMhsProfile', 'ucsMhsMatkuls', 'ucsMhsRiwayatIzin'));
    }

    public function exportCsv(Request $request)
    {
        $role        = session('user.role', 'Mahasiswa');
        $isDosen     = $role === 'Dosen';
        $isMahasiswa = $role === 'Mahasiswa';
        $username    = Auth::user()->username ?? session('user.username');

        $keyword = trim((string) $request->query('keyword', ''));
        $status  = trim((string) $request->query('status', ''));
        $matkul  = trim((string) $request->query('matkul', ''));

        $dosenLogin     = $isDosen ? Dosen::where('nidn', $username)->first() : null;
        $mahasiswaLogin = $isMahasiswa ? Mahasiswa::where('nim', $username)->first() : null;

        $baseQuery = Presensi::with(['mahasiswa.user', 'sesiPresensi.mataKuliah'])
            ->when($mahasiswaLogin, fn ($q) => $q->where('nim', $mahasiswaLogin->nim))
            ->when($dosenLogin, fn ($q) => $q->whereHas('sesiPresensi', fn ($sq) => $sq->where('nidn', $dosenLogin->nidn)));

        $rows = $this->buildRiwayatCollection($baseQuery, $status, $matkul, $keyword);

        // Hitung persentase kehadiran per NIM untuk kelayakan UAS (>= 75%)
        $rekapPerNim = [];
        foreach ($rows->groupBy('nim') as $nim => $items) {
            $jmlTotal = $items->count();
            $jmlHadir = $items->where('status', 'Hadir')->count();
            $pct = $jmlTotal > 0 ? round(($jmlHadir / $jmlTotal) * 100) : 0;
            $rekapPerNim[$nim] = [
                'pct'   => $pct,
                ' layak' => $pct >= 75 ? 'LAYAK UAS' : 'TIDAK LAYAK UAS (<75%)',
            ];
        }

        $filename = 'rekap-presensi-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows, $rekapPerNim) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['NIM', 'Nama Mahasiswa', 'Mata Kuliah', 'Tanggal', 'Waktu', 'Metode', 'Status', 'Persentase Hadir', 'Kelayakan UAS', 'Alasan/Catatan']);

            foreach ($rows as $r) {
                $info = $rekapPerNim[$r['nim']] ?? ['pct' => 0, ' layak' => '-'];
                fputcsv($out, [
                    $r['nim'],
                    $r['nama'],
                    $r['matkul'],
                    $r['tanggal'],
                    $r['waktu'],
                    $r['metode'],
                    $r['status'],
                    $info['pct'] . '%',
                    $info[' layak'],
                    $r['alasan'],
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function perbaruiToken()
    {
        if (!in_array(session('user.role'), ['Admin', 'Dosen'])) {
            abort(403, 'Akses ditolak.');
        }

        $username   = Auth::user()->username ?? session('user.username');
        $dosenLogin = session('user.role') === 'Dosen' ? Dosen::where('nidn', $username)->first() : null;

        $sesiAktif = SesiPresensi::where('status', 'Aktif')
            ->when($dosenLogin, fn ($q) => $q->where('nidn', $dosenLogin->nidn))
            ->orderByDesc('id_sesi')
            ->first();

        if (!$sesiAktif) {
            return back()->withErrors(['token' => 'Belum ada sesi presensi aktif. Buka sesi terlebih dahulu di menu Sesi Presensi.']);
        }

        $sesiAktif->update([
            'token_pin' => strtoupper(Str::random(6)),
            'token_qr'  => strtoupper(Str::random(16)),
        ]);

        return back()->with('success', 'Token presensi berhasil diperbarui.');
    }

    public function catat(Request $request)
    {
        // Normalisasi payload QR terstruktur (UCS-PRESENSI|id_sesi|kode_mk|token) pada request web
        foreach (['kode_qr', 'kode_presensi', 'token', 'qr_code', 'kode'] as $qrField) {
            $rawVal = trim((string) $request->input($qrField, ''));
            if ($rawVal !== '' && str_contains($rawVal, '|')) {
                $p = array_map('trim', explode('|', $rawVal));
                if (strtoupper($p[0]) === 'UCS-PRESENSI') {
                    $mergeData = [];
                    if (!empty($p[1]) && is_numeric($p[1])) {
                        $mergeData['id_sesi'] = (int) $p[1];
                    }
                    if (!empty($p[3])) {
                        $mergeData[$qrField] = $p[3];
                        $mergeData['kode_presensi'] = $p[3];
                        $mergeData['token'] = $p[3];
                    }
                    if (!empty($mergeData)) {
                        $request->merge($mergeData);
                    }
                }
            }
        }
        $tokenInput = trim((string) ($request->input('token') ?? $request->input('token_pin')));

        if ($tokenInput === '') {
            return back()->withErrors(['token' => 'Token / PIN presensi wajib diisi.']);
        }

        $sesi = SesiPresensi::with('mataKuliah')
            ->where('status', 'Aktif')
            ->where(function ($q) use ($tokenInput) {
                $q->where('token_pin', strtoupper($tokenInput))
                  ->orWhere('token_qr', $tokenInput);
            })
            ->first();

        if (!$sesi) {
            return back()->withErrors(['token' => 'Token atau PIN tidak valid / sesi sudah ditutup.']);
        }

        $username  = Auth::user()->username ?? session('user.username');
        $mahasiswa = Mahasiswa::where('nim', $username)->first();

        if (!$mahasiswa) {
            return back()->withErrors(['token' => 'Data mahasiswa tidak ditemukan di database.']);
        }

        // Validasi kecocokan semester & prodi mahasiswa dengan mata kuliah sesi
        if ($sesi->mataKuliah) {
            if ($mahasiswa->program_studi && $sesi->mataKuliah->program_studi && $mahasiswa->program_studi !== $sesi->mataKuliah->program_studi) {
                return back()->withErrors(['token' => 'Sesi ini bukan untuk Program Studi Anda (' . $mahasiswa->program_studi . ').']);
            }
            if ($mahasiswa->semester && $sesi->mataKuliah->semester && (int) $mahasiswa->semester !== (int) $sesi->mataKuliah->semester) {
                return back()->withErrors(['token' => 'Sesi ini untuk Semester ' . $sesi->mataKuliah->semester . ', sedangkan Anda terdaftar di Semester ' . $mahasiswa->semester . '.']);
            }
        }

        // Validasi batas waktu tutup sesi
        if ($sesi->tanggal && $sesi->waktu_tutup) {
            $batasTutup = Carbon::parse($sesi->tanggal . ' ' . $sesi->waktu_tutup);
            if (now()->greaterThan($batasTutup)) {
                $sesi->update(['status' => 'Selesai']);
                return back()->withErrors(['token' => 'Waktu presensi untuk sesi ini sudah berakhir (' . substr((string) $sesi->waktu_tutup, 0, 5) . ').']);
            }
        }

        // Validasi radius lokasi jika metode sesi adalah lokasi dan koordinat sesi tersedia
        $metode = strtolower((string) $request->input('metode', $sesi->metode ?? 'pin'));
        if ($sesi->metode === 'lokasi' && $sesi->latitude !== null && $sesi->longitude !== null) {
            $latMhs = $request->input('latitude');
            $lonMhs = $request->input('longitude');
            if ($latMhs === null || $lonMhs === null || $latMhs === '' || $lonMhs === '') {
                return back()->withErrors(['token' => 'Sesi ini mewajibkan koordinat lokasi GPS Anda. Klik "Ambil Koordinat Lokasi Saya" terlebih dahulu.']);
            }
            $jarak  = $this->hitungJarakMeter((float) $sesi->latitude, (float) $sesi->longitude, (float) $latMhs, (float) $lonMhs);
            $radius = (float) ($sesi->radius_meter ?? 100);
            if ($jarak > $radius) {
                return back()->withErrors(['token' => 'Posisi Anda berada ' . round($jarak) . ' meter dari titik kampus (batas maksimal ' . $radius . ' meter).']);
            }
        }

        $sudahAbsen = Presensi::where('id_sesi', $sesi->id_sesi)
            ->where('nim', $mahasiswa->nim)
            ->exists();

        if ($sudahAbsen) {
            return back()->withErrors(['token' => 'Anda sudah memiliki catatan presensi pada sesi ini.']);
        }

        Presensi::create([
            'id_sesi'     => $sesi->id_sesi,
            'nim'         => $mahasiswa->nim,
            'status'      => 'Hadir',
            'waktu_hadir' => now()->format('H:i:s'),
            'metode'      => substr($metode, 0, 10),
            'latitude'    => $request->input('latitude') ?: null,
            'longitude'   => $request->input('longitude') ?: null,
        ]);

        return back()->with('success', 'Presensi berhasil dicatat! Status: Hadir.');
    }

    public function ajukanIzin(Request $request)
    {
        $validated = $request->validate([
            'id_sesi'    => 'required|exists:sesi_presensis,id_sesi',
            'status'     => 'required|in:Izin,Sakit',
            'alasan'     => 'required|string|max:500',
            'file_bukti' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:3072',
        ]);

        $username  = Auth::user()->username ?? session('user.username');
        $mahasiswa = Mahasiswa::where('nim', $username)->first();

        if (!$mahasiswa) {
            return back()->withErrors(['alasan' => 'Data mahasiswa tidak ditemukan di database.']);
        }

        $sesi = SesiPresensi::findOrFail($validated['id_sesi']);
        $filePath = null;

        if ($request->hasFile('file_bukti')) {
            $filePath = $request->file('file_bukti')->store('bukti-izin', 'public');
        }

        DB::transaction(function () use ($request, $validated, $mahasiswa, $sesi, $filePath) {
            DB::table('pengajuan_izins')->insert([
                'nim'        => $mahasiswa->nim,
                'id_sesi'    => $sesi->id_sesi,
                'jenis'      => $validated['status'],
                'tanggal'    => $sesi->tanggal ?? now()->toDateString(),
                'alasan'     => $validated['alasan'],
                'file_bukti' => $filePath,
                'status'     => 'Pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $existing = Presensi::where('id_sesi', $sesi->id_sesi)
                ->where('nim', $mahasiswa->nim)
                ->first();

            if ($existing) {
                $existing->update([
                    'status' => $validated['status'],
                    'alasan' => '[Menunggu Validasi Dosen] ' . $validated['alasan'],
                    'metode' => 'izin',
                ]);
            } else {
                Presensi::create([
                    'id_sesi'     => $sesi->id_sesi,
                    'nim'         => $mahasiswa->nim,
                    'status'      => $validated['status'],
                    'waktu_hadir' => now()->format('H:i:s'),
                    'alasan'      => '[Menunggu Validasi Dosen] ' . $validated['alasan'],
                    'metode'      => 'izin',
                ]);
            }
        });

        return redirect()
            ->route('presensi.index', ['tab' => 'izin'])
            ->with('success', 'Pengajuan ' . $validated['status'] . ' berhasil dikirim dan menunggu verifikasi Dosen.');
    }

    public function verifikasiIzin(Request $request, $idIzin)
    {
        if (!in_array(session('user.role'), ['Admin', 'Dosen'])) {
            abort(403, 'Akses ditolak.');
        }

        $request->validate([
            'keputusan' => 'required|in:Approved,Rejected',
            'catatan'   => 'nullable|string|max:255',
        ]);

        $izin = DB::table('pengajuan_izins')->where('id_izin', $idIzin)->first();
        if (!$izin) {
            return back()->withErrors(['alasan' => 'Data pengajuan izin tidak ditemukan.']);
        }

        $keputusan = $request->keputusan;
        $catatan   = $request->catatan ?: ($keputusan === 'Approved' ? 'Disetujui Dosen' : 'Ditolak Dosen');

        DB::transaction(function () use ($izin, $keputusan, $catatan) {
            DB::table('pengajuan_izins')
                ->where('id_izin', $izin->id_izin)
                ->update([
                    'status'     => $keputusan,
                    'catatan'    => $catatan,
                    'updated_at' => now(),
                ]);

            if ($izin->id_sesi) {
                $statusPresensi = $keputusan === 'Approved' ? $izin->jenis : 'Alpha';
                Presensi::updateOrCreate(
                    ['id_sesi' => $izin->id_sesi, 'nim' => $izin->nim],
                    [
                        'status'      => $statusPresensi,
                        'waktu_hadir' => now()->format('H:i:s'),
                        'alasan'      => $izin->alasan . ' (' . $catatan . ')',
                        'metode'      => 'izin',
                    ]
                );
            }
        });

        return back()->with('success', 'Pengajuan izin/sakit berhasil diperbarui menjadi ' . $keputusan . '.');
    }

    public function updateStatus(Request $request, $id)
    {
        if (!in_array(session('user.role'), ['Admin', 'Dosen'])) {
            abort(403, 'Hanya dosen atau admin yang dapat mengubah status presensi.');
        }

        $validated = $request->validate([
            'status' => 'required|in:Hadir,Izin,Sakit,Alpha',
            'alasan' => 'nullable|string|max:255',
        ]);

        $presensi = Presensi::findOrFail($id);
        $presensi->update([
            'status' => $validated['status'],
            'alasan' => $validated['alasan'] ?? null,
        ]);

        return back()->with('success', 'Status presensi mahasiswa berhasil diperbarui.');
    }

    public function detail($id)
    {
        $p = Presensi::with(['mahasiswa.user', 'sesiPresensi.mataKuliah'])->findOrFail($id);

        $presensi = [
            'nim'     => $p->nim,
            'nama'    => $p->mahasiswa->user->name ?? $p->mahasiswa->nama_lengkap ?? $p->nim,
            'matkul'  => $p->sesiPresensi->mataKuliah->nama_mk ?? $p->sesiPresensi->kode_mk ?? '-',
            'tanggal' => $p->sesiPresensi->tanggal ?? '-',
            'waktu'   => $p->waktu_hadir ? substr((string) $p->waktu_hadir, 0, 5) : '-',
            'metode'  => $p->metode ?? '-',
            'status'  => $p->status,
            'alasan'  => $p->alasan ?? '-',
        ];

        return view('presensi.detail', compact('presensi'));
    }


    

    // [UCS_IZIN_METHODS_START]
    public function ucsAjukanIzin(\Illuminate\Http\Request $request)
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if (!$user && session()->has('user_id')) {
            $user = \App\Models\User::find(session('user_id'));
        }
        if (!$user || strtolower((string) ($user->role ?? '')) !== 'mahasiswa') {
            return back()->with('izin_error', 'Hanya mahasiswa yang dapat mengajukan izin.');
        }

        $isSakit = $request->input('jenis_izin') === 'Sakit';
        $request->validate([
            'kode_mk'    => 'required|string|max:30',
            'jenis_izin' => 'required|in:Sakit,Kesibukan',
            'keterangan' => 'required|string|max:1000',
            'bukti_foto' => ($isSakit ? 'required' : 'nullable') . '|image|mimes:jpg,jpeg,png,webp|max:3072',
        ], [
            'bukti_foto.required' => 'Foto bukti izin sakit wajib diunggah.',
            'bukti_foto.image'    => 'File bukti harus berupa gambar (JPG, PNG, atau WEBP).',
        ]);

        $mhs = \Illuminate\Support\Facades\DB::table('mahasiswas')
            ->where(function ($q) use ($user) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('mahasiswas', 'id_user')) {
                    $q->orWhere('id_user', $user->id);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('mahasiswas', 'user_id')) {
                    $q->orWhere('user_id', $user->id);
                }
                if (!empty($user->username)) {
                    $q->orWhere('nim', $user->username);
                }
            })->first();

        $nim = $mhs->nim ?? ($user->username ?? null);
        if (!$nim) {
            return back()->with('izin_error', 'Data NIM mahasiswa tidak ditemukan.');
        }

        $idSesi = $request->input('id_sesi');
        if (empty($idSesi) && \Illuminate\Support\Facades\Schema::hasTable('sesi_presensis')) {
            $sesiRow = \Illuminate\Support\Facades\DB::table('sesi_presensis')
                ->where('kode_mk', $request->kode_mk)
                ->orderByRaw("CASE WHEN status = 'Aktif' THEN 0 ELSE 1 END")
                ->orderByDesc('id_sesi')
                ->first();
            $idSesi = $sesiRow->id_sesi ?? null;
        }

        $storedPath = null;
        if ($request->hasFile('bukti_foto')) {
            $storedPath = $request->file('bukti_foto')->store('bukti_izin', 'public');
        }

        $mkRow = \Illuminate\Support\Facades\DB::table('mata_kuliahs')->where('kode_mk', $request->kode_mk)->first();
        $semesterMhs = $mhs->semester ?? ($mkRow->semester ?? null);

        $insertData = [
            'nim'                => $nim,
            'id_sesi'            => $idSesi ?: null,
            'kode_mk'            => $request->kode_mk,
            'semester_mahasiswa' => $semesterMhs,
            'jenis_izin'         => $request->jenis_izin,
            'keterangan'         => $request->keterangan,
            'bukti_foto'         => $storedPath,
            'status'             => 'Menunggu',
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('pengajuan_izins', 'alasan')) {
            $insertData['alasan'] = '[' . $request->jenis_izin . '] ' . $request->keterangan;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('pengajuan_izins', 'bukti') && $storedPath) {
            $insertData['bukti'] = $storedPath;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('pengajuan_izins', 'created_at')) {
            $insertData['created_at'] = now();
            $insertData['updated_at'] = now();
        }

        \Illuminate\Support\Facades\DB::table('pengajuan_izins')->insert($insertData);

        return back()->with('izin_success', 'Pengajuan izin berhasil dikirim dan menunggu verifikasi dosen.');
    }

    public function ucsTerimaIzin($id)
    {
        return $this->ucsProsesVerifikasiIzin($id, 'Disetujui');
    }

    public function ucsTolakIzin($id)
    {
        return $this->ucsProsesVerifikasiIzin($id, 'Ditolak');
    }

    private function ucsProsesVerifikasiIzin($id, string $keputusan)
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if (!$user && session()->has('user_id')) {
            $user = \App\Models\User::find(session('user_id'));
        }
        $role = strtolower((string) ($user->role ?? ''));
        if (!in_array($role, ['dosen', 'admin'], true)) {
            return back()->with('izin_error', 'Anda tidak memiliki akses memverifikasi izin.');
        }

        $pkCol = \Illuminate\Support\Facades\Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';
        $izin = \Illuminate\Support\Facades\DB::table('pengajuan_izins')->where($pkCol, $id)->first();
        if (!$izin) {
            return back()->with('izin_error', 'Data pengajuan izin tidak ditemukan.');
        }

        $updateData = ['status' => $keputusan];
        if (\Illuminate\Support\Facades\Schema::hasColumn('pengajuan_izins', 'updated_at')) {
            $updateData['updated_at'] = now();
        }
        \Illuminate\Support\Facades\DB::table('pengajuan_izins')->where($pkCol, $id)->update($updateData);

        if ($keputusan === 'Disetujui' && !empty($izin->id_sesi) && \Illuminate\Support\Facades\Schema::hasTable('presensis')) {
            $statusPresensi = (($izin->jenis_izin ?? '') === 'Sakit') ? 'Sakit' : 'Izin';
            $presData = ['status' => $statusPresensi];

            if (\Illuminate\Support\Facades\Schema::hasColumn('presensis', 'alasan')) {
                $presData['alasan'] = '[' . ($izin->jenis_izin ?? 'Izin') . '] ' . ($izin->keterangan ?? '');
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('presensis', 'metode')) {
                $presData['metode'] = 'Izin Online';
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('presensis', 'waktu_presensi')) {
                $presData['waktu_presensi'] = now();
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('presensis', 'updated_at')) {
                $presData['updated_at'] = now();
            }

            $existing = \Illuminate\Support\Facades\DB::table('presensis')
                ->where('id_sesi', $izin->id_sesi)
                ->where('nim', $izin->nim)
                ->first();

            if ($existing) {
                \Illuminate\Support\Facades\DB::table('presensis')
                    ->where('id_sesi', $izin->id_sesi)
                    ->where('nim', $izin->nim)
                    ->update($presData);
            } else {
                $presData['id_sesi'] = $izin->id_sesi;
                $presData['nim']     = $izin->nim;
                if (\Illuminate\Support\Facades\Schema::hasColumn('presensis', 'created_at')) {
                    $presData['created_at'] = now();
                }
                \Illuminate\Support\Facades\DB::table('presensis')->insert($presData);
            }
        }

        $msg = $keputusan === 'Disetujui'
            ? 'Pengajuan izin telah diterima dan status kehadiran mahasiswa diperbarui.'
            : 'Pengajuan izin mahasiswa telah ditolak.';
        return back()->with('izin_success', $msg);
    }
    // [UCS_IZIN_METHODS_END]
}
