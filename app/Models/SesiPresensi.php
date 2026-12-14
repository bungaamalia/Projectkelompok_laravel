<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SesiPresensi extends Model
{
    protected $table = 'sesi_presensis';
    protected $primaryKey = 'id_sesi';

    protected $fillable = [
        'id_jadwal',
        'kode_mk',
        'nidn',
        'pertemuan_ke',
        'tanggal',
        'waktu_buka',
        'waktu_tutup',
        'metode',
        'token_pin',
        'token_qr',
        'status',
        'latitude',
        'longitude',
        'radius_meter',
    ];

    public function jadwal()
    {
        return $this->belongsTo(JadwalPerkuliahan::class, 'id_jadwal', 'id_jadwal');
    }

    public function mataKuliah()
    {
        return $this->belongsTo(MataKuliah::class, 'kode_mk', 'kode_mk');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'nidn', 'nidn');
    }

    public function presensis()
    {
        return $this->hasMany(Presensi::class, 'id_sesi', 'id_sesi');
    }
}