<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Matakuliah;

class MatakuliahSeeder extends Seeder
{
    /**
     * Daftar resmi kurikulum Program Studi Teknologi Informasi (semester 1-8).
     * 'pilihan' => nomor kelompok pasangan elektif di semester 7 (null jika wajib).
     */
    private function daftarKurikulum(): array
    {
        return [
            // Semester 1
            ['kode_mk' => 'TI62101', 'nama_mk' => 'Kalkulus', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'TI62102', 'nama_mk' => 'Aljabar Linier', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'UIN62007', 'nama_mk' => 'Bahasa Indonesia', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'UIN62009', 'nama_mk' => 'Bahasa Arab', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'UIN62010', 'nama_mk' => 'Bahasa Inggris', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'TI62103', 'nama_mk' => 'Sistem Operasi', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'TI62104', 'nama_mk' => 'Ilmu Telekomunikasi', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'TI62106', 'nama_mk' => 'Sistem Digital dan Arsitektur', 'sks' => 2, 'nomor_semester' => 1],
            ['kode_mk' => 'TI63105', 'nama_mk' => 'Pemrograman Dasar', 'sks' => 3, 'nomor_semester' => 1],

            // Semester 2
            ['kode_mk' => 'TI63201', 'nama_mk' => 'Teknologi Platform', 'sks' => 3, 'nomor_semester' => 2],
            ['kode_mk' => 'TI63202', 'nama_mk' => 'Etika Profesi', 'sks' => 3, 'nomor_semester' => 2],
            ['kode_mk' => 'TI63203', 'nama_mk' => 'Algoritma dan Struktur Data', 'sks' => 3, 'nomor_semester' => 2],
            ['kode_mk' => 'TI62204', 'nama_mk' => 'Matematika Diskrit', 'sks' => 2, 'nomor_semester' => 2],
            ['kode_mk' => 'UIN62005', 'nama_mk' => 'Pancasila', 'sks' => 2, 'nomor_semester' => 2],
            ['kode_mk' => 'TI63205', 'nama_mk' => 'Pemrograman Berorientasi Objek', 'sks' => 3, 'nomor_semester' => 2],
            ['kode_mk' => 'UIN62001', 'nama_mk' => 'Al-Quran Hadis', 'sks' => 2, 'nomor_semester' => 2],
            ['kode_mk' => 'UIN62004', 'nama_mk' => 'Akhlak Tasawuf', 'sks' => 2, 'nomor_semester' => 2],

            // Semester 3
            ['kode_mk' => 'UIN62002', 'nama_mk' => 'Ilmu Tauhid', 'sks' => 2, 'nomor_semester' => 3],
            ['kode_mk' => 'TI63301', 'nama_mk' => 'Administrasi Sistem', 'sks' => 3, 'nomor_semester' => 3],
            ['kode_mk' => 'TI63302', 'nama_mk' => 'Jaringan Komputer', 'sks' => 3, 'nomor_semester' => 3],
            ['kode_mk' => 'TI63303', 'nama_mk' => 'Basis Data', 'sks' => 3, 'nomor_semester' => 3],
            ['kode_mk' => 'TI63304', 'nama_mk' => 'Interaksi Manusia Komputer', 'sks' => 3, 'nomor_semester' => 3],
            ['kode_mk' => 'TI63305', 'nama_mk' => 'Probabilitas dan Statistika', 'sks' => 3, 'nomor_semester' => 3],
            ['kode_mk' => 'TI63306', 'nama_mk' => 'Pemrograman Website', 'sks' => 3, 'nomor_semester' => 3],
            ['kode_mk' => 'TI63307', 'nama_mk' => 'Pemrograman Mobile', 'sks' => 3, 'nomor_semester' => 3],

            // Semester 4
            ['kode_mk' => 'UIN62006', 'nama_mk' => 'Kewarganegaraan', 'sks' => 2, 'nomor_semester' => 4],
            ['kode_mk' => 'TI63401', 'nama_mk' => 'Pengantar Keamanan Siber', 'sks' => 3, 'nomor_semester' => 4],
            ['kode_mk' => 'TI63402', 'nama_mk' => 'Pengalaman Pengguna (User Experience)', 'sks' => 3, 'nomor_semester' => 4],
            ['kode_mk' => 'UIN62003', 'nama_mk' => 'Fiqh', 'sks' => 2, 'nomor_semester' => 4],
            ['kode_mk' => 'UIN62008', 'nama_mk' => 'Wasathiyah Islam', 'sks' => 2, 'nomor_semester' => 4],
            ['kode_mk' => 'TI63403', 'nama_mk' => 'Pemrograman Web Berbasis Framework', 'sks' => 3, 'nomor_semester' => 4],
            ['kode_mk' => 'TI63404', 'nama_mk' => 'Pemrograman Mobile Berbasis Hybrid', 'sks' => 3, 'nomor_semester' => 4],
            ['kode_mk' => 'TI62405', 'nama_mk' => 'Jaringan Nirkabel', 'sks' => 2, 'nomor_semester' => 4],
            ['kode_mk' => 'TI63406', 'nama_mk' => 'Kecerdasan Buatan', 'sks' => 3, 'nomor_semester' => 4],

            // Semester 5
            ['kode_mk' => 'TI63501', 'nama_mk' => 'Integrasi Sistem', 'sks' => 3, 'nomor_semester' => 5],
            ['kode_mk' => 'TI63502', 'nama_mk' => 'Manajemen Keamanan Siber', 'sks' => 3, 'nomor_semester' => 5],
            ['kode_mk' => 'TI62503', 'nama_mk' => 'Metodologi Penelitian dan Pengembangan', 'sks' => 2, 'nomor_semester' => 5],
            ['kode_mk' => 'TI63504', 'nama_mk' => 'Internet of Things', 'sks' => 3, 'nomor_semester' => 5],
            ['kode_mk' => 'TI63505', 'nama_mk' => 'Cloud Computing', 'sks' => 3, 'nomor_semester' => 5],
            ['kode_mk' => 'TI63506', 'nama_mk' => 'Computer Vision', 'sks' => 3, 'nomor_semester' => 5],
            ['kode_mk' => 'TI63507', 'nama_mk' => 'Machine Learning', 'sks' => 3, 'nomor_semester' => 5],

            // Semester 6
            ['kode_mk' => 'TI63601', 'nama_mk' => 'Pengembangan Aplikasi berbasis Platform', 'sks' => 3, 'nomor_semester' => 6],
            ['kode_mk' => 'TI63602', 'nama_mk' => 'Manajemen Proyek Teknologi Informasi', 'sks' => 3, 'nomor_semester' => 6],
            ['kode_mk' => 'TI63603', 'nama_mk' => 'Software Testing', 'sks' => 3, 'nomor_semester' => 6],
            ['kode_mk' => 'TI62604', 'nama_mk' => 'Kewirausahaan', 'sks' => 2, 'nomor_semester' => 6],
            ['kode_mk' => 'TI64605', 'nama_mk' => 'PPL', 'sks' => 4, 'nomor_semester' => 6],
            ['kode_mk' => 'TI63606', 'nama_mk' => 'Proyek Perancangan Teknologi Informasi', 'sks' => 3, 'nomor_semester' => 6],
            ['kode_mk' => 'TI62607', 'nama_mk' => 'Manajemen Industri', 'sks' => 2, 'nomor_semester' => 6],

            // Semester 7 (termasuk 3 pasang mata kuliah pilihan)
            ['kode_mk' => 'UIN64017', 'nama_mk' => 'Praktikum Pengabdian Masyarakat', 'sks' => 4, 'nomor_semester' => 7],
            ['kode_mk' => 'TI63701', 'nama_mk' => 'Project Pengembangan Teknologi Informasi', 'sks' => 3, 'nomor_semester' => 7],
            ['kode_mk' => 'TI63702', 'nama_mk' => 'Forensik Digital', 'sks' => 3, 'nomor_semester' => 7, 'pilihan' => 1],
            ['kode_mk' => 'TI63703', 'nama_mk' => 'Teknologi Keamanan Siber', 'sks' => 3, 'nomor_semester' => 7, 'pilihan' => 1],
            ['kode_mk' => 'TI63704', 'nama_mk' => 'Big Data dan Analitik', 'sks' => 3, 'nomor_semester' => 7, 'pilihan' => 2],
            ['kode_mk' => 'TI63705', 'nama_mk' => 'Audit Sistem Informasi', 'sks' => 3, 'nomor_semester' => 7, 'pilihan' => 2],
            ['kode_mk' => 'TI63706', 'nama_mk' => 'IoT Framework and Platforms', 'sks' => 3, 'nomor_semester' => 7, 'pilihan' => 3],
            ['kode_mk' => 'TI63707', 'nama_mk' => 'Data Analytics for IoT', 'sks' => 3, 'nomor_semester' => 7, 'pilihan' => 3],

            // Semester 8
            ['kode_mk' => 'TI63801', 'nama_mk' => 'Skripsi', 'sks' => 6, 'nomor_semester' => 8],
        ];
    }

    public function run(): void
    {
        echo "--- SEEDER MATA KULIAH (Kurikulum TI) ---\n";

        foreach ($this->daftarKurikulum() as $mk) {
            $semesterEnum = ($mk['nomor_semester'] % 2 === 1) ? 'Ganjil' : 'Genap';

            Matakuliah::updateOrCreate(
                ['kode_mk' => $mk['kode_mk']],
                [
                    'nama_mk' => $mk['nama_mk'],
                    'sks' => $mk['sks'],
                    'semester' => $semesterEnum,
                    'nomor_semester' => $mk['nomor_semester'],
                    'is_pilihan' => isset($mk['pilihan']),
                    'kelompok_pilihan' => $mk['pilihan'] ?? null,
                ]
            );
        }

        echo '✅ ' . count($this->daftarKurikulum()) . " mata kuliah kurikulum berhasil di-seed/diupdate\n";
    }
}
