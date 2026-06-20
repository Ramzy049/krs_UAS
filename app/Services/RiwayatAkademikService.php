<?php

namespace App\Services;

use App\Models\Krs;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use Illuminate\Support\Collection;

/**
 * Pusat logika riwayat akademik & aturan "boleh mengulang".
 *
 * Dulu nilai mahasiswa di-generate acak setiap kali halaman di-load (lihat
 * generateNilaiRandom() versi lama di KrsController/DosenController) dan
 * TIDAK PERNAH disimpan, sehingga nilai seorang mahasiswa bisa berubah
 * sendiri setiap refresh. Sekarang nilai dibuat sekali (acak) saat dosen
 * menyetujui KRS, lalu disimpan permanen di kolom krs_matakuliah.nilai.
 */
class RiwayatAkademikService
{
    /** Bobot nilai (skala 4.00), dipakai untuk hitung IPK. */
    public const BOBOT = [
        'A'  => 4.00,
        'B+' => 3.50,
        'B'  => 3.00,
        'C+' => 2.50,
        'C'  => 2.00,
        'D'  => 1.00,
        'E'  => 0.00,
    ];

    /**
     * Sebaran probabilitas nilai acak (total harus 100). Mudah diubah kalau
     * mau distribusi yang lebih ketat/longgar.
     */
    private const BOBOT_ACAK = [
        'A'  => 18,
        'B+' => 22,
        'B'  => 25,
        'C+' => 12,
        'C'  => 10,
        'D'  => 8,
        'E'  => 5,
    ];

    /**
     * Nilai yang membuat matkul "boleh diulang" sesuai aturan:
     * E = sangat wajib, D = sangat disarankan, C/C+ = boleh diulang,
     * B = oke (opsional). B+ dan A TIDAK boleh diulang.
     */
    private const RETAKE_INFO = [
        'E'  => ['label' => 'Sangat Wajib Diulang', 'tone' => 'red'],
        'D'  => ['label' => 'Sangat Disarankan Diulang', 'tone' => 'orange'],
        'C'  => ['label' => 'Boleh Diulang', 'tone' => 'amber'],
        'C+' => ['label' => 'Boleh Diulang', 'tone' => 'amber'],
        'B'  => ['label' => 'Boleh Diulang (Opsional)', 'tone' => 'blue'],
    ];

    /** Maks total SKS untuk pilihan acak di semester > 8 tanpa riwayat. */
    public const MAX_SKS_RANDOM = 23;

    public static function generateNilaiRandom(): string
    {
        $total = array_sum(self::BOBOT_ACAK);
        $rand = random_int(1, $total);
        $kumulatif = 0;
        foreach (self::BOBOT_ACAK as $nilai => $bobotAcak) {
            $kumulatif += $bobotAcak;
            if ($rand <= $kumulatif) {
                return $nilai;
            }
        }
        return 'B';
    }

    public static function bobotNilai(?string $nilai): float
    {
        return self::BOBOT[$nilai] ?? 0.0;
    }

    public static function isRetakeEligible(?string $nilai): bool
    {
        return $nilai !== null && array_key_exists($nilai, self::RETAKE_INFO);
    }

    public static function retakeInfo(string $nilai): array
    {
        return self::RETAKE_INFO[$nilai] ?? ['label' => '', 'tone' => 'gray'];
    }

    /**
     * Dipanggil saat dosen menyetujui KRS: kasih & SIMPAN nilai acak utk
     * setiap matkul yang ada di KRS ini (sekali saja, lalu permanen).
     */
    public static function finalisasiNilaiKrs(Krs $krs): void
    {
        foreach ($krs->matakuliahs as $mk) {
            $nilai = self::generateNilaiRandom();
            $krs->matakuliahs()->updateExistingPivot($mk->id, ['nilai' => $nilai]);
        }
    }

    public static function hasRiwayat(Mahasiswa $mahasiswa): bool
    {
        return $mahasiswa->krs()->where('status', 'disetujui')->exists();
    }

    /**
     * Ambil nilai TERBARU (attempt paling akhir yang disetujui) untuk setiap
     * matkul yang pernah ditempuh mahasiswa ini, dari SEMUA semester.
     * key = matakuliah_id, value = ['matakuliah' => Matakuliah, 'nilai' => string, 'krs' => Krs]
     */
    public static function nilaiTerbaruSemuaMatkul(Mahasiswa $mahasiswa): Collection
    {
        $riwayat = [];

        $krsDisetujui = $mahasiswa->krs()
            ->where('status', 'disetujui')
            ->with('matakuliahs')
            ->orderBy('created_at')
            ->get();

        foreach ($krsDisetujui as $krs) {
            foreach ($krs->matakuliahs as $mk) {
                if (empty($mk->pivot->nilai)) {
                    continue;
                }
                // Diurutkan ascending by created_at, jadi penulisan terakhir
                // di key yang sama = attempt paling baru (replace yang lama).
                $riwayat[$mk->id] = [
                    'matakuliah' => $mk,
                    'nilai' => $mk->pivot->nilai,
                    'krs' => $krs,
                ];
            }
        }

        return collect($riwayat);
    }

    /**
     * Daftar matkul yang BOLEH DIULANG, dikelompokkan per nomor semester
     * asalnya. Hanya mempertimbangkan matkul dengan nomor_semester di bawah
     * $batasNomorSemesterEksklusif (mis. mahasiswa di semester 6 -> matkul
     * semester 1-5 saja yang relevan untuk diulang).
     */
    public static function matkulBolehDiulang(Mahasiswa $mahasiswa, int $batasNomorSemesterEksklusif): Collection
    {
        return self::nilaiTerbaruSemuaMatkul($mahasiswa)
            ->filter(function ($a) use ($batasNomorSemesterEksklusif) {
                $nomor = $a['matakuliah']->nomor_semester;
                return $nomor !== null && $nomor < $batasNomorSemesterEksklusif;
            })
            ->filter(fn ($a) => self::isRetakeEligible($a['nilai']))
            ->map(function ($a) {
                $info = self::retakeInfo($a['nilai']);
                return [
                    'matakuliah' => $a['matakuliah'],
                    'nilai' => $a['nilai'],
                    'label' => $info['label'],
                    'tone' => $info['tone'],
                ];
            })
            ->groupBy(fn ($a) => $a['matakuliah']->nomor_semester)
            ->sortKeys();
    }

    /**
     * Acak SATU semester resmi (1-8) untuk keperluan backfill riwayat
     * semester yang dilompati. Beda dari pilihanAcakSemesterAtas() yang
     * mengambil pool campuran semua semester - ini hanya dari kurikulum
     * resmi semester itu sendiri, dibatasi MAX_SKS_RANDOM SKS juga.
     */
    private static function acakMatkulSatuSemester(int $nomorSemester, int $maxSks = self::MAX_SKS_RANDOM): Collection
    {
        $hasil = collect();
        $totalSks = 0;

        $pool = Matakuliah::where('nomor_semester', $nomorSemester)->get()->shuffle();
        foreach ($pool as $mk) {
            if ($totalSks + $mk->sks > $maxSks) {
                continue;
            }
            $hasil->push($mk);
            $totalSks += $mk->sks;
        }

        // Kalau semester itu cuma punya 1 matkul besar yang melebihi batas
        // (kasus ekstrem), tetap ambil 1 supaya semester tidak kosong total.
        if ($hasil->isEmpty() && $pool->isNotEmpty()) {
            $hasil->push($pool->first());
        }

        return $hasil;
    }

    /**
     * Buat KRS otomatis (status disetujui, nilai langsung final) untuk SATU
     * nomor semester yang dilompati mahasiswa (tidak pernah diajukan sama
     * sekali). Dipakai oleh prosesPerpindahanSemester().
     */
    private static function backfillSemester(Mahasiswa $mahasiswa, int $nomorSemester): void
    {
        $semesterEnum = $nomorSemester % 2 === 1 ? 'Ganjil' : 'Genap';
        $matkulTerpilih = self::acakMatkulSatuSemester($nomorSemester);

        $krs = Krs::create([
            'mahasiswa_id' => $mahasiswa->id,
            'semester' => $semesterEnum,
            'nomor_semester' => $nomorSemester,
            'total_sks' => 0,
            'status' => 'disetujui',
            'is_auto_generated' => true,
        ]);

        $krs->matakuliahs()->attach($matkulTerpilih->pluck('id'));
        $krs->updateTotalSks();

        self::finalisasiNilaiKrs($krs);
    }

    /**
     * Dipanggil setiap kali mahasiswa MENGAJUKAN (submit/upgrade) KRS untuk
     * nomor semester $nomorSemesterBaru. Melakukan dua hal sekaligus:
     *
     * 1. Semester-semester di bawahnya yang statusnya sudah disetujui tapi
     *    belum punya nilai (artinya itu dulu adalah "semester berjalan")
     *    sekarang dianggap sudah jadi masa lalu -> nilai difinalisasi.
     * 2. Semester di bawahnya yang TIDAK PERNAH diajukan sama sekali
     *    (mahasiswa lompat langsung ke semester tinggi) -> dibuatkan KRS
     *    otomatis (riwayat acak) supaya riwayat akademik masuk akal.
     *
     * Nilai/KRS milik semester $nomorSemesterBaru itu sendiri TIDAK disentuh
     * di sini - itu baru akan difinalisasi nanti, saat mahasiswa lanjut
     * mengajukan semester yang lebih tinggi lagi dari ini.
     */
    public static function prosesPerpindahanSemester(Mahasiswa $mahasiswa, int $nomorSemesterBaru): void
    {
        // 1) Finalisasi nilai KRS disetujui yang nomor semesternya lebih
        //    rendah dari semester baru ini dan belum pernah dinilai.
        $krsMasaLalu = $mahasiswa->krs()
            ->where('status', 'disetujui')
            ->where('nomor_semester', '<', $nomorSemesterBaru)
            ->with('matakuliahs')
            ->get();

        foreach ($krsMasaLalu as $krs) {
            if (!$krs->sudahDinilai()) {
                self::finalisasiNilaiKrs($krs);
            }
        }

        // 2) Backfill semester yang dilompati (tidak punya KRS sama sekali).
        //    Dibatasi sampai BATAS_KURIKULUM karena di atas itu tidak ada
        //    matkul resmi untuk diisikan.
        $batasAtas = min($nomorSemesterBaru - 1, Matakuliah::BATAS_KURIKULUM);
        if ($batasAtas < 1) {
            return;
        }

        $semesterYangSudahAda = $mahasiswa->krs()
            ->whereNotNull('nomor_semester')
            ->pluck('nomor_semester')
            ->unique();

        for ($n = 1; $n <= $batasAtas; $n++) {
            if ($semesterYangSudahAda->contains($n)) {
                continue;
            }
            self::backfillSemester($mahasiswa, $n);
        }
    }

    /**
     * Pilihan ACAK untuk semester > 8 ketika mahasiswa BELUM punya riwayat
     * sama sekali (belum pernah ada KRS yang disetujui). Diacak ulang setiap
     * kali dipanggil (tidak ada caching) sesuai permintaan supaya tidak
     * monoton, dibatasi maksimal MAX_SKS_RANDOM SKS. Matkul yang sudah
     * dipilih di KRS pending yang sedang diedit (jika ada) tetap disertakan
     * supaya tidak hilang dari tampilan saat form dibuka ulang.
     */
    public static function pilihanAcakSemesterAtas(?Krs $existingPendingKrs, int $maxSks = self::MAX_SKS_RANDOM): Collection
    {
        $hasil = collect();
        $totalSks = 0;

        if ($existingPendingKrs) {
            foreach ($existingPendingKrs->matakuliahs as $mk) {
                if ($totalSks + $mk->sks > $maxSks) {
                    continue;
                }
                $hasil->put($mk->id, $mk);
                $totalSks += $mk->sks;
            }
        }

        $pool = Matakuliah::where('nomor_semester', '<=', Matakuliah::BATAS_KURIKULUM)
            ->get()
            ->shuffle();

        foreach ($pool as $mk) {
            if ($hasil->has($mk->id)) {
                continue;
            }
            if ($totalSks + $mk->sks > $maxSks) {
                continue;
            }
            $hasil->put($mk->id, $mk);
            $totalSks += $mk->sks;
        }

        return $hasil->values()->sortBy('kode_mk')->values();
    }

    /**
     * Payload utama untuk form pilih matkul, dipakai bersama oleh dashboard()
     * (render awal halaman) dan updateSemester() (AJAX) supaya logikanya
     * konsisten di satu tempat saja.
     */
    public static function getFormPayload(Mahasiswa $mahasiswa, int $nomorSemester): array
    {
        $payload = [
            'mode' => 'kurikulum',
            'current_courses' => collect(),
            'retake_groups' => collect(),
            'random_courses' => collect(),
            'max_sks_random' => self::MAX_SKS_RANDOM,
        ];

        if ($nomorSemester <= Matakuliah::BATAS_KURIKULUM) {
            $payload['current_courses'] = Matakuliah::getMatakuliahByNomorSemester($nomorSemester);
            $payload['retake_groups'] = self::matkulBolehDiulang($mahasiswa, $nomorSemester);
            return $payload;
        }

        // Semester > 8: tidak ada matkul kurikulum baru.
        if (self::hasRiwayat($mahasiswa)) {
            $payload['retake_groups'] = self::matkulBolehDiulang($mahasiswa, Matakuliah::BATAS_KURIKULUM + 1);
            return $payload;
        }

        // Belum punya riwayat sama sekali -> fallback acak.
        $payload['mode'] = 'random_fallback';
        $payload['random_courses'] = self::pilihanAcakSemesterAtas($mahasiswa->getPendingKrs());
        return $payload;
    }

    /**
     * Daftar ID matakuliah yang SAH dipilih untuk semester ini (dipakai utk
     * validasi server-side saat store(), supaya tidak bisa diakali via form
     * manual). Untuk mode random_fallback validasinya lebih longgar (semua
     * matkul semester 1-8 dianggap sah, batas SKS dicek terpisah) karena
     * daftar acak memang berubah setiap request sehingga tidak bisa dicocokkan
     * persis dengan apa yang tadinya ditampilkan ke mahasiswa.
     */
    public static function getAllowedMatakuliahIds(Mahasiswa $mahasiswa, int $nomorSemester): array
    {
        $payload = self::getFormPayload($mahasiswa, $nomorSemester);

        if ($payload['mode'] === 'random_fallback') {
            return Matakuliah::where('nomor_semester', '<=', Matakuliah::BATAS_KURIKULUM)->pluck('id')->all();
        }

        $ids = $payload['current_courses']->pluck('id')->all();
        foreach ($payload['retake_groups'] as $group) {
            foreach ($group as $item) {
                $ids[] = $item['matakuliah']->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Bangun riwayat akademik (list per semester, nyata dari database, tidak
     * ada lagi data karangan/acak-tiap-reload) untuk ditampilkan di dashboard.
     */
    public static function buildRiwayat(Mahasiswa $mahasiswa): Collection
    {
        return $mahasiswa->krs()
            ->with('matakuliahs')
            ->orderByDesc('nomor_semester')
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Krs $krs) {
                $sudahDinilai = $krs->sudahDinilai();

                $totalBobot = 0;
                $totalSks = 0;
                foreach ($krs->matakuliahs as $mk) {
                    $totalSks += $mk->sks;
                    if ($sudahDinilai) {
                        $totalBobot += $mk->sks * self::bobotNilai($mk->pivot->nilai);
                    }
                }
                $ipk = ($sudahDinilai && $totalSks > 0) ? round($totalBobot / $totalSks, 2) : 0;

                return [
                    'krs' => $krs,
                    'nomor_semester' => $krs->nomor_semester,
                    'semester' => $krs->semester,
                    'tahun' => $krs->created_at->year,
                    'status' => $krs->status,
                    'is_auto_generated' => $krs->is_auto_generated,
                    'sudah_dinilai' => $sudahDinilai,
                    'total_sks' => $krs->total_sks,
                    'ipk' => $ipk,
                    'matakuliahs' => $krs->matakuliahs,
                ];
            });
    }

    /**
     * Ubah payload internal (berisi Collection model) menjadi struktur array
     * polos yang siap di-JSON-kan, dipakai BERSAMA oleh render awal halaman
     * (lewat @json di Blade) dan endpoint AJAX updateSemester(), supaya
     * keduanya selalu konsisten (satu sumber kebenaran, tidak dobel logic).
     */
    public static function toJsonPayload(array $payload): array
    {
        return [
            'mode' => $payload['mode'],
            'current_courses' => $payload['current_courses']->values(),
            'retake_groups' => $payload['retake_groups']->map(function ($group, $nomor) {
                return [
                    'nomor_semester' => $nomor,
                    'items' => collect($group)->map(fn ($item) => [
                        'matakuliah' => $item['matakuliah'],
                        'nilai' => $item['nilai'],
                        'label' => $item['label'],
                        'tone' => $item['tone'],
                    ])->values(),
                ];
            })->values(),
            'random_courses' => $payload['random_courses']->values(),
            'max_sks_random' => $payload['max_sks_random'],
        ];
    }

    /**
     * Statistik kumulatif (IPK keseluruhan berbobot SKS, bukan rata-rata IPK
     * per semester yang dulu dipakai - itu salah secara matematis kalau SKS
     * tiap semester beda). Berdasarkan nilai TERBARU per matkul (attempt
     * terakhir yang menang kalau pernah diulang).
     */
    public static function statistik(Mahasiswa $mahasiswa): array
    {
        $nilaiTerbaru = self::nilaiTerbaruSemuaMatkul($mahasiswa);

        $totalSks = $nilaiTerbaru->sum(fn ($a) => $a['matakuliah']->sks);
        $totalBobot = $nilaiTerbaru->sum(fn ($a) => $a['matakuliah']->sks * self::bobotNilai($a['nilai']));
        $ipk = $totalSks > 0 ? round($totalBobot / $totalSks, 2) : 0;

        return [
            'total_sks_ditempuh' => $totalSks,
            'total_matkul_ditempuh' => $nilaiTerbaru->count(),
            'total_pengajuan' => $mahasiswa->krs()->count(),
            'ipk' => $ipk,
        ];
    }
}
