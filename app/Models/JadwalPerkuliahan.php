<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JadwalPerkuliahan extends Model
{
    protected $table = 'jadwal_perkuliahans';
    protected $primaryKey = 'id_jadwal';

    protected $fillable = [
        'kode_mk',
        'nidn',
        'hari',
        'jam_mulai',
        'jam_selesai',
        'ruangan',
        'status',
    ];

    public function mataKuliah()
    {
        return $this->belongsTo(MataKuliah::class, 'kode_mk', 'kode_mk');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'nidn', 'nidn');
    }

    public function sesiPresensis()
    {
        return $this->hasMany(SesiPresensi::class, 'id_jadwal', 'id_jadwal');
    }
}