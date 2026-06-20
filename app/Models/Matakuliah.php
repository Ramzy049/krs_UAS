<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Matakuliah extends Model
{
    protected $fillable = ['kode_mk', 'nama_mk', 'sks', 'semester', 'nomor_semester', 'is_pilihan', 'kelompok_pilihan'];

    protected $casts = [
        'is_pilihan' => 'boolean',
    ];

    /**
     * Batas tertinggi nomor semester yang punya kurikulum resmi (1-8).
     * Di atas ini (semester 9-14) tidak ada matkul baru, hanya pengulangan.
     */
    const BATAS_KURIKULUM = 8;

    public function krs(): BelongsToMany
    {
        return $this->belongsToMany(Krs::class, 'krs_matakuliah')->withPivot('nilai');
    }

    /**
     * Ambil mata kuliah berdasarkan semester (Ganjil/Genap) - dipakai admin matakuliah/index
     */
    public static function getMatakuliahBySemester($semester)
    {
        return self::where('semester', $semester)->orderBy('nomor_semester')->orderBy('kode_mk')->get();
    }

    /**
     * Ambil mata kuliah kurikulum resmi untuk satu nomor semester (1-8).
     * Mengembalikan koleksi kosong untuk semester > 8 karena memang tidak ada
     * matkul baru di sana (hanya pengulangan matkul lama).
     */
    public static function getMatakuliahByNomorSemester($nomorSemester)
    {
        if ($nomorSemester > self::BATAS_KURIKULUM) {
            return collect();
        }
        return self::where('nomor_semester', $nomorSemester)->orderBy('kode_mk')->get();
    }
}