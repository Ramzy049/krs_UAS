<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('krs', function (Blueprint $table) {
            // True untuk KRS yang dibuat OTOMATIS oleh sistem sebagai
            // pengisi riwayat semester yang dilompati mahasiswa (mis. langsung
            // mengisi semester 4 tanpa pernah mengisi semester 1-3). Bukan
            // hasil pengajuan asli mahasiswa, jadi tidak dihitung di statistik
            // "total pengajuan" dan ditandai khusus di tampilan riwayat.
            $table->boolean('is_auto_generated')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('krs', function (Blueprint $table) {
            $table->dropColumn('is_auto_generated');
        });
    }
};
