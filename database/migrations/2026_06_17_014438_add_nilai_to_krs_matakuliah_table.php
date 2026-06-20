<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('krs_matakuliah', function (Blueprint $table) {
            // Nilai huruf final untuk matkul ini PADA KRS ini, diisi sekali
            // (otomatis acak) saat dosen menyetujui KRS, lalu permanen.
            // Null artinya KRS belum disetujui sehingga nilai belum keluar.
            $table->string('nilai', 2)->nullable()->after('matakuliah_id');
        });
    }

    public function down(): void
    {
        Schema::table('krs_matakuliah', function (Blueprint $table) {
            $table->dropColumn('nilai');
        });
    }
};
