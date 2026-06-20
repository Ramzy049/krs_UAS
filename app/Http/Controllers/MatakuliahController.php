<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Matakuliah;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Routing\Controllers\HasMiddleware;

class MatakuliahController extends Controller implements HasMiddleware
{
    /**
     * Get the middleware that should be assigned to the controller.
     */
    public static function middleware(): array
    {
        return [
            'auth',
        ];
    }

    /**
     * Tampilkan daftar semua mata kuliah (per semester)
     */
    public function index()
    {
        $matakuliahGanjil = Matakuliah::where('semester', 'Ganjil')->orderBy('kode_mk')->get();
        $matakuliahGenap = Matakuliah::where('semester', 'Genap')->orderBy('kode_mk')->get();
        
        return view('matakuliah.index', compact('matakuliahGanjil', 'matakuliahGenap'));
    }

    /**
     * Tampilkan form tambah mata kuliah
     */
    public function create()
    {
        return view('matakuliah.create');
    }

    /**
     * Simpan mata kuliah baru
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode_mk' => 'required|string|max:10|unique:matakuliahs,kode_mk',
            'nama_mk' => 'required|string|max:255',
            'sks' => 'required|integer|min:1|max:6',
            'nomor_semester' => 'required|integer|min:1|max:8',
            'is_pilihan' => 'nullable|boolean',
            'kelompok_pilihan' => 'nullable|integer|min:1|max:9',
        ]);

        Matakuliah::create([
            'kode_mk' => $validated['kode_mk'],
            'nama_mk' => $validated['nama_mk'],
            'sks' => $validated['sks'],
            'nomor_semester' => $validated['nomor_semester'],
            'semester' => $validated['nomor_semester'] % 2 === 1 ? 'Ganjil' : 'Genap',
            'is_pilihan' => $request->boolean('is_pilihan'),
            'kelompok_pilihan' => $validated['kelompok_pilihan'] ?? null,
        ]);

        return redirect()->route('matakuliah.index')
            ->with('success', 'Mata kuliah berhasil ditambahkan.');
    }

    /**
     * Tampilkan form edit mata kuliah
     */
    public function edit($id)
    {
        $matakuliah = Matakuliah::findOrFail($id);
        return view('matakuliah.edit', compact('matakuliah'));
    }

    /**
     * Update mata kuliah
     */
    public function update(Request $request, $id)
    {
        $matakuliah = Matakuliah::findOrFail($id);

        $validated = $request->validate([
            'kode_mk' => 'required|string|max:10|unique:matakuliahs,kode_mk,' . $id,
            'nama_mk' => 'required|string|max:255',
            'sks' => 'required|integer|min:1|max:6',
            'nomor_semester' => 'required|integer|min:1|max:8',
            'is_pilihan' => 'nullable|boolean',
            'kelompok_pilihan' => 'nullable|integer|min:1|max:9',
        ]);

        $matakuliah->update([
            'kode_mk' => $validated['kode_mk'],
            'nama_mk' => $validated['nama_mk'],
            'sks' => $validated['sks'],
            'nomor_semester' => $validated['nomor_semester'],
            'semester' => $validated['nomor_semester'] % 2 === 1 ? 'Ganjil' : 'Genap',
            'is_pilihan' => $request->boolean('is_pilihan'),
            'kelompok_pilihan' => $validated['kelompok_pilihan'] ?? null,
        ]);

        return redirect()->route('matakuliah.index')
            ->with('success', 'Mata kuliah berhasil diupdate.');
    }

    /**
     * Hapus mata kuliah
     */
    public function destroy($id)
    {
        $matakuliah = Matakuliah::findOrFail($id);
        
        // Cek apakah mata kuliah sedang digunakan di KRS
        if ($matakuliah->krs()->count() > 0) {
            return redirect()->route('matakuliah.index')
                ->with('error', 'Mata kuliah tidak bisa dihapus karena sudah digunakan di KRS.');
        }
        
        $matakuliah->delete();
        
        return redirect()->route('matakuliah.index')
            ->with('success', 'Mata kuliah berhasil dihapus.');
    }
}