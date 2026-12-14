<?php

namespace App\Http\Controllers;

use App\Models\MataKuliah;
use App\Models\Prodi;
use Illuminate\Http\Request;

class MataKuliahController extends Controller
{
    private function getProdiOptions(): array
    {
        $prodis = Prodi::orderBy('nama_prodi')->pluck('nama_prodi')->toArray();

        return !empty($prodis) ? $prodis : ['Teknik Informatika', 'Sistem Informasi', 'Teknologi Informasi'];
    }

    public function index(Request $request)
    {
        $keyword  = trim((string) $request->query('keyword', ''));
        $semester = trim((string) $request->query('semester', ''));

        $mataKuliah = MataKuliah::with(['jadwals.dosen.user'])
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($sub) use ($keyword) {
                    $sub->where('kode_mk', 'like', "%{$keyword}%")
                        ->orWhere('nama_mk', 'like', "%{$keyword}%")
                        ->orWhere('program_studi', 'like', "%{$keyword}%")
                        ->orWhereHas('jadwals.dosen.user', fn ($u) => $u->where('name', 'like', "%{$keyword}%"));
                });
            })
            ->when($semester !== '', fn ($query) => $query->where('semester', (int) $semester))
            ->orderBy('semester')
            ->orderBy('kode_mk')
            ->get();

        return view('mata_kuliah.index', compact('mataKuliah', 'keyword', 'semester'));
    }

    public function create()
    {
        $prodiList = $this->getProdiOptions();

        return view('mata_kuliah.create', compact('prodiList'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode_mk'       => 'required|string|max:20|unique:mata_kuliahs,kode_mk',
            'nama_mk'       => 'required|string|max:255',
            'sks'           => 'required|integer|min:1|max:6',
            'semester'      => 'required|integer|min:1|max:8',
            'program_studi' => 'required|string|max:100',
        ]);

        $validated['kode_mk'] = strtoupper(trim($validated['kode_mk']));

        MataKuliah::create($validated);

        return redirect()->route('mata-kuliah.index')->with('success', 'Mata kuliah berhasil ditambahkan.');
    }

    public function edit($kode_mk)
    {
        $mataKuliah = MataKuliah::findOrFail($kode_mk);
        $prodiList  = $this->getProdiOptions();

        return view('mata_kuliah.edit', compact('mataKuliah', 'prodiList'));
    }

    public function update(Request $request, $kode_mk)
    {
        $mataKuliah = MataKuliah::findOrFail($kode_mk);

        $validated = $request->validate([
            'nama_mk'       => 'required|string|max:255',
            'sks'           => 'required|integer|min:1|max:6',
            'semester'      => 'required|integer|min:1|max:8',
            'program_studi' => 'required|string|max:100',
        ]);

        $mataKuliah->update($validated);

        return redirect()->route('mata-kuliah.index')->with('success', 'Mata kuliah berhasil diperbarui.');
    }

    public function destroy($kode_mk)
    {
        MataKuliah::findOrFail($kode_mk)->delete();

        return redirect()->route('mata-kuliah.index')->with('success', 'Mata kuliah berhasil dihapus.');
    }
}