<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UcsMobileSyncController extends Controller
{
    private function resolveUser(Request $request)
    {
        $user = $request->user() ?? Auth::user();
        if (!$user && $request->filled('user_id')) {
            $user = DB::table('users')->where('id', $request->input('user_id'))->first();
        }
        if (!$user && $request->filled('username')) {
            $user = DB::table('users')->where('username', $request->input('username'))->first();
        }
        return $user;
    }

    public function beranda(Request $request)
    {
        $user = $this->resolveUser($request);
        $role = strtolower((string) ($user->role ?? 'mahasiswa'));
        $hariMap = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        ];
        $hariIni = $hariMap[date('l')] ?? 'Senin';

        if ($role === 'dosen') {
            $dsn = DB::table('dosens')
                ->where(function ($q) use ($user) {
                    if ($user && Schema::hasColumn('dosens', 'id_user')) $q->orWhere('id_user', $user->id);
                    if ($user && !empty($user->username)) $q->orWhere('nidn', $user->username);
                })->first();
            $nidn = $dsn->nidn ?? ($user->username ?? '');

            $matkuls = DB::table('jadwal_perkuliahans as jp')
                ->join('mata_kuliahs as mk', 'jp.kode_mk', '=', 'mk.kode_mk')
                ->where('jp.nidn', $nidn)
                ->select('mk.kode_mk', 'mk.nama_mk', 'mk.semester', 'jp.hari', 'jp.jam_mulai', 'jp.jam_selesai', 'jp.ruang')
                ->orderBy('mk.semester')
                ->orderBy('mk.nama_mk')
                ->get();

            $statistikMatkul = $matkuls->unique('kode_mk')->map(function ($mk) use ($nidn) {
                $sesiIds = DB::table('sesi_presensis')
                    ->where('kode_mk', $mk->kode_mk)
                    ->where('nidn', $nidn)
                    ->pluck('id_sesi');

                $total = $sesiIds->isNotEmpty() ? DB::table('presensis')->whereIn('id_sesi', $sesiIds)->count() : 0;
                $hadir = $sesiIds->isNotEmpty() ? DB::table('presensis')->whereIn('id_sesi', $sesiIds)->where('status', 'Hadir')->count() : 0;
                $persen = $total > 0 ? round(($hadir / $total) * 100) : 100;

                return [
                    'kode_mk'      => $mk->kode_mk,
                    'nama_mk'      => $mk->nama_mk,
                    'semester'     => (int) $mk->semester,
                    'total_sesi'   => $sesiIds->count(),
                    'hadir'        => $hadir,
                    'total_record' => $total,
                    'persentase'   => $persen,
                ];
            })->values();

            $izinMenunggu = DB::table('pengajuan_izins as pi')
                ->leftJoin('sesi_presensis as sp', 'pi.id_sesi', '=', 'sp.id_sesi')
                ->whereIn(DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'), $matkuls->pluck('kode_mk')->unique())
                ->where('pi.status', 'Menunggu')
                ->count();

            return response()->json([
                'status'           => true,
                'role'             => 'dosen',
                'nama'             => $user->name ?? 'Dosen',
                'identitas'        => $nidn,
                'hari_ini'         => $hariIni,
                'jadwal_hari_ini'  => $matkuls->where('hari', $hariIni)->values(),
                'semua_jadwal'     => $matkuls->values(),
                'statistik_matkul' => $statistikMatkul,
                'notifikasi_count' => $izinMenunggu,
            ]);
        }

        // Default: Mahasiswa
        $mhs = DB::table('mahasiswas')
            ->where(function ($q) use ($user) {
                if ($user && Schema::hasColumn('mahasiswas', 'id_user')) $q->orWhere('id_user', $user->id);
                if ($user && !empty($user->username)) $q->orWhere('nim', $user->username);
            })->first();

        $nim = $mhs->nim ?? ($user->username ?? '');
        $semester = (int) ($mhs->semester ?? 5);

        $matkuls = DB::table('mata_kuliahs')
            ->where('semester', $semester)
            ->orderBy('nama_mk')
            ->get();

        $jadwals = DB::table('jadwal_perkuliahans as jp')
            ->join('mata_kuliahs as mk', 'jp.kode_mk', '=', 'mk.kode_mk')
            ->leftJoin('dosens as d', 'jp.nidn', '=', 'd.nidn')
            ->leftJoin('users as ud', 'd.id_user', '=', 'ud.id')
            ->where('mk.semester', $semester)
            ->select('mk.kode_mk', 'mk.nama_mk', 'mk.semester', 'jp.hari', 'jp.jam_mulai', 'jp.jam_selesai', 'jp.ruang', DB::raw('COALESCE(ud.name, jp.nidn) as nama_dosen'))
            ->get();

        $totHadir = 0; $totIzin = 0; $totSakit = 0; $totAlpha = 0;
        $statistikMatkul = $matkuls->map(function ($mk) use ($nim, &$totHadir, &$totIzin, &$totSakit, &$totAlpha) {
            $sesiIds = DB::table('sesi_presensis')->where('kode_mk', $mk->kode_mk)->pluck('id_sesi');
            $hadir = ($nim !== '' && $sesiIds->isNotEmpty()) ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Hadir')->count() : 0;
            $izin  = ($nim !== '' && $sesiIds->isNotEmpty()) ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Izin')->count() : 0;
            $sakit = ($nim !== '' && $sesiIds->isNotEmpty()) ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Sakit')->count() : 0;
            $alpha = ($nim !== '' && $sesiIds->isNotEmpty()) ? DB::table('presensis')->where('nim', $nim)->whereIn('id_sesi', $sesiIds)->where('status', 'Alpha')->count() : 0;

            $totHadir += $hadir; $totIzin += $izin; $totSakit += $sakit; $totAlpha += $alpha;
            $totalPertemuan = max($sesiIds->count(), ($hadir + $izin + $sakit + $alpha));
            $persen = $totalPertemuan > 0 ? round(($hadir / $totalPertemuan) * 100) : 100;

            return [
                'kode_mk'         => $mk->kode_mk,
                'nama_mk'         => $mk->nama_mk,
                'semester'        => (int) $mk->semester,
                'hadir'           => $hadir,
                'izin'            => $izin,
                'sakit'           => $sakit,
                'alpha'           => $alpha,
                'total_pertemuan' => $totalPertemuan,
                'persentase'      => $persen,
            ];
        })->values();

        $izinUpdateCount = $nim !== '' ? DB::table('pengajuan_izins')->where('nim', $nim)->whereIn('status', ['Disetujui', 'Ditolak'])->count() : 0;

        return response()->json([
            'status'           => true,
            'role'             => 'mahasiswa',
            'nama'             => $user->name ?? 'Mahasiswa',
            'identitas'        => $nim,
            'semester'         => $semester,
            'hari_ini'         => $hariIni,
            'ringkasan'        => ['hadir' => $totHadir, 'izin' => $totIzin, 'sakit' => $totSakit, 'alpha' => $totAlpha],
            'jadwal_hari_ini'  => $jadwals->where('hari', $hariIni)->values(),
            'semua_jadwal'     => $jadwals->values(),
            'statistik_matkul' => $statistikMatkul,
            'notifikasi_count' => $izinUpdateCount,
        ]);
    }

    public function riwayat(Request $request)
    {
        $user = $this->resolveUser($request);
        $role = strtolower((string) ($user->role ?? 'mahasiswa'));
        $semesterFilter = $request->input('semester');
        $kodeMkFilter   = $request->input('kode_mk');

        if ($role === 'dosen') {
            $dsn = DB::table('dosens')
                ->where(function ($q) use ($user) {
                    if ($user && Schema::hasColumn('dosens', 'id_user')) $q->orWhere('id_user', $user->id);
                    if ($user && !empty($user->username)) $q->orWhere('nidn', $user->username);
                })->first();
            $nidn = $dsn->nidn ?? ($user->username ?? '');

            $kodeMksDosen = DB::table('jadwal_perkuliahans')->where('nidn', $nidn)->pluck('kode_mk')->unique()->values();
            $matkuls = DB::table('mata_kuliahs')
                ->whereIn('kode_mk', $kodeMksDosen->isNotEmpty() ? $kodeMksDosen : ['__NONE__'])
                ->orderBy('semester')->orderBy('nama_mk')->get();

            $q = DB::table('presensis as p')
                ->join('sesi_presensis as sp', 'p.id_sesi', '=', 'sp.id_sesi')
                ->join('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
                ->leftJoin('mahasiswas as m', 'p.nim', '=', 'm.nim')
                ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
                ->whereIn('sp.kode_mk', $kodeMksDosen->isNotEmpty() ? $kodeMksDosen : ['__NONE__'])
                ->select('p.*', 'sp.kode_mk', 'sp.pertemuan_ke', 'mk.nama_mk', 'mk.semester', DB::raw('COALESCE(u.name, p.nim) as nama_mahasiswa'));

            if ($semesterFilter !== null && $semesterFilter !== '') $q->where('mk.semester', (int) $semesterFilter);
            if ($kodeMkFilter !== null && $kodeMkFilter !== '') $q->where('sp.kode_mk', $kodeMkFilter);

            return response()->json([
                'status'    => true,
                'semesters' => $matkuls->pluck('semester')->unique()->sort()->values(),
                'matkuls'   => $matkuls,
                'data'      => $q->orderByDesc('p.id')->limit(100)->get(),
            ]);
        }

        $mhs = DB::table('mahasiswas')
            ->where(function ($q) use ($user) {
                if ($user && Schema::hasColumn('mahasiswas', 'id_user')) $q->orWhere('id_user', $user->id);
                if ($user && !empty($user->username)) $q->orWhere('nim', $user->username);
            })->first();
        $nim = $mhs->nim ?? ($user->username ?? '');

        $rows = DB::table('presensis as p')
            ->join('sesi_presensis as sp', 'p.id_sesi', '=', 'sp.id_sesi')
            ->join('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
            ->where('p.nim', $nim)
            ->when($kodeMkFilter, fn($q) => $q->where('sp.kode_mk', $kodeMkFilter))
            ->select('p.*', 'sp.kode_mk', 'sp.pertemuan_ke', 'mk.nama_mk', 'mk.semester')
            ->orderByDesc('p.id')
            ->get();

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function listIzin(Request $request)
    {
        $user = $this->resolveUser($request);
        $role = strtolower((string) ($user->role ?? 'mahasiswa'));
        $pkCol = Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';

        $q = DB::table('pengajuan_izins as pi')
            ->leftJoin('mahasiswas as m', 'pi.nim', '=', 'm.nim')
            ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
            ->leftJoin('sesi_presensis as sp', 'pi.id_sesi', '=', 'sp.id_sesi')
            ->leftJoin('mata_kuliahs as mk', function ($join) {
                $join->on('mk.kode_mk', '=', DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'));
            })
            ->select(
                "pi.{$pkCol} as id",
                'pi.*',
                DB::raw('COALESCE(u.name, pi.nim) as nama_mahasiswa'),
                DB::raw('COALESCE(pi.kode_mk, sp.kode_mk) as kode_mk'),
                'mk.nama_mk',
                DB::raw('COALESCE(pi.semester_mahasiswa, m.semester, mk.semester) as semester')
            );

        if ($role === 'mahasiswa') {
            $mhs = DB::table('mahasiswas')->where('id_user', $user->id ?? 0)->first();
            $nim = $mhs->nim ?? ($user->username ?? '');
            $q->where('pi.nim', $nim);
        } elseif ($role === 'dosen') {
            $dsn = DB::table('dosens')->where('id_user', $user->id ?? 0)->first();
            $nidn = $dsn->nidn ?? ($user->username ?? '');
            $kodeMks = DB::table('jadwal_perkuliahans')->where('nidn', $nidn)->pluck('kode_mk')->unique();
            $q->whereIn(DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'), $kodeMks->isNotEmpty() ? $kodeMks : ['__NONE__']);
        }

        if ($request->filled('semester')) {
            $q->where(DB::raw('COALESCE(pi.semester_mahasiswa, m.semester, mk.semester)'), (int) $request->input('semester'));
        }
        if ($request->filled('kode_mk')) {
            $q->where(DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'), $request->input('kode_mk'));
        }

        $items = $q->orderByDesc("pi.{$pkCol}")->get()->map(function ($row) {
            $row->bukti_url = !empty($row->bukti_foto) ? url('/bukti-izin/' . basename($row->bukti_foto)) : null;
            return $row;
        });

        return response()->json(['status' => true, 'data' => $items]);
    }

    public function ajukanIzin(Request $request)
    {
        $user = $this->resolveUser($request);
        $mhs = DB::table('mahasiswas')->where('id_user', $user->id ?? 0)->first();
        $nim = $mhs->nim ?? ($request->input('nim') ?: ($user->username ?? ''));

        $request->validate([
            'kode_mk'    => 'required|string',
            'jenis_izin' => 'required|in:Sakit,Kesibukan',
            'keterangan' => 'required|string',
            'bukti_foto' => 'nullable|image|max:4096',
        ]);

        $storedPath = null;
        if ($request->hasFile('bukti_foto')) {
            $storedPath = $request->file('bukti_foto')->store('bukti_izin', 'public');
        }

        $sesi = DB::table('sesi_presensis')
            ->where('kode_mk', $request->kode_mk)
            ->orderByDesc('id_sesi')
            ->first();

        $mk = DB::table('mata_kuliahs')->where('kode_mk', $request->kode_mk)->first();

        $data = [
            'nim'                => $nim,
            'id_sesi'            => $sesi->id_sesi ?? null,
            'kode_mk'            => $request->kode_mk,
            'semester_mahasiswa' => $mhs->semester ?? ($mk->semester ?? null),
            'jenis_izin'         => $request->jenis_izin,
            'keterangan'         => $request->keterangan,
            'bukti_foto'         => $storedPath,
            'status'             => 'Menunggu',
        ];
        if (Schema::hasColumn('pengajuan_izins', 'alasan')) $data['alasan'] = '[' . $request->jenis_izin . '] ' . $request->keterangan;
        if (Schema::hasColumn('pengajuan_izins', 'created_at')) { $data['created_at'] = now(); $data['updated_at'] = now(); }

        DB::table('pengajuan_izins')->insert($data);

        return response()->json(['status' => true, 'message' => 'Pengajuan izin berhasil dikirim.']);
    }

    public function verifikasiIzin(Request $request, $id)
    {
        $keputusan = $request->input('status') === 'Ditolak' ? 'Ditolak' : 'Disetujui';
        $pkCol = Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'id_izin' : 'id';
        $izin = DB::table('pengajuan_izins')->where($pkCol, $id)->first();
        if (!$izin) {
            return response()->json(['status' => false, 'message' => 'Data izin tidak ditemukan.'], 404);
        }

        DB::table('pengajuan_izins')->where($pkCol, $id)->update([
            'status'     => $keputusan,
            'updated_at' => now(),
        ]);

        if ($keputusan === 'Disetujui' && !empty($izin->id_sesi)) {
            $stPres = (($izin->jenis_izin ?? '') === 'Sakit') ? 'Sakit' : 'Izin';
            DB::table('presensis')->updateOrInsert(
                ['id_sesi' => $izin->id_sesi, 'nim' => $izin->nim],
                ['status' => $stPres, 'updated_at' => now()]
            );
        }

        return response()->json(['status' => true, 'message' => "Izin berhasil {$keputusan}."]);
    }

    public function notifikasi(Request $request)
    {
        $user = $this->resolveUser($request);
        $role = strtolower((string) ($user->role ?? 'mahasiswa'));
        $notifs = [];

        if ($role === 'dosen') {
            $dsn = DB::table('dosens')->where('id_user', $user->id ?? 0)->first();
            $nidn = $dsn->nidn ?? ($user->username ?? '');
            $kodeMks = DB::table('jadwal_perkuliahans')->where('nidn', $nidn)->pluck('kode_mk')->unique();

            $izins = DB::table('pengajuan_izins as pi')
                ->leftJoin('mahasiswas as m', 'pi.nim', '=', 'm.nim')
                ->leftJoin('users as u', 'm.id_user', '=', 'u.id')
                ->leftJoin('sesi_presensis as sp', 'pi.id_sesi', '=', 'sp.id_sesi')
                ->leftJoin('mata_kuliahs as mk', function ($join) {
                    $join->on('mk.kode_mk', '=', DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'));
                })
                ->whereIn(DB::raw('COALESCE(pi.kode_mk, sp.kode_mk)'), $kodeMks->isNotEmpty() ? $kodeMks : ['__NONE__'])
                ->select('pi.*', DB::raw('COALESCE(u.name, pi.nim) as nama_mahasiswa'), 'mk.nama_mk')
                ->orderByDesc(Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'pi.id_izin' : 'pi.id')
                ->limit(15)
                ->get();

            foreach ($izins as $iz) {
                $notifs[] = [
                    'judul'  => 'Pengajuan Izin ' . ($iz->jenis_izin ?? 'Mahasiswa'),
                    'pesan'  => ($iz->nama_mahasiswa ?? $iz->nim) . ' mengajukan ' . ($iz->jenis_izin ?? 'Izin') . ' pada ' . ($iz->nama_mk ?? $iz->kode_mk) . ' (' . ($iz->status ?? 'Menunggu') . ')',
                    'status' => $iz->status ?? 'Menunggu',
                    'waktu'  => (string) ($iz->created_at ?? 'Baru saja'),
                ];
            }
        } else {
            $mhs = DB::table('mahasiswas')->where('id_user', $user->id ?? 0)->first();
            $nim = $mhs->nim ?? ($user->username ?? '');

            $izins = DB::table('pengajuan_izins as pi')
                ->leftJoin('mata_kuliahs as mk', 'pi.kode_mk', '=', 'mk.kode_mk')
                ->where('pi.nim', $nim)
                ->select('pi.*', 'mk.nama_mk')
                ->orderByDesc(Schema::hasColumn('pengajuan_izins', 'id_izin') ? 'pi.id_izin' : 'pi.id')
                ->limit(10)
                ->get();

            foreach ($izins as $iz) {
                $notifs[] = [
                    'judul'  => 'Status Izin: ' . ($iz->status ?? 'Menunggu'),
                    'pesan'  => 'Pengajuan ' . ($iz->jenis_izin ?? 'Izin') . ' mata kuliah ' . ($iz->nama_mk ?? $iz->kode_mk) . ' berstatus ' . ($iz->status ?? 'Menunggu') . '.',
                    'status' => $iz->status ?? 'Menunggu',
                    'waktu'  => (string) ($iz->updated_at ?? $iz->created_at ?? 'Baru saja'),
                ];
            }

            $sesiAktif = DB::table('sesi_presensis as sp')
                ->join('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
                ->where('sp.status', 'Aktif')
                ->where('mk.semester', (int) ($mhs->semester ?? 5))
                ->select('sp.*', 'mk.nama_mk')
                ->get();

            foreach ($sesiAktif as $sa) {
                $notifs[] = [
                    'judul'  => 'Sesi Presensi Dibuka',
                    'pesan'  => 'Dosen membuka presensi ' . $sa->nama_mk . ' (Pertemuan ' . ($sa->pertemuan_ke ?? '-') . '). Segera lakukan presensi.',
                    'status' => 'Aktif',
                    'waktu'  => 'Sekarang',
                ];
            }
        }

        return response()->json(['status' => true, 'data' => $notifs]);
    }
}