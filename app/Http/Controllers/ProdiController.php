<?php

namespace App\Http\Controllers;

use App\Models\Prodi;
use Illuminate\Http\Request;

class ProdiController extends Controller
{
    public function index(Request $request)
    {
        $keyword = trim((string) $request->query('keyword', ''));

        $prodis = Prodi::query()
            ->when($keyword !== '', function ($q) use ($keyword) {
                $q->where('kode_prodi', 'like', "%{$keyword}%")
                  ->orWhere('nama_prodi', 'like', "%{$keyword}%")
                  ->orWhere('jenjang', 'like', "%{$keyword}%");
            })
            ->orderBy('kode_prodi')
            ->get();

        return view('prodi.index', compact('prodis', 'keyword'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode_prodi' => 'required|string|max:10|unique:prodis,kode_prodi',
            'nama_prodi' => 'required|string|max:255',
            'jenjang'    => 'required|in:D3,D4,S1,S2',
        ]);

        $validated['kode_prodi'] = strtoupper(trim($validated['kode_prodi']));

        Prodi::create($validated);

        return back()->with('success', 'Program Studi berhasil ditambahkan.');
    }

    public function update(Request $request, $kode_prodi)
    {
        $prodi = Prodi::findOrFail($kode_prodi);

        $validated = $request->validate([
            'nama_prodi' => 'required|string|max:255',
            'jenjang'    => 'required|in:D3,D4,S1,S2',
        ]);

        $prodi->update($validated);

        return back()->with('success', 'Program Studi berhasil diperbarui.');
    }

    public function destroy($kode_prodi)
    {
        Prodi::findOrFail($kode_prodi)->delete();

        return back()->with('success', 'Program Studi berhasil dihapus.');
    }
}