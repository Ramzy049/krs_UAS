<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matakuliahs', function (Blueprint $table) {
            // Nomor semester asli sesuai kurikulum (1-8). Sebelumnya hanya ada
            // enum Ganjil/Genap sehingga matkul yang sama dipakai berulang
            // untuk semua semester ganjil/genap (itu sebabnya selalu monoton).
            $table->unsignedTinyInteger('nomor_semester')->nullable()->after('semester');

            // Penanda mata kuliah pilihan (semester 7) & kelompok pasangannya,
            // dipakai untuk label di UI saja (tidak memaksa pemilihan berpasangan).
            $table->boolean('is_pilihan')->default(false)->after('nomor_semester');
            $table->unsignedTinyInteger('kelompok_pilihan')->nullable()->after('is_pilihan');
        });
    }

    public function down(): void
    {
        Schema::table('matakuliahs', function (Blueprint $table) {
            $table->dropColumn(['nomor_semester', 'is_pilihan', 'kelompok_pilihan']);
        });
    }
};
