<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'username',
        'name',
        'email',
        'foto_profil',
        'role',
        'no_hp',
        'foto',
        'is_active',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active'         => 'boolean',
            'password'          => 'hashed',
        ];
    }

    public function mahasiswa()
    {
        return $this->hasOne(Mahasiswa::class, 'id_user', 'id');
    }

    public function dosen()
    {
        return $this->hasOne(Dosen::class, 'id_user', 'id');
    }

    public function toProfile(): array
    {
        $profile = [
            'id'        => $this->id,
            'username'  => $this->username,
            'name'      => $this->name,
            'nama'      => $this->name,
            'email'     => $this->email,
            'role'      => $this->role,
            'no_hp'     => $this->no_hp,
            'foto'      => $this->foto,
            'foto_url'  => $this->foto ? Storage::disk('public')->url($this->foto) : null,
            'is_active' => (bool) ($this->is_active ?? true),
        ];

        if ($this->role === 'Mahasiswa' && $this->mahasiswa) {
            $profile['nim']           = $this->mahasiswa->nim;
            $profile['program_studi'] = $this->mahasiswa->program_studi;
            $profile['angkatan']      = $this->mahasiswa->angkatan;
        } elseif ($this->role === 'Dosen' && $this->dosen) {
            $profile['nidn']          = $this->dosen->nidn;
            $profile['program_studi'] = $this->dosen->program_studi;
        }

        return $profile;
    }

    public function getFotoProfilUrlAttribute(): ?string
    {
        return $this->foto_profil ? asset('storage/' . $this->foto_profil) : null;
    }
}