<?php

namespace App\Http\Controllers;

use App\Models\Dosen;
use App\Models\JadwalPerkuliahan;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class JadwalController extends Controller
{
    public function index(Request $request)
    {
        // ucsAutoSyncSesiDosen: Lengkapi nidn/id_dosen pada sesi_presensis yang dibuat dari mobile Flutter
        if (\Illuminate\Support\Facades\Schema::hasTable('sesi_presensis') && \Illuminate\Support\Facades\Schema::hasColumn('sesi_presensis', 'nidn')) {
            $jTblSync = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])->first(fn($t) => \Illuminate\Support\Facades\Schema::hasTable($t));
            if ($jTblSync && \Illuminate\Support\Facades\Schema::hasColumn($jTblSync, 'nidn')) {
                \Illuminate\Support\Facades\DB::statement("UPDATE sesi_presensis sp JOIN {$jTblSync} jp ON sp.kode_mk = jp.kode_mk SET sp.nidn = jp.nidn WHERE (sp.nidn IS NULL OR sp.nidn = '' OR sp.nidn = '0000000000') AND jp.nidn IS NOT NULL AND jp.nidn <> ''");
            }
        }
        $role        = session('user.role', 'Mahasiswa');
        $isAdmin     = $role === 'Admin';
        $isDosen     = $role === 'Dosen';
        $isMahasiswa = $role === 'Mahasiswa';
        $username    = Auth::user()->username ?? session('user.username');

        $daftarHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $hariList   = $daftarHari;

        $filterHari = $request->query('hari') ?? $request->query('filter_hari');
        if (!$filterHari || !in_array($filterHari, $daftarHari, true)) {
            $mapHari = [
                1 => 'Senin',
                2 => 'Selasa',
                3 => 'Rabu',
                4 => 'Kamis',
                5 => 'Jumat',
                6 => 'Sabtu',
                0 => 'Senin',
            ];
            $filterHari = $mapHari[(int) now()->dayOfWeek] ?? 'Senin';
        }

        $hariAktif = $filterHari;

        $dosenLogin     = $isDosen ? Dosen::where('nidn', $username)->first() : null;
        $mahasiswaLogin = $isMahasiswa ? Mahasiswa::where('nim', $username)->first() : null;

        // Hitung ringkasan kehadiran sesuai peran pengguna
        $presensiQuery = Presensi::query()
            ->when($mahasiswaLogin, fn ($q) => $q->where('nim', $mahasiswaLogin->nim))
            ->when($dosenLogin, fn ($q) => $q->whereHas('sesiPresensi', fn ($sq) => $sq->where('nidn', $dosenLogin->nidn)));

        $hadir     = (clone $presensiQuery)->where('status', 'Hadir')->count();
        $izinSakit = (clone $presensiQuery)->whereIn('status', ['Izin', 'Sakit'])->count();
        $alpha     = (clone $presensiQuery)->where('status', 'Alpha')->count();
        $totalPres = $hadir + $izinSakit + $alpha;
        $persenNum = $totalPres > 0 ? round(($hadir / $totalPres) * 100) : 0;

        $ringkasan = [
            'hadir'      => $hadir,
            'izin_sakit' => $izinSakit,
            'alpha'      => $alpha,
            'persentase' => $persenNum . '%',
            'keterangan' => $totalPres === 0
                ? 'Belum ada riwayat presensi'
                : ($persenNum >= 75 ? 'Layak UAS (>= 75%)' : 'Perlu Perhatian (< 75%)'),
        ];

        // Ambil jadwal sesuai hari, semester & prodi mahasiswa, atau dosen pengampu
        $jadwals = JadwalPerkuliahan::with(['mataKuliah', 'dosen.user'])
            ->where('hari', $filterHari)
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
            ->orderBy('jam_mulai')
            ->get();

        $sesiAktifMap = SesiPresensi::where('status', 'Aktif')
            ->whereDate('tanggal', '>=', now()->subDay()->toDateString())
            ->orderByDesc('id_sesi')
            ->get()
            ->groupBy('kode_mk')
            ->map(fn ($items) => $items->first());

        $presensiMahasiswa = collect();
        if ($mahasiswaLogin) {
            $presensiMahasiswa = Presensi::with('sesiPresensi')
                ->where('nim', $mahasiswaLogin->nim)
                ->get()
                ->keyBy(fn ($p) => $p->sesiPresensi->kode_mk ?? '');
        }

        // Bentuk setiap item sebagai object agar cocok dengan $item->... di Blade
        $jadwal = $jadwals->map(function ($item) use ($sesiAktifMap, $presensiMahasiswa) {
            $kodeMk    = $item->kode_mk;
            $sesiAktif = $sesiAktifMap->get($kodeMk);
            $catatan   = $presensiMahasiswa->get($kodeMk);

            $statusPresensi = 'Belum Dimulai';
            if ($catatan) {
                $statusPresensi = 'Sudah Absen';
            } elseif ($sesiAktif) {
                $statusPresensi = 'Sesi Aktif';
            }

            return (object) [
                'id'              => $item->id_jadwal,
                'id_jadwal'       => $item->id_jadwal,
                'kode_mk'         => $kodeMk,
                'nama_mk'         => $item->mataKuliah->nama_mk ?? $kodeMk,
                'sks'             => $item->mataKuliah->sks ?? 3,
                'semester'        => $item->mataKuliah->semester ?? 1,
                'nama_dosen'      => $item->dosen->user->name ?? $item->nidn,
                'dosen'           => $item->dosen->user->name ?? $item->nidn,
                'nidn'            => $item->nidn,
                'hari'            => $item->hari,
                'jam_mulai'       => substr((string) $item->jam_mulai, 0, 5),
                'jam_selesai'     => substr((string) $item->jam_selesai, 0, 5),
                'ruangan'         => $item->ruangan,
                'status_presensi' => $statusPresensi,
                'sesi_dibuka'     => (bool) $sesiAktif,
                'sudah_absen'     => (bool) $catatan,
                'status_absen'    => $catatan->status ?? null,
            ];
        });

        $mataKuliahs = MataKuliah::orderBy('semester')->orderBy('nama_mk')->get();
        $dosens      = Dosen::with('user')->orderBy('nidn')->get();

        return view('jadwal.index', compact(
            'role',
            'isAdmin',
            'isDosen',
            'isMahasiswa',
            'daftarHari',
            'hariList',
            'filterHari',
            'hariAktif',
            'ringkasan',
            'jadwal',
            'jadwals',
            'mataKuliahs',
            'dosens',
            'mahasiswaLogin'
        ));
    }

    public function create()
    {
        if (session('user.role') !== 'Admin') {
            abort(403, 'Hanya Admin yang dapat menambahkan jadwal kuliah.');
        }

        $mataKuliahs = MataKuliah::orderBy('semester')->orderBy('nama_mk')->get();
        $mataKuliah  = $mataKuliahs;
        $dosens      = Dosen::with('user')->orderBy('nidn')->get();
        $dosen       = $dosens;
        $daftarHari  = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $hariList    = $daftarHari;

        return view('jadwal.create', compact('mataKuliahs', 'mataKuliah', 'dosens', 'dosen', 'daftarHari', 'hariList'));
    }

    public function store(Request $request)
    {
        $cekHari = $request->input('hari');
        $cekMulai = $request->input('jam_mulai');
        $cekSelesai = $request->input('jam_selesai');
        $cekRuang = $request->input('ruangan') ?? $request->input('ruangan') ?? $request->input('kelas');
        $cekDosen = $request->input('nidn') ?? $request->input('nidn') ?? $request->input('dosen_id');

        if ($cekHari && $cekMulai && $cekSelesai) {
            if ($cekRuang) {
                $bentrokRuang = \App\Models\JadwalPerkuliahan::where('hari', $cekHari)
                    ->where('ruangan', $cekRuang)
                    ->where('jam_mulai', '<', $cekSelesai)
                    ->where('jam_selesai', '>', $cekMulai)
                    ->exists();
                if ($bentrokRuang) {
                    return back()->withInput()->with('error', "Jadwal bentrok: Ruangan $cekRuang sudah digunakan pada hari $cekHari jam tersebut.");
                }
            }
            if ($cekDosen) {
                $bentrokDosen = \App\Models\JadwalPerkuliahan::where('hari', $cekHari)
                    ->where('nidn', $cekDosen)
                    ->where('jam_mulai', '<', $cekSelesai)
                    ->where('jam_selesai', '>', $cekMulai)
                    ->exists();
                if ($bentrokDosen) {
                    return back()->withInput()->with('error', "Jadwal bentrok: Dosen pengampu sudah memiliki jadwal mengajar pada hari $cekHari jam tersebut.");
                }
            }
        }
        if (session('user.role') !== 'Admin') {
            abort(403, 'Hanya Admin yang dapat menambahkan jadwal kuliah.');
        }

        $validated = $request->validate([
            'kode_mk'     => 'required|exists:mata_kuliahs,kode_mk',
            'nidn'        => 'required|exists:dosens,nidn',
            'hari'        => 'required|in:Senin,Selasa,Rabu,Kamis,Jumat,Sabtu',
            'jam_mulai'   => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'ruangan'     => 'required|string|max:50',
        ]);

        JadwalPerkuliahan::create([
            'kode_mk'     => $validated['kode_mk'],
            'nidn'        => $validated['nidn'],
            'hari'        => $validated['hari'],
            'jam_mulai'   => $validated['jam_mulai'] . ':00',
            'jam_selesai' => $validated['jam_selesai'] . ':00',
            'ruangan'     => $validated['ruangan'],
        ]);

        return redirect()
            ->route('jadwal.index', ['hari' => $validated['hari']])
            ->with('success', 'Jadwal perkuliahan berhasil ditambahkan.');
    }

    public function edit($id)
    {
        if (session('user.role') !== 'Admin') {
            abort(403, 'Hanya Admin yang dapat mengubah jadwal kuliah.');
        }

        $jadwal      = JadwalPerkuliahan::findOrFail($id);
        $item        = $jadwal;
        $mataKuliahs = MataKuliah::orderBy('semester')->orderBy('nama_mk')->get();
        $mataKuliah  = $mataKuliahs;
        $dosens      = Dosen::with('user')->orderBy('nidn')->get();
        $dosen       = $dosens;
        $daftarHari  = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $hariList    = $daftarHari;

        return view('jadwal.edit', compact('jadwal', 'item', 'mataKuliahs', 'mataKuliah', 'dosens', 'dosen', 'daftarHari', 'hariList'));
    }

    public function update(Request $request, $id)
    {
        if (session('user.role') !== 'Admin') {
            abort(403, 'Hanya Admin yang dapat mengubah jadwal kuliah.');
        }

        $jadwalItem = JadwalPerkuliahan::findOrFail($id);

        $validated = $request->validate([
            'kode_mk'     => 'required|exists:mata_kuliahs,kode_mk',
            'nidn'        => 'required|exists:dosens,nidn',
            'hari'        => 'required|in:Senin,Selasa,Rabu,Kamis,Jumat,Sabtu',
            'jam_mulai'   => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'ruangan'     => 'required|string|max:50',
        ]);

        $jadwalItem->update([
            'kode_mk'     => $validated['kode_mk'],
            'nidn'        => $validated['nidn'],
            'hari'        => $validated['hari'],
            'jam_mulai'   => $validated['jam_mulai'] . ':00',
            'jam_selesai' => $validated['jam_selesai'] . ':00',
            'ruangan'     => $validated['ruangan'],
        ]);

        return redirect()
            ->route('jadwal.index', ['hari' => $validated['hari']])
            ->with('success', 'Jadwal perkuliahan berhasil diperbarui.');
    }

    public function destroy($id)
    {
        if (session('user.role') !== 'Admin') {
            abort(403, 'Hanya Admin yang dapat menghapus jadwal kuliah.');
        }

        $jadwalItem = JadwalPerkuliahan::findOrFail($id);
        $hari = $jadwalItem->hari;
        $jadwalItem->delete();

        return redirect()
            ->route('jadwal.index', ['hari' => $hari])
            ->with('success', 'Jadwal perkuliahan berhasil dihapus.');
    }

    public function bulkLepas(\Illuminate\Http\Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []));
        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu jadwal terlebih dahulu.');
        }

        $count = \App\Models\JadwalPerkuliahan::whereIn('id_jadwal', $ids)->update(['nidn' => null]);
        return back()->with('success', "$count jadwal berhasil dilepas dari dosen pengampunya.");
    }

    public function bulkHapus(\Illuminate\Http\Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []));
        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu jadwal terlebih dahulu.');
        }

        $items = \App\Models\JadwalPerkuliahan::whereIn('id_jadwal', $ids)->get();
        $terhapus = 0;
        $terlindungi = 0;

        foreach ($items as $item) {
            $hasPresensi = false;
            if (class_exists(\App\Models\SesiPresensi::class) && class_exists(\App\Models\Presensi::class)) {
                $sesiQuery = \App\Models\SesiPresensi::query();
                if (\Illuminate\Support\Facades\Schema::hasColumn('sesi_presensis', 'id_jadwal')) {
                    $sesiQuery->where('id_jadwal', $item->id_jadwal);
                } elseif (isset($item->kode_mk)) {
                    $sesiQuery->where('kode_mk', $item->kode_mk);
                }
                $sesiIds = $sesiQuery->pluck('id_sesi');
                if ($sesiIds->isNotEmpty() && \App\Models\Presensi::whereIn('id_sesi', $sesiIds)->exists()) {
                    $hasPresensi = true;
                }
            }

            if ($hasPresensi) {
                $terlindungi++;
                continue;
            }

            $item->delete();
            $terhapus++;
        }

        $msg = "$terhapus jadwal berhasil dihapus.";
        if ($terlindungi > 0) {
            $msg .= " $terlindungi jadwal tidak dihapus karena sudah memiliki riwayat presensi mahasiswa.";
            return back()->with($terhapus > 0 ? 'success' : 'error', $msg);
        }

        return back()->with('success', $msg);
    }
}
