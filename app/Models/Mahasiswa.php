<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mahasiswa extends Model
{
    protected $table = 'mahasiswas';
    protected $primaryKey = 'nim';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'nim',
        'id_user',
        'program_studi',
        'angkatan',
        'semester',
        'status_akademik',
    ];

    protected $appends = ['nama_lengkap'];

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function presensis()
    {
        return $this->hasMany(Presensi::class, 'nim', 'nim');
    }

    public function getNamaLengkapAttribute(): string
    {
        return $this->user->name ?? $this->nim;
    }
}