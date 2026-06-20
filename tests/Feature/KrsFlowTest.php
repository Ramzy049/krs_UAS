<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Krs;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use App\Models\User;
use App\Services\RiwayatAkademikService;
use Database\Seeders\MatakuliahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class KrsFlowTest extends TestCase
{
    use RefreshDatabase;

    private Dosen $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        $this->seed(MatakuliahSeeder::class);

        $user = User::create([
            'name' => 'Dosen Uji',
            'email' => 'dosenuji@example.com',
            'password' => Hash::make('password'),
            'role' => 'dosen',
        ]);
        $this->dosen = Dosen::create([
            'user_id' => $user->id,
            'nidn' => '0000000001',
            'nama_dosen' => 'Dosen Uji',
        ]);
    }

    private function loginSebagaiMahasiswa(Mahasiswa $mhs): void
    {
        session(['mahasiswa' => [
            'id' => $mhs->id,
            'nama' => $mhs->nama,
            'nim' => $mhs->nim,
            'semester' => $mhs->semester_saat_ini,
            'nomor_semester' => $mhs->nomor_semester,
        ]]);
    }

    private function submitKrs(int $nomorSemester, array $matkulIds, ?Dosen $dosen = null): \Illuminate\Testing\TestResponse
    {
        $semester = $nomorSemester % 2 === 1 ? 'Ganjil' : 'Genap';
        $file = UploadedFile::fake()->image('ukt.jpg');
        return $this->post(route('mahasiswa.store'), [
            'dosen_id' => ($dosen ?? $this->dosen)->id,
            'semester' => $semester,
            'nomor_semester' => $nomorSemester,
            'matakuliah_ids' => $matkulIds,
            'bukti_ukt' => $file,
        ]);
    }

    /**
     * POIN 1: nilai TIDAK boleh langsung muncul begitu dosen approve.
     * Semester yang baru saja diajukan/disetujui masih dianggap "berjalan"
     * sampai mahasiswa lanjut mengajukan semester yang lebih tinggi.
     */
    public function test_nilai_tidak_muncul_langsung_setelah_disetujui_dosen(): void
    {
        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Semester Berjalan',
            'nim' => 'HTTP0001',
            'email' => 'http0001@example.com',
            'password' => 'password',
        ]);
        $this->loginSebagaiMahasiswa($mhs);

        $matkulIds = Matakuliah::where('nomor_semester', 3)->pluck('id')->take(3)->all();
        $this->submitKrs(3, $matkulIds)->assertRedirect(route('mahasiswa.dashboard'));

        $krs = $mhs->krs()->latest()->first();
        $this->assertSame('menunggu', $krs->status);

        $this->actingAs($this->dosen->user);
        $this->post(route('dosen.krs.approve', $krs->id))->assertRedirect(route('dosen.dashboard'));

        $krs->refresh();
        $this->assertSame('disetujui', $krs->status, 'status harus disetujui');

        $nilaiSemuaMatkul = $krs->matakuliahs->pluck('pivot.nilai')->filter()->all();
        $this->assertEmpty($nilaiSemuaMatkul, 'POIN 1: nilai TIDAK BOLEH muncul walau sudah disetujui, karena semester ini masih berjalan');
        $this->assertFalse($krs->sudahDinilai());

        $riwayat = RiwayatAkademikService::buildRiwayat($mhs->fresh())->firstWhere('nomor_semester', 3);
        $this->assertFalse($riwayat['sudah_dinilai']);
        $this->assertEquals(0, $riwayat['ipk'], 'IPK belum boleh dihitung selama semester masih berjalan');
    }

    /**
     * POIN 1 (lanjutan) + inti logika: nilai semester lama baru difinalisasi
     * begitu mahasiswa mengajukan KRS semester yang lebih tinggi.
     */
    public function test_nilai_difinalisasi_saat_mahasiswa_lanjut_ke_semester_berikutnya(): void
    {
        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Lanjut Semester',
            'nim' => 'HTTP0002',
            'email' => 'http0002@example.com',
            'password' => 'password',
        ]);
        $this->loginSebagaiMahasiswa($mhs);

        // Submit & setujui semester 3 dulu
        $matkulSem3 = Matakuliah::where('nomor_semester', 3)->pluck('id')->take(3)->all();
        $this->submitKrs(3, $matkulSem3);
        $krsSem3 = $mhs->krs()->latest()->first();
        $this->actingAs($this->dosen->user);
        $this->post(route('dosen.krs.approve', $krsSem3->id));
        $krsSem3->refresh();
        $this->assertFalse($krsSem3->sudahDinilai(), 'sebelum lanjut semester, nilai semester 3 masih kosong');

        // PA harus terbuka lagi karena tidak ada KRS pending
        $this->assertFalse($mhs->fresh()->isPaLocked());

        // Sekarang mahasiswa mengajukan semester 4 (lanjut)
        $this->loginSebagaiMahasiswa($mhs->fresh());
        $matkulSem4 = Matakuliah::where('nomor_semester', 4)->pluck('id')->take(3)->all();
        $this->submitKrs(4, $matkulSem4)->assertRedirect(route('mahasiswa.dashboard'));

        // Semester 3 SEKARANG harus sudah final nilainya
        $krsSem3->refresh();
        $this->assertTrue($krsSem3->sudahDinilai(), 'POIN 1: nilai semester 3 baru final setelah mahasiswa lanjut ke semester 4');
        $nilaiPanggilan1 = $krsSem3->matakuliahs->pluck('pivot.nilai', 'id')->all();

        // Semester 4 (yang baru saja diajukan) BELUM boleh punya nilai
        $krsSem4 = $mhs->fresh()->krs()->where('nomor_semester', 4)->first();
        $this->assertFalse($krsSem4->sudahDinilai(), 'semester 4 baru diajukan, belum boleh ada nilai');

        // Nilai semester 3 harus permanen (tidak berubah lagi walau dipanggil ulang)
        $nilaiPanggilan2 = Krs::find($krsSem3->id)->matakuliahs->pluck('pivot.nilai', 'id')->all();
        $this->assertSame($nilaiPanggilan1, $nilaiPanggilan2, 'nilai tidak boleh berubah lagi setelah difinalisasi');
    }

    /**
     * POIN 2: mengajukan KRS langsung di semester N (N>1) tanpa pernah
     * mengisi semester sebelumnya harus otomatis mengisi riwayat akademik
     * semester 1..N-1 dengan data acak (status lulus/disetujui, nilai,
     * IPK, total SKS) - bukan kosong.
     */
    public function test_backfill_otomatis_riwayat_saat_lompat_semester(): void
    {
        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Lompat ke Semester 4',
            'nim' => 'HTTP0003',
            'email' => 'http0003@example.com',
            'password' => 'password',
        ]);
        $this->loginSebagaiMahasiswa($mhs);

        $this->assertFalse(RiwayatAkademikService::hasRiwayat($mhs), 'belum ada riwayat sama sekali sebelum submit');

        $matkulSem4 = Matakuliah::where('nomor_semester', 4)->pluck('id')->take(3)->all();
        $this->submitKrs(4, $matkulSem4)->assertRedirect(route('mahasiswa.dashboard'));

        $mhs->refresh();
        $riwayat = RiwayatAkademikService::buildRiwayat($mhs);

        // Semester 1, 2, 3 harus otomatis terisi (backfill)
        foreach ([1, 2, 3] as $n) {
            $r = $riwayat->firstWhere('nomor_semester', $n);
            $this->assertNotNull($r, "POIN 2: semester $n harus otomatis terisi di riwayat akademik");
            $this->assertSame('disetujui', $r['status']);
            $this->assertTrue($r['is_auto_generated'], "semester $n harus ditandai otomatis");
            $this->assertTrue($r['sudah_dinilai'], "semester $n harus sudah final nilainya (dianggap sudah lulus)");
            $this->assertGreaterThan(0, $r['total_sks'], "semester $n harus punya SKS");
            $this->assertGreaterThan(0, $r['ipk'], "semester $n harus punya IPK");
            $this->assertLessThanOrEqual(
                RiwayatAkademikService::MAX_SKS_RANDOM,
                $r['total_sks'],
                "SKS backfill semester $n tidak boleh melebihi batas maksimal"
            );
        }

        // Semester 4 (yang benar2 diajukan mahasiswa) TIDAK auto-generated & belum ada nilai
        $r4 = $riwayat->firstWhere('nomor_semester', 4);
        $this->assertFalse($r4['is_auto_generated']);
        $this->assertFalse($r4['sudah_dinilai']);
        $this->assertSame('menunggu', $r4['status']);

        // total_pengajuan di statistik HANYA menghitung yg benar2 diajukan (1), bukan 4 (termasuk backfill)
        $statistik = RiwayatAkademikService::statistik($mhs);
        $this->assertSame(1, $statistik['total_pengajuan'], 'KRS hasil backfill otomatis tidak dihitung sebagai pengajuan asli mahasiswa');
    }

    public function test_pa_terkunci_selama_krs_menunggu_dan_terbuka_lagi_setelah_disetujui(): void
    {
        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Uji PA',
            'nim' => 'HTTP0004',
            'email' => 'http0004@example.com',
            'password' => 'password',
        ]);
        $this->loginSebagaiMahasiswa($mhs);

        $this->assertFalse($mhs->isPaLocked());

        $matkulIds = Matakuliah::where('nomor_semester', 1)->pluck('id')->take(2)->all();
        $this->submitKrs(1, $matkulIds);

        $this->assertTrue($mhs->fresh()->isPaLocked(), 'POIN sebelumnya: PA harus terkunci selama KRS menunggu');

        $dosenLain = Dosen::create([
            'user_id' => User::create([
                'name' => 'Dosen Lain', 'email' => 'dosenlain@example.com',
                'password' => Hash::make('password'), 'role' => 'dosen',
            ])->id,
            'nidn' => '0000000002',
            'nama_dosen' => 'Dosen Lain',
        ]);

        // Mencoba menyelipkan dosen lain saat terkunci -> harus diabaikan
        $this->loginSebagaiMahasiswa($mhs->fresh());
        $this->submitKrs(1, $matkulIds, $dosenLain);
        $this->assertEquals($this->dosen->id, $mhs->fresh()->dosen_id, 'dosen PA tidak boleh berubah saat terkunci');

        $krs = $mhs->fresh()->krs()->latest()->first();
        $this->actingAs($this->dosen->user);
        $this->post(route('dosen.krs.approve', $krs->id));

        $this->assertFalse($mhs->fresh()->isPaLocked(), 'PA harus terbuka lagi setelah tidak ada KRS yang menunggu');
    }

    public function test_semester_diatas_8_tanpa_riwayat_pakai_random_fallback_maks_23_sks(): void
    {
        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Lompat Semester',
            'nim' => 'HTTP0005',
            'email' => 'http0005@example.com',
            'password' => 'password',
        ]);
        $this->loginSebagaiMahasiswa($mhs);

        $resp = $this->postJson(route('mahasiswa.update-semester'), [
            'semester' => 'Ganjil',
            'nomor_semester' => 11,
        ]);
        $resp->assertOk();
        $resp->assertJsonPath('mode', 'random_fallback');
        $totalSks = collect($resp->json('random_courses'))->sum('sks');
        $this->assertLessThanOrEqual(23, $totalSks);
        $this->assertGreaterThan(0, $totalSks);

        $ids = collect($resp->json('random_courses'))->pluck('id')->all();
        $this->submitKrs(11, $ids)->assertRedirect(route('mahasiswa.dashboard'));

        $mhs->refresh();
        $krs = $mhs->krs()->where('nomor_semester', 11)->first();
        $this->assertSame(11, $krs->nomor_semester);
        $this->assertSame(count($ids), $krs->matakuliahs->count());

        // Backfill semester 1-8 (dibatasi BATAS_KURIKULUM) harus jalan juga utk lompatan ke semester >8
        $riwayat = RiwayatAkademikService::buildRiwayat($mhs);
        foreach (range(1, 8) as $n) {
            $this->assertNotNull($riwayat->firstWhere('nomor_semester', $n), "semester $n harus ikut ke-backfill");
        }
    }

    public function test_matkul_diluar_aturan_ditolak_server(): void
    {
        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Coba Akali',
            'nim' => 'HTTP0006',
            'email' => 'http0006@example.com',
            'password' => 'password',
        ]);
        $this->loginSebagaiMahasiswa($mhs);

        $idTidakSah = Matakuliah::where('nomor_semester', 5)->first()->id;
        $idSah = Matakuliah::where('nomor_semester', 4)->first()->id;

        $this->submitKrs(4, [$idSah, $idTidakSah])
            ->assertSessionHasErrors('matakuliah_ids');
        $this->assertDatabaseCount('krs', 0);
    }

    public function test_tidak_bisa_submit_dua_kali_untuk_semester_yang_sama(): void
    {
        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Duplikat Semester',
            'nim' => 'HTTP0007',
            'email' => 'http0007@example.com',
            'password' => 'password',
        ]);
        $this->loginSebagaiMahasiswa($mhs);

        $matkulIds = Matakuliah::where('nomor_semester', 2)->pluck('id')->take(2)->all();
        $this->submitKrs(2, $matkulIds)->assertRedirect(route('mahasiswa.dashboard'));

        $krs = $mhs->fresh()->krs()->latest()->first();
        $this->actingAs($this->dosen->user);
        $this->post(route('dosen.krs.approve', $krs->id));

        // Coba submit lagi utk semester 2 yang sama (sudah disetujui) -> harus ditolak
        $this->loginSebagaiMahasiswa($mhs->fresh());
        $this->submitKrs(2, $matkulIds)->assertSessionHasErrors('nomor_semester');
    }

    /**
     * POIN 3: NIDN dosen harus tampil di dashboard dosen, di bawah nama dosen.
     */
    public function test_nidn_tampil_di_dashboard_dosen(): void
    {
        $this->actingAs($this->dosen->user);
        $response = $this->get(route('dosen.dashboard'));
        $response->assertOk();
        $response->assertSee($this->dosen->nama_dosen);
        $response->assertSee('NIDN: ' . $this->dosen->nidn);
    }
}
