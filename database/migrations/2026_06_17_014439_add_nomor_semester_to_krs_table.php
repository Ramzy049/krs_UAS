<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('krs', function (Blueprint $table) {
            // Disimpan di KRS itu sendiri (bukan hanya di mahasiswas) supaya
            // riwayat KRS lama tidak ikut berubah saat mahasiswa pindah ke
            // semester baru. mahasiswas.nomor_semester tetap dipakai sebagai
            // "semester aktif yang sedang dipilih saat ini" di form.
            $table->unsignedTinyInteger('nomor_semester')->nullable()->after('semester');
        });
    }

    public function down(): void
    {
        Schema::table('krs', function (Blueprint $table) {
            $table->dropColumn('nomor_semester');
        });
    }
};
