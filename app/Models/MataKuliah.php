<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MataKuliah extends Model
{
    protected $table = 'mata_kuliahs';
    protected $primaryKey = 'kode_mk';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'kode_mk',
        'nama_mk',
        'sks',
        'semester',
        'program_studi',
    ];

    public function jadwals()
    {
        return $this->hasMany(JadwalPerkuliahan::class, 'kode_mk', 'kode_mk');
    }

    public function jadwal()
    {
        return $this->hasMany(JadwalPerkuliahan::class, 'kode_mk', 'kode_mk');
    }
}