<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\JadwalPerkuliahan;
use App\Models\Mahasiswa;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MobileApiController extends Controller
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

    private function buildUserPayload(User $user): array
    {
        $profil = null;

        if ($user->role === 'Mahasiswa') {
            $mhs = Mahasiswa::where('nim', $user->username)
                ->orWhere('id_user', $user->id)
                ->first();

            if ($mhs) {
                $profil = [
                    'nim'             => $mhs->nim,
                    'program_studi'   => $mhs->program_studi,
                    'semester'        => (int) $mhs->semester,
                    'angkatan'        => $mhs->angkatan ?? null,
                    'status_akademik' => $mhs->status_akademik ?? 'Aktif',
                ];
            }
        } elseif ($user->role === 'Dosen') {
            $dsn = Dosen::where('nidn', $user->username)
                ->orWhere('id_user', $user->id)
                ->first();

            if ($dsn) {
                $profil = [
                    'nidn'       => $dsn->nidn,
                    'bidang'     => $dsn->bidang_keahlian ?? null,
                    'pendidikan' => $dsn->pendidikan_terakhir ?? null,
                ];
            }
        }

        return [
            'id'       => $user->id,
            'name'     => $user->name,
            'username' => $user->username,
            'email'    => $user->email,
            'role'     => $user->role,
            'profil'   => $profil,
        ];
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'username'    => 'required|string',
            'password'    => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $loginId = trim($validated['username']);
        $user = User::where('username', $loginId)
            ->orWhere('email', $loginId)
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'status'  => false,
                'message' => 'Username/NIM/NIDN atau password salah.',
            ], 401);
        }

        $deviceName = $validated['device_name'] ?? 'flutter-mobile';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'status'     => true,
            'message'    => 'Login berhasil.',
            'token'      => $token,
            'token_type' => 'Bearer',
            'user'       => $this->buildUserPayload($user),
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $payload = $this->buildUserPayload($user);

        $ringkasan = null;
        if ($user->role === 'Mahasiswa' && !empty($payload['profil']['nim'])) {
            $nim = $payload['profil']['nim'];
            $hadir = Presensi::where('nim', $nim)->where('status', 'Hadir')->count();
            $izin  = Presensi::where('nim', $nim)->where('status', 'Izin')->count();
            $sakit = Presensi::where('nim', $nim)->where('status', 'Sakit')->count();
            $alpha = Presensi::where('nim', $nim)->where('status', 'Alpha')->count();
            $total = $hadir + $izin + $sakit + $alpha;
            $persentase = $total > 0 ? round(($hadir / $total) * 100) : 0;

            $ringkasan = [
                'hadir'      => $hadir,
                'izin'       => $izin,
                'sakit'      => $sakit,
                'alpha'      => $alpha,
                'total'      => $total,
                'persentase' => $persentase,
                'layak_uas'  => $total > 0 ? ($persentase >= 75) : true,
            ];
        }

        return response()->json([
            'status'    => true,
            'user'      => $payload,
            'ringkasan' => $ringkasan,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Logout berhasil, token perangkat dihapus.',
        ]);
    }

    public function jadwal(Request $request)
    {
        $user = $request->user();
        $hariList = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $hariParam = $request->query('hari');

        if (!$hariParam) {
            $mapHari = [
                1 => 'Senin',
                2 => 'Selasa',
                3 => 'Rabu',
                4 => 'Kamis',
                5 => 'Jumat',
                6 => 'Sabtu',
                0 => 'Senin',
            ];
            $hariParam = $mapHari[(int) now()->dayOfWeek] ?? 'Senin';
        }

        $dosen = $user->role === 'Dosen' ? Dosen::where('nidn', $user->username)->first() : null;
        $mhs   = $user->role === 'Mahasiswa' ? Mahasiswa::where('nim', $user->username)->first() : null;

        $jadwals = JadwalPerkuliahan::with(['mataKuliah', 'dosen.user'])
            ->when(strtolower($hariParam) !== 'semua' && in_array($hariParam, $hariList, true), fn ($q) => $q->where('hari', $hariParam))
            ->when($dosen, fn ($q) => $q->where('nidn', $dosen->nidn))
            ->when($mhs, function ($q) use ($mhs) {
                $q->whereHas('mataKuliah', function ($mk) use ($mhs) {
                    if ($mhs->program_studi) {
                        $mk->where('program_studi', $mhs->program_studi);
                    }
                    if ($mhs->semester) {
                        $mk->where('semester', (int) $mhs->semester);
                    }
                });
            })
            ->orderByRaw("CASE hari
                WHEN 'Senin' THEN 1
                WHEN 'Selasa' THEN 2
                WHEN 'Rabu' THEN 3
                WHEN 'Kamis' THEN 4
                WHEN 'Jumat' THEN 5
                WHEN 'Sabtu' THEN 6
                ELSE 7 END")
            ->orderBy('jam_mulai')
            ->get();

        $sesiAktifMap = SesiPresensi::where('status', 'Aktif')
            ->orderByDesc('id_sesi')
            ->get()
            ->groupBy('kode_mk')
            ->map(fn ($items) => $items->first());

        $presensiMap = collect();
        if ($mhs) {
            $presensiMap = Presensi::with('sesiPresensi')
                ->where('nim', $mhs->nim)
                ->get()
                ->keyBy(fn ($p) => $p->sesiPresensi->kode_mk ?? '');
        }

        $data = $jadwals->map(function ($item) use ($sesiAktifMap, $presensiMap) {
            $sesi = $sesiAktifMap->get($item->kode_mk);
            $catatan = $presensiMap->get($item->kode_mk);

            return [
                'id_jadwal'    => $item->id_jadwal,
                'kode_mk'      => $item->kode_mk,
                'nama_mk'      => $item->mataKuliah->nama_mk ?? $item->kode_mk,
                'sks'          => (int) ($item->mataKuliah->sks ?? 3),
                'semester'     => (int) ($item->mataKuliah->semester ?? 1),
                'program_studi'=> $item->mataKuliah->program_studi ?? null,
                'nama_dosen'   => $item->dosen->user->name ?? $item->nidn,
                'hari'         => $item->hari,
                'jam_mulai'    => substr((string) $item->jam_mulai, 0, 5),
                'jam_selesai'  => substr((string) $item->jam_selesai, 0, 5),
                'ruangan'      => $item->ruangan,
                'sesi_aktif'   => (bool) $sesi,
                'id_sesi_aktif'=> $sesi?->id_sesi,
                'sudah_absen'  => (bool) $catatan,
                'status_absen' => $catatan?->status,
            ];
        })->values();

        return response()->json([
            'status'      => true,
            'hari_filter' => $hariParam,
            'total'       => $data->count(),
            'data'        => $data,
        ]);
    }

    public function sesiAktif(Request $request)
    {
        $user  = $request->user();
        $dosen = $user->role === 'Dosen' ? Dosen::where('nidn', $user->username)->first() : null;
        $mhs   = $user->role === 'Mahasiswa' ? Mahasiswa::where('nim', $user->username)->first() : null;

        $sesis = SesiPresensi::with(['mataKuliah', 'dosen.user'])
            ->where('status', 'Aktif')
            ->when($dosen, fn ($q) => $q->where('nidn', $dosen->nidn))
            ->when($mhs, function ($q) use ($mhs) {
                $q->whereHas('mataKuliah', function ($mk) use ($mhs) {
                    if ($mhs->program_studi) {
                        $mk->where('program_studi', $mhs->program_studi);
                    }
                    if ($mhs->semester) {
                        $mk->where('semester', (int) $mhs->semester);
                    }
                });
            })
            ->orderByDesc('id_sesi')
            ->get();

        $sudahAbsenSesiIds = $mhs
            ? Presensi::where('nim', $mhs->nim)->pluck('status', 'id_sesi')
            : collect();

        $data = $sesis->map(function ($s) use ($sudahAbsenSesiIds, $dosen) {
            return [
                'id_sesi'      => $s->id_sesi,
                'kode_mk'      => $s->kode_mk,
                'nama_mk'      => $s->mataKuliah->nama_mk ?? $s->kode_mk,
                'semester'     => (int) ($s->mataKuliah->semester ?? 1),
                'nama_dosen'   => $s->dosen->user->name ?? $s->nidn,
                'pertemuan_ke' => (int) $s->pertemuan_ke,
                'tanggal'      => $s->tanggal,
                'waktu_buka'   => substr((string) $s->waktu_buka, 0, 5),
                'waktu_tutup'  => substr((string) $s->waktu_tutup, 0, 5),
                'metode'       => $s->metode,
                'token_pin'    => $dosen ? $s->token_pin : null,
                'token_qr'     => $dosen ? $s->token_qr : null,
                'latitude'     => $s->latitude !== null ? (float) $s->latitude : null,
                'longitude'    => $s->longitude !== null ? (float) $s->longitude : null,
                'radius_meter' => (int) ($s->radius_meter ?? 100),
                'sudah_absen'  => $sudahAbsenSesiIds->has($s->id_sesi),
                'status_absen' => $sudahAbsenSesiIds->get($s->id_sesi),
            ];
        })->values();

        return response()->json([
            'status' => true,
            'total'  => $data->count(),
            'data'   => $data,
        ]);
    }

    public function catatPresensi(Request $request)
    {
        $validated = $request->validate([
            'token'     => 'required|string',
            'metode'    => 'nullable|in:pin,qr,lokasi',
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $tokenInput = trim($validated['token']);
        $sesi = SesiPresensi::with('mataKuliah')
            ->where('status', 'Aktif')
            ->where(function ($q) use ($tokenInput) {
                $q->where('token_pin', strtoupper($tokenInput))
                  ->orWhere('token_qr', $tokenInput);
            })
            ->first();

        if (!$sesi) {
            return response()->json([
                'status'  => false,
                'message' => 'Token PIN atau QR tidak valid / sesi sudah ditutup.',
            ], 422);
        }

        $user = $request->user();
        $mahasiswa = Mahasiswa::where('nim', $user->username)
            ->orWhere('id_user', $user->id)
            ->first();

        if (!$mahasiswa) {
            return response()->json([
                'status'  => false,
                'message' => 'Akun ini tidak terhubung dengan data mahasiswa.',
            ], 403);
        }

        if ($sesi->mataKuliah) {
            if ($mahasiswa->program_studi && $sesi->mataKuliah->program_studi && $mahasiswa->program_studi !== $sesi->mataKuliah->program_studi) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Sesi ini bukan untuk Program Studi Anda (' . $mahasiswa->program_studi . ').',
                ], 422);
            }
            if ($mahasiswa->semester && $sesi->mataKuliah->semester && (int) $mahasiswa->semester !== (int) $sesi->mataKuliah->semester) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Sesi ini khusus Semester ' . $sesi->mataKuliah->semester . ', sedangkan Anda Semester ' . $mahasiswa->semester . '.',
                ], 422);
            }
        }

        if ($sesi->tanggal && $sesi->waktu_tutup) {
            $batasTutup = Carbon::parse($sesi->tanggal . ' ' . $sesi->waktu_tutup);
            if (now()->greaterThan($batasTutup)) {
                $sesi->update(['status' => 'Selesai']);
                return response()->json([
                    'status'  => false,
                    'message' => 'Batas waktu presensi sesi telah berakhir pada ' . substr((string) $sesi->waktu_tutup, 0, 5) . '.',
                ], 422);
            }
        }

        $metode = strtolower((string) ($validated['metode'] ?? $sesi->metode ?? 'pin'));
        if ($sesi->metode === 'lokasi' && $sesi->latitude !== null && $sesi->longitude !== null) {
            if (!isset($validated['latitude']) || !isset($validated['longitude'])) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Sesi berbasis lokasi mewajibkan koordinat GPS (latitude & longitude).',
                ], 422);
            }

            $jarak = $this->hitungJarakMeter(
                (float) $sesi->latitude,
                (float) $sesi->longitude,
                (float) $validated['latitude'],
                (float) $validated['longitude']
            );
            $radius = (float) ($sesi->radius_meter ?? 100);

            if ($jarak > $radius) {
                return response()->json([
                    'status'       => false,
                    'message'      => 'Lokasi Anda berjarak ' . round($jarak) . 'm dari kelas (maksimal ' . $radius . 'm).',
                    'jarak_meter'  => round($jarak, 1),
                    'radius_meter' => $radius,
                ], 422);
            }
        }

        $sudahAbsen = Presensi::where('id_sesi', $sesi->id_sesi)
            ->where('nim', $mahasiswa->nim)
            ->exists();

        if ($sudahAbsen) {
            return response()->json([
                'status'  => false,
                'message' => 'Anda sudah tercatat melakukan presensi pada sesi ini.',
            ], 409);
        }

        $presensi = Presensi::create([
            'id_sesi'     => $sesi->id_sesi,
            'nim'         => $mahasiswa->nim,
            'status'      => 'Hadir',
            'waktu_hadir' => now()->format('H:i:s'),
            'metode'      => substr($metode, 0, 10),
            'latitude'    => $validated['latitude'] ?? null,
            'longitude'   => $validated['longitude'] ?? null,
        ]);

        return response()->json([
            'status'   => true,
            'message'  => 'Presensi berhasil dicatat sebagai Hadir.',
            'presensi' => [
                'id'          => $presensi->id,
                'id_sesi'     => $presensi->id_sesi,
                'nim'         => $presensi->nim,
                'nama_mk'     => $sesi->mataKuliah->nama_mk ?? $sesi->kode_mk,
                'status'      => $presensi->status,
                'waktu_hadir' => substr((string) $presensi->waktu_hadir, 0, 5),
                'metode'      => $presensi->metode,
            ],
        ], 201);
    }

    public function ajukanIzin(Request $request)
    {
        $validated = $request->validate([
            'id_sesi'    => 'required|exists:sesi_presensis,id_sesi',
            'status'     => 'required|in:Izin,Sakit',
            'alasan'     => 'required|string|max:500',
            'file_bukti' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:3072',
        ]);

        $user = $request->user();
        $mahasiswa = Mahasiswa::where('nim', $user->username)
            ->orWhere('id_user', $user->id)
            ->first();

        if (!$mahasiswa) {
            return response()->json([
                'status'  => false,
                'message' => 'Data mahasiswa tidak ditemukan.',
            ], 403);
        }

        $sesi = SesiPresensi::findOrFail($validated['id_sesi']);
        $filePath = $request->hasFile('file_bukti')
            ? $request->file('file_bukti')->store('bukti-izin', 'public')
            : null;

        $idIzin = null;
        DB::transaction(function () use ($validated, $mahasiswa, $sesi, $filePath, &$idIzin) {
            $idIzin = DB::table('pengajuan_izins')->insertGetId([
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

            Presensi::updateOrCreate(
                ['id_sesi' => $sesi->id_sesi, 'nim' => $mahasiswa->nim],
                [
                    'status'      => $validated['status'],
                    'waktu_hadir' => now()->format('H:i:s'),
                    'alasan'      => '[Menunggu Validasi Dosen] ' . $validated['alasan'],
                    'metode'      => 'izin',
                ]
            );
        });

        return response()->json([
            'status'         => true,
            'message'        => 'Pengajuan ' . $validated['status'] . ' berhasil dikirim.',
            'id_izin'        => $idIzin,
            'file_bukti_url' => $filePath ? (str_contains((string)($filePath), 'uploads/profil/') ? url('api/ucs-mobile-v2/foto-file/' . basename((string)($filePath))) : asset('storage/' . ltrim((string)($filePath), '/'))) : null,
        ], 201);
    }

    public function riwayatPresensi(Request $request)
    {
        $user  = $request->user();
        $dosen = $user->role === 'Dosen' ? Dosen::where('nidn', $user->username)->first() : null;
        $mhs   = $user->role === 'Mahasiswa' ? Mahasiswa::where('nim', $user->username)->first() : null;

        $statusFilter = trim((string) $request->query('status', ''));
        $kodeMkFilter = trim((string) $request->query('kode_mk', ''));

        $baseQuery = Presensi::with(['mahasiswa.user', 'sesiPresensi.mataKuliah'])
            ->when($mhs, fn ($q) => $q->where('nim', $mhs->nim))
            ->when($dosen, fn ($q) => $q->whereHas('sesiPresensi', fn ($sq) => $sq->where('nidn', $dosen->nidn)));

        $hadir = (clone $baseQuery)->where('status', 'Hadir')->count();
        $izin  = (clone $baseQuery)->where('status', 'Izin')->count();
        $sakit = (clone $baseQuery)->where('status', 'Sakit')->count();
        $alpha = (clone $baseQuery)->where('status', 'Alpha')->count();
        $totalSemua = $hadir + $izin + $sakit + $alpha;
        $persentase = $totalSemua > 0 ? round(($hadir / $totalSemua) * 100) : 0;

        $riwayat = (clone $baseQuery)
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($kodeMkFilter !== '', fn ($q) => $q->whereHas('sesiPresensi', fn ($sq) => $sq->where('kode_mk', $kodeMkFilter)))
            ->orderByDesc('id')
            ->get()
            ->map(fn ($p) => [
                'id'           => $p->id,
                'nim'          => $p->nim,
                'nama'         => $p->mahasiswa->user->name ?? $p->nim,
                'kode_mk'      => $p->sesiPresensi->kode_mk ?? '-',
                'nama_mk'      => $p->sesiPresensi->mataKuliah->nama_mk ?? '-',
                'pertemuan_ke' => $p->sesiPresensi->pertemuan_ke ?? null,
                'tanggal'      => $p->sesiPresensi->tanggal ?? '-',
                'waktu_hadir'  => $p->waktu_hadir ? substr((string) $p->waktu_hadir, 0, 5) : '-',
                'metode'       => $p->metode ?? 'pin',
                'status'       => $p->status,
                'alasan'       => $p->alasan,
            ])
            ->values();

        $pengajuanIzin = DB::table('pengajuan_izins as pi')
            ->leftJoin('sesi_presensis as sp', 'pi.id_sesi', '=', 'sp.id_sesi')
            ->leftJoin('mata_kuliahs as mk', 'sp.kode_mk', '=', 'mk.kode_mk')
            ->when($mhs, fn ($q) => $q->where('pi.nim', $mhs->nim))
            ->when($dosen, fn ($q) => $q->where('sp.nidn', $dosen->nidn))
            ->select('pi.*', 'mk.nama_mk', 'sp.pertemuan_ke')
            ->orderByDesc('pi.id_izin')
            ->get()
            ->map(fn ($pz) => [
                'id_izin'        => $pz->id_izin,
                'nim'            => $pz->nim,
                'nama_mk'        => $pz->nama_mk,
                'pertemuan_ke'   => $pz->pertemuan_ke,
                'jenis'          => $pz->jenis,
                'tanggal'        => $pz->tanggal,
                'alasan'         => $pz->alasan,
                'status'         => $pz->status,
                'catatan'        => $pz->catatan,
                'file_bukti_url' => !empty($pz->file_bukti) ? (str_contains((string)($pz->file_bukti), 'uploads/profil/') ? url('api/ucs-mobile-v2/foto-file/' . basename((string)($pz->file_bukti))) : asset('storage/' . ltrim((string)($pz->file_bukti), '/'))) : null,
            ])
            ->values();

        return response()->json([
            'status'    => true,
            'ringkasan' => [
                'hadir'      => $hadir,
                'izin'       => $izin,
                'sakit'      => $sakit,
                'alpha'      => $alpha,
                'total'      => $totalSemua,
                'persentase' => $persentase,
                'layak_uas'  => $totalSemua > 0 ? ($persentase >= 75) : true,
            ],
            'riwayat'        => $riwayat,
            'pengajuan_izin' => $pengajuanIzin,
        ]);
    }

    public function bukaSesiDosen(Request $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['Dosen', 'Admin'], true)) {
            return response()->json(['status' => false, 'message' => 'Hanya Dosen/Admin yang dapat membuka sesi.'], 403);
        }

        $validated = $request->validate([
            'id_jadwal'    => 'nullable|exists:jadwal_perkuliahans,id_jadwal',
            'kode_mk'      => 'required|exists:mata_kuliahs,kode_mk',
            'pertemuan_ke' => 'required|integer|min:1|max:30',
            'tanggal'      => 'required|date',
            'waktu_buka'   => 'required|date_format:H:i',
            'waktu_tutup'  => 'required|date_format:H:i|after:waktu_buka',
            'metode'       => 'required|in:pin,qr,lokasi',
            'latitude'     => 'nullable|numeric|between:-90,90',
            'longitude'    => 'nullable|numeric|between:-180,180',
            'radius_meter' => 'nullable|integer|min:10|max:5000',
        ]);

        $dosen = Dosen::where('nidn', $user->username)->first() ?? Dosen::first();
        if (!$dosen) {
            return response()->json(['status' => false, 'message' => 'Data dosen tidak ditemukan.'], 422);
        }

        $sesi = SesiPresensi::create([
            'id_jadwal'    => $validated['id_jadwal'] ?? null,
            'kode_mk'      => $validated['kode_mk'],
            'nidn'         => $dosen->nidn,
            'pertemuan_ke' => (int) $validated['pertemuan_ke'],
            'tanggal'      => $validated['tanggal'],
            'waktu_buka'   => $validated['waktu_buka'] . ':00',
            'waktu_tutup'  => $validated['waktu_tutup'] . ':00',
            'metode'       => $validated['metode'],
            'token_pin'    => strtoupper(Str::random(6)),
            'token_qr'     => strtoupper(Str::random(16)),
            'latitude'     => $validated['latitude'] ?? null,
            'longitude'    => $validated['longitude'] ?? null,
            'radius_meter' => (int) ($validated['radius_meter'] ?? 100),
            'status'       => 'Aktif',
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Sesi presensi berhasil dibuka.',
            'sesi'    => $sesi,
        ], 201);
    }

    public function tutupSesiDosen(Request $request, $id)
    {
        $user = $request->user();
        if (!in_array($user->role, ['Dosen', 'Admin'], true)) {
            return response()->json(['status' => false, 'message' => 'Hanya Dosen/Admin yang dapat menutup sesi.'], 403);
        }

        $sesi = SesiPresensi::with('mataKuliah')->findOrFail($id);
        $alphaCount = 0;

        DB::transaction(function () use ($sesi, &$alphaCount) {
            $sesi->update(['status' => 'Selesai']);

            $mk = $sesi->mataKuliah;
            $targetMhs = Mahasiswa::query()
                ->where('status_akademik', 'Aktif')
                ->when($mk && $mk->program_studi, fn ($q) => $q->where('program_studi', $mk->program_studi))
                ->when($mk && $mk->semester, fn ($q) => $q->where('semester', (int) $mk->semester))
                ->pluck('nim');

            if ($targetMhs->isEmpty()) {
                $targetMhs = Mahasiswa::where('status_akademik', 'Aktif')->pluck('nim');
            }

            $sudahTercatat = Presensi::where('id_sesi', $sesi->id_sesi)->pluck('nim')->flip();

            foreach ($targetMhs as $nim) {
                if (!$sudahTercatat->has($nim)) {
                    Presensi::create([
                        'id_sesi'     => $sesi->id_sesi,
                        'nim'         => $nim,
                        'status'      => 'Alpha',
                        'waktu_hadir' => now()->format('H:i:s'),
                        'metode'      => 'otomatis',
                        'alasan'      => 'Tidak melakukan presensi hingga sesi ditutup',
                    ]);
                    $alphaCount++;
                }
            }
        });

        return response()->json([
            'status'      => true,
            'message'     => "Sesi ditutup. {$alphaCount} mahasiswa otomatis dicatat Alpha.",
            'alpha_count' => $alphaCount,
        ]);
    }

    public function updateFotoProfil(Request $request)
    {
        $request->validate([
            'foto_profil' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $user = $request->user();
        if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
            Storage::disk('public')->delete($user->foto_profil);
        }

        $path = $request->file('foto_profil')->store('foto-profil', 'public');
        $user->update(['foto_profil' => $path]);

        return response()->json([
            'status'          => true,
            'message'         => 'Foto profil berhasil diperbarui.',
            'foto_profil_url' => (str_contains((string)($path), 'uploads/profil/') ? url('api/ucs-mobile-v2/foto-file/' . basename((string)($path))) : asset('storage/' . ltrim((string)($path), '/'))),
            'user'            => $this->buildUserPayload($user->fresh()),
        ]);
    }
}