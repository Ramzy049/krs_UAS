<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Krs extends Model
{
    protected $fillable = ['mahasiswa_id', 'semester', 'nomor_semester', 'total_sks', 'status', 'bukti_ukt_path', 'is_auto_generated'];

    protected $casts = [
        'total_sks' => 'integer',
        'nomor_semester' => 'integer',
        'is_auto_generated' => 'boolean',
    ];

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(Mahasiswa::class);
    }

    public function matakuliahs(): BelongsToMany
    {
        return $this->belongsToMany(Matakuliah::class, 'krs_matakuliah')->withPivot('nilai')->withTimestamps();
    }

    public function updateTotalSks()
    {
        $total = $this->matakuliahs()->sum('sks');
        $this->update(['total_sks' => $total]);
    }

    public function isEditable()
    {
        return $this->status === 'menunggu';
    }

    /**
     * Apakah KRS ini sudah disetujui DAN semua matkul-nya sudah punya nilai
     * permanen (artinya proses penilaian otomatis sudah selesai dijalankan).
     */
    public function sudahDinilai(): bool
    {
        if ($this->status !== 'disetujui') {
            return false;
        }
        return $this->matakuliahs->isNotEmpty()
            && $this->matakuliahs->every(fn ($mk) => !empty($mk->pivot->nilai));
    }
}