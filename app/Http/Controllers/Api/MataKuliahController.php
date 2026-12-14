<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResource;
use App\Models\MataKuliah;
use Illuminate\Http\Request;

class MataKuliahController extends Controller
{
    public function index(Request $request)
    {
        $data = MataKuliah::when($request->search, fn ($q, $s) => $q->where(function ($w) use ($s) {
            $w->where('kode_mk', 'like', "%$s%")
              ->orWhere('nama_mk', 'like', "%$s%");
        }))
            ->orderBy('kode_mk')
            ->paginate($request->integer('per_page', 15));

        return new ApiResource(true, 'Daftar mata kuliah', $data);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'kode_mk' => 'required|string|max:20|unique:mata_kuliahs,kode_mk',
            'nama_mk' => 'required|string|max:255',
            'sks'     => 'required|integer|between:1,6',
        ]);

        return (new ApiResource(
            true,
            'Mata kuliah ditambahkan',
            MataKuliah::create($d)
        ))->response()->setStatusCode(201);
    }

    public function show(MataKuliah $mata_kuliah)
    {
        return new ApiResource(
            true,
            'Detail mata kuliah',
            $mata_kuliah->load('jadwal')
        );
    }

    public function update(Request $request, MataKuliah $mata_kuliah)
    {
        $d = $request->validate([
            'nama_mk' => 'required|string|max:255',
            'sks'     => 'required|integer|between:1,6',
        ]);

        $mata_kuliah->update($d);

        return new ApiResource(
            true,
            'Mata kuliah diperbarui',
            $mata_kuliah
        );
    }

    public function destroy(MataKuliah $mata_kuliah)
    {
        $mata_kuliah->delete();

        return new ApiResource(
            true,
            'Mata kuliah dihapus',
            null
        );
    }
}
