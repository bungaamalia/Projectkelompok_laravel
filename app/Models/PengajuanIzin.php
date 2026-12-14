<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanIzin extends Model
{
    protected $table = 'pengajuan_izins';
    protected $primaryKey = 'id_izin';

    protected $fillable = [
        'nim', 'id_sesi', 'jenis', 'tanggal', 'alasan',
        'file_bukti', 'status', 'catatan', 'verified_by',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class, 'nim', 'nim');
    }
}