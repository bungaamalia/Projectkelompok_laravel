<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notifikasi extends Model
{
    protected $table = 'notifikasis';
    protected $primaryKey = 'id_notifikasi';

    protected $fillable = ['id_user', 'judul', 'pesan', 'is_read'];

    protected $casts = ['is_read' => 'boolean'];
}