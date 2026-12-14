<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dosen extends Model
{
    protected $table = 'dosens';
    protected $primaryKey = 'nidn';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'nidn',
        'id_user',
        'program_studi',
    ];

    protected $appends = ['nama_lengkap'];

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function jadwals()
    {
        return $this->hasMany(JadwalPerkuliahan::class, 'nidn', 'nidn');
    }

    public function getNamaLengkapAttribute(): string
    {
        return $this->user->name ?? $this->nidn;
    }
}