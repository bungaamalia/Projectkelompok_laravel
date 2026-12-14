<?php

namespace App\Http\Controllers;

use App\Models\JadwalPerkuliahan;
use App\Models\MataKuliah;
use App\Models\SesiPresensi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SesiPresensiController extends Controller
{
    private function getDosenIdentifier(): ?string
    {
        $user = Auth::user();
        if (!$user) return null;

        if (method_exists($user, 'dosen') && $user->dosen && !empty($user->dosen->nidn)) {
            return (string) $user->dosen->nidn;
        }
        return !empty($user->username) ? (string) $user->username : null;
    }

    private function queryJadwalDosen()
    {
        $user = Auth::user();
        $query = JadwalPerkuliahan::with('mataKuliah');
        $table = (new JadwalPerkuliahan)->getTable();

        if ($user && strtolower($user->role ?? '') === 'dosen') {
            $nidn = $this->getDosenIdentifier();
            if (Schema::hasColumn($table, 'nidn')) {
                $query->where('nidn', $nidn ?? '__NONE__');
            } elseif (Schema::hasColumn($table, 'dosen_id') && method_exists($user, 'dosen') && $user->dosen) {
                $query->where('dosen_id', $user->dosen->id);
            } elseif (Schema::hasColumn($table, 'user_id')) {
                $query->where('user_id', $user->id);
            }
        }

        return $query;
    }

    public function index()
    {
        // ucsAutoSyncSesiDosen: Lengkapi nidn/id_dosen pada sesi_presensis yang dibuat dari mobile Flutter
        if (\Illuminate\Support\Facades\Schema::hasTable('sesi_presensis') && \Illuminate\Support\Facades\Schema::hasColumn('sesi_presensis', 'nidn')) {
            $jTblSync = collect(['jadwal_perkuliahans', 'jadwal_kuliahs', 'jadwals'])->first(fn($t) => \Illuminate\Support\Facades\Schema::hasTable($t));
            if ($jTblSync && \Illuminate\Support\Facades\Schema::hasColumn($jTblSync, 'nidn')) {
                \Illuminate\Support\Facades\DB::statement("UPDATE sesi_presensis sp JOIN {$jTblSync} jp ON sp.kode_mk = jp.kode_mk SET sp.nidn = jp.nidn WHERE (sp.nidn IS NULL OR sp.nidn = '' OR sp.nidn = '0000000000') AND jp.nidn IS NOT NULL AND jp.nidn <> ''");
            }
        }
        $user = Auth::user();
        $jadwals = $this->queryJadwalDosen()->get();

        $kodeMkDiampu = $jadwals->pluck('kode_mk')->filter()->unique()->values();

        $semesters = $jadwals->map(function ($j) {
            $mk = $j->mataKuliah;
            return $mk->semester ?? $j->semester ?? null;
        })->filter()->unique()->sort()->values();

        $sesiQuery = SesiPresensi::with(['mataKuliah', 'presensis'])
            ->orderByDesc('tanggal')
            ->orderByDesc('waktu_buka');

        if ($user && strtolower($user->role ?? '') === 'dosen') {
            $sesiQuery->whereIn('kode_mk', $kodeMkDiampu->isNotEmpty() ? $kodeMkDiampu : ['__NONE__']);
        }

        $sesis = $sesiQuery->get();
        $mataKuliahs = MataKuliah::whereIn('kode_mk', $kodeMkDiampu->isNotEmpty() ? $kodeMkDiampu : ['__NONE__'])->get();

        return view('sesi.index', compact('jadwals', 'mataKuliahs', 'semesters', 'sesis'));
    }

    public function store(Request $request)
    {
        $table = (new JadwalPerkuliahan)->getTable();

        $validated = $request->validate([
            'id_jadwal'    => "required|exists:$table,id_jadwal",
            'pertemuan_ke' => 'required|integer|min:1|max:16',
            'tanggal'      => 'required|date',
            'waktu_buka'   => 'required',
            'waktu_tutup'  => 'required',
            'metode'       => 'required|in:qr,pin,lokasi',
        ]);

        // Wajib jadwal milik dosen yang sedang login
        $jadwal = $this->queryJadwalDosen()
            ->where('id_jadwal', $validated['id_jadwal'])
            ->first();

        if (!$jadwal) {
            return back()
                ->withInput()
                ->with('error', 'Mata kuliah / jadwal tersebut tidak terdaftar sebagai mata kuliah yang Anda ampu.');
        }

        $pin = strtoupper(Str::random(6));
        $payload = [
            'id_jadwal'    => $jadwal->id_jadwal,
            'kode_mk'      => $jadwal->kode_mk,
            'pertemuan_ke' => $validated['pertemuan_ke'],
            'tanggal'      => $validated['tanggal'],
            'waktu_buka'   => $validated['waktu_buka'],
            'waktu_tutup'  => $validated['waktu_tutup'],
            'metode'       => $validated['metode'],
            'token_pin'    => $pin,
            'token_qr'     => 'UCS-' . $jadwal->kode_mk . '-' . $pin,
        ];

        if (Schema::hasColumn('sesi_presensis', 'status')) {
            $payload['status'] = 'aktif';
        }

        SesiPresensi::create($payload);

        $mk = $jadwal->mataKuliah;
        $namaMk = $mk->nama_mk ?? $jadwal->kode_mk;
        return redirect()->route('sesi.index')->with('success', "Sesi presensi $namaMk (Pertemuan {$validated['pertemuan_ke']}) berhasil dibuka.");
    }

    public function submit(Request $request)
    {
        return $this->store($request);
    }

    public function tutup($id)
    {
        $sesi = SesiPresensi::findOrFail($id);
        if (Schema::hasColumn('sesi_presensis', 'status')) {
            $sesi->update(['status' => 'tutup']);
        } else {
            $sesi->update(['waktu_tutup' => now('Asia/Jakarta')->format('H:i:s')]);
        }
        return back()->with('success', 'Sesi presensi berhasil ditutup.');
    }

    public function close($id)
    {
        return $this->tutup($id);
    }

    public function perbaruiToken($id)
    {
        $sesi = SesiPresensi::findOrFail($id);
        $pin = strtoupper(Str::random(6));
        $sesi->update([
            'token_pin' => $pin,
            'token_qr'  => 'UCS-' . $sesi->kode_mk . '-' . $pin,
        ]);
        return back()->with('success', 'Token / QR Code presensi berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $sesi = SesiPresensi::findOrFail($id);
        $user = Auth::user();

        if ($user && strtolower($user->role ?? '') === 'dosen') {
            $kodeMkDiampu = $this->queryJadwalDosen()->pluck('kode_mk');
            if (!$kodeMkDiampu->contains($sesi->kode_mk)) {
                return back()->with('error', 'Anda tidak berhak menghapus sesi mata kuliah dosen lain.');
            }
        }

        $sesi->delete();
        return back()->with('success', 'Sesi presensi berhasil dihapus.');
    }
}