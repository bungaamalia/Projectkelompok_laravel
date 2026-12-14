<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Presensi extends Model
{
    protected $table = 'presensis';
    protected $primaryKey = 'id';

    protected $fillable = [
        'id_sesi',
        'nim',
        'status',
        'waktu_hadir',
        'alasan',
        'metode',
        'latitude',
        'longitude',
    ];

    protected $casts = [
        'waktu_hadir' => 'datetime',
    ];

    public function sesiPresensi()
    {
        return $this->belongsTo(SesiPresensi::class, 'id_sesi', 'id_sesi');
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'nim', 'nim');
    }
}