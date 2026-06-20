<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use App\Models\User;
use Database\Seeders\MatakuliahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_mahasiswa_dan_dosen_render_tanpa_error_setelah_backfill(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        $this->seed(MatakuliahSeeder::class);

        $user = User::create([
            'name' => 'Dosen Render', 'email' => 'dosenrender@example.com',
            'password' => Hash::make('password'), 'role' => 'dosen',
        ]);
        $dosen = Dosen::create(['user_id' => $user->id, 'nidn' => '1122334455', 'nama_dosen' => 'Dosen Render']);

        $mhs = Mahasiswa::create([
            'nama' => 'Mahasiswa Render', 'nim' => 'RENDER001',
            'email' => 'render001@example.com', 'password' => 'password',
        ]);
        session(['mahasiswa' => [
            'id' => $mhs->id, 'nama' => $mhs->nama, 'nim' => $mhs->nim,
            'semester' => null, 'nomor_semester' => null,
        ]]);

        // Submit lompat ke semester 5 (backfill semester 1-4)
        $matkulSem5 = Matakuliah::where('nomor_semester', 5)->pluck('id')->take(3)->all();
        $resp = $this->post(route('mahasiswa.store'), [
            'dosen_id' => $dosen->id,
            'semester' => 'Ganjil',
            'nomor_semester' => 5,
            'matakuliah_ids' => $matkulSem5,
            'bukti_ukt' => UploadedFile::fake()->image('ukt.jpg'),
        ]);
        $resp->assertRedirect(route('mahasiswa.dashboard'));

        // Dashboard mahasiswa harus render OK & menampilkan riwayat backfill
        $dash = $this->get(route('mahasiswa.dashboard'));
        $dash->assertOk();
        $dash->assertSee('Semester 4');
        $dash->assertSee('Semester 1');
        $dash->assertSee('Otomatis');
        $dash->assertSee('Nilai belum keluar'); // semester 5 masih berjalan

        // Dashboard dosen + detail KRS harus render OK juga
        $this->actingAs($dosen->user);
        $this->get(route('dosen.dashboard'))->assertOk()->assertSee('NIDN: ' . $dosen->nidn);

        $krs = $mhs->fresh()->krs()->where('nomor_semester', 5)->first();
        $detail = $this->get(route('dosen.krs.detail', $krs->id));
        $detail->assertOk();
        $detail->assertSee('Otomatis');

        // Approve, lalu render ulang dashboard mahasiswa (nilai sem 5 msh kosong)
        $this->post(route('dosen.krs.approve', $krs->id));
        $dash2 = $this->get(route('mahasiswa.dashboard'));
        $dash2->assertOk();
    }
}
