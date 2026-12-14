<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use App\Models\Prodi;

class ProdiController extends Controller
{
    public function index()
    {
        return new ApiResource(
            true,
            'Daftar program studi',
            Prodi::orderBy('nama_prodi')->get()
        );
    }
}
