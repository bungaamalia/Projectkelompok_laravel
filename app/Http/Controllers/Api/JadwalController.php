<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use App\Models\JadwalPerkuliahan;
use Illuminate\Http\Request;

class JadwalController extends Controller
{
    private const HARI = [
        'Minggu',
        'Senin',
        'Selasa',
        'Rabu',
        'Kamis',
        'Jumat',
        'Sabtu'
    ];

    public function index(Request $request)
    {
        $user = $request->user();

        $data = JadwalPerkuliahan::with([
            'mataKuliah',
            'dosen.user:id,name'
        ])
            ->when(
                $request->filter === 'hari-ini',
                fn ($q) => $q->where(
                    'hari',
                    self::HARI[now()->dayOfWeek]
                )
            )
            ->when($request->hari, fn ($q, $v) => $q->where('hari', $v))
            ->when($request->kode_mk, fn ($q, $v) => $q->where('kode_mk', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when(
                $user->role === 'Dosen' && $user->dosen,
                fn ($q) => $q->where('nidn', $user->dosen->nidn)
            )
            ->orderByRaw("CASE hari
                WHEN 'Senin' THEN 1
                WHEN 'Selasa' THEN 2
                WHEN 'Rabu' THEN 3
                WHEN 'Kamis' THEN 4
                WHEN 'Jumat' THEN 5
                ELSE 6 END")
            ->orderBy('jam_mulai')
            ->get();

        return new ApiResource(true, 'Daftar jadwal', $data);
    }

    private function rules(): array
    {
        return [
            'kode_mk'     => 'required|exists:mata_kuliahs,kode_mk',
            'nidn'        => 'required|exists:dosens,nidn',
            'hari'        => 'required|in:Senin,Selasa,Rabu,Kamis,Jumat,Sabtu',
            'jam_mulai'   => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'ruangan'     => 'required|string|max:50',
            'status'      => 'sometimes|in:Aktif,Dibatalkan',
        ];
    }

    public function store(Request $request)
    {
        $jadwal = JadwalPerkuliahan::create(
            $request->validate($this->rules())
        );

        return (new ApiResource(true, 'Jadwal dibuat', $jadwal))
            ->response()->setStatusCode(201);
    }

    public function show(JadwalPerkuliahan $jadwal)
    {
        return new ApiResource(
            true,
            'Detail jadwal',
            $jadwal->load([
                'mataKuliah',
                'dosen.user:id,name'
            ])
        );
    }

    public function update(Request $request, JadwalPerkuliahan $jadwal)
    {
        $jadwal->update(
            $request->validate($this->rules())
        );

        return new ApiResource(true, 'Jadwal diperbarui', $jadwal);
    }

    public function destroy(JadwalPerkuliahan $jadwal)
    {
        $jadwal->status = 'Dibatalkan';
        $jadwal->save();

        $jadwal->refresh();

    return new ApiResource(
        true,
        'Jadwal dibatalkan',
        $jadwal
        );
    }
}
