<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use App\Models\Matakuliah;
use App\Models\Dosen;
use App\Models\Krs;
use App\Models\Mahasiswa;
use App\Services\RiwayatAkademikService;
use Barryvdh\DomPDF\Facade\Pdf;

class KrsController extends Controller
{
    /**
     * Halaman dashboard mahasiswa (form KRS + status + riwayat + statistik)
     */
    public function dashboard()
    {
        $mahasiswaSession = Session::get('mahasiswa');
        $mahasiswa = Mahasiswa::with(['dosen'])->find($mahasiswaSession['id']);

        // Ambil KRS terbaru mahasiswa
        $krs = $mahasiswa->krs()->with('matakuliahs')->latest()->first();

        // Cek apakah ada KRS yang sedang menunggu
        $pendingKrs = $mahasiswa->krs()->where('status', 'menunggu')->first();

        // Jika ada KRS yang menunggu, gunakan data dari KRS tersebut
        if ($pendingKrs) {
            $krs = $pendingKrs;
            $selectedSemester = $krs->semester;
            $selectedNomorSemester = $krs->nomor_semester ?? $mahasiswa->nomor_semester;
            $selectedMatakuliahs = $krs->matakuliahs->pluck('id')->toArray();
            $existingKrs = $krs;
        } else {
            $selectedSemester = $mahasiswaSession['semester'] ?? null;
            $selectedNomorSemester = $mahasiswaSession['nomor_semester'] ?? null;
            $selectedMatakuliahs = [];
            $existingKrs = null;
        }

        // Ambil semua dosen untuk dropdown
        $dosens = Dosen::all();

        // PA terkunci jika sudah pernah kirim KRS dengan status menunggu
        $paLocked = $mahasiswa->isPaLocked();

        // ==== RIWAYAT AKADEMIK (data nyata, nilai sudah permanen) ====
        $riwayatFinal = RiwayatAkademikService::buildRiwayat($mahasiswa);

        // ==== STATISTIK (IPK kumulatif berbobot SKS dari nilai nyata) ====
        $statistik = RiwayatAkademikService::statistik($mahasiswa);

        return view('mahasiswa.dashboard', compact(
            'dosens',
            'selectedSemester',
            'selectedNomorSemester',
            'selectedMatakuliahs',
            'krs',
            'existingKrs',
            'mahasiswa',
            'riwayatFinal',
            'paLocked'
        ) + [
            'totalSksDitempuh' => $statistik['total_sks_ditempuh'],
            'totalMatkulDitempuh' => $statistik['total_matkul_ditempuh'],
            'totalPengajuan' => $statistik['total_pengajuan'],
            'ipkSementara' => $statistik['ipk'],
        ]);
    }

    /**
     * Update pilihan semester di session + kembalikan payload pilihan matkul
     * (kurikulum semester ini, kelompok boleh-diulang per semester asal,
     * dan/atau pilihan acak untuk semester >8 tanpa riwayat).
     */
    public function updateSemester(Request $request)
    {
        $request->validate([
            'semester' => 'required|in:Ganjil,Genap',
            'nomor_semester' => 'required|integer|min:1|max:14',
        ]);

        if ($request->semester === 'Ganjil' && $request->nomor_semester % 2 === 0) {
            return response()->json(['error' => 'Semester Ganjil hanya bisa memilih nomor semester ganjil.'], 422);
        }
        if ($request->semester === 'Genap' && $request->nomor_semester % 2 !== 0) {
            return response()->json(['error' => 'Semester Genap hanya bisa memilih nomor semester genap.'], 422);
        }

        $mahasiswaSession = Session::get('mahasiswa');
        $mahasiswa = Mahasiswa::find($mahasiswaSession['id']);

        $mahasiswa->update([
            'semester_saat_ini' => $request->semester,
            'nomor_semester' => $request->nomor_semester,
        ]);

        Session::put('mahasiswa', array_merge($mahasiswaSession, [
            'semester' => $request->semester,
            'nomor_semester' => (int) $request->nomor_semester,
        ]));

        $payload = RiwayatAkademikService::getFormPayload($mahasiswa, (int) $request->nomor_semester);
        $json = RiwayatAkademikService::toJsonPayload($payload);

        return response()->json(array_merge([
            'success' => true,
            'semester' => $request->semester,
            'nomor_semester' => (int) $request->nomor_semester,
        ], $json));
    }

    /**
     * Simpan atau update KRS
     */
    public function store(Request $request)
    {
        $mahasiswaSession = Session::get('mahasiswa');
        $mahasiswa = Mahasiswa::find($mahasiswaSession['id']);

        $existingKrs = $mahasiswa->krs()->where('status', 'menunggu')->first();
        $paLocked = $mahasiswa->isPaLocked();

        $rules = [
            'semester' => 'required|in:Ganjil,Genap',
            'nomor_semester' => 'required|integer|min:1|max:14',
            'matakuliah_ids' => 'required|array|min:1',
            'matakuliah_ids.*' => 'exists:matakuliahs,id',
        ];

        // Dosen PA hanya wajib diisi & divalidasi kalau BELUM terkunci.
        // Kalau sudah terkunci, dropdown di form memang di-disable sehingga
        // browser tidak akan mengirim field ini sama sekali.
        if (!$paLocked) {
            $rules['dosen_id'] = 'required|exists:dosens,id';
        }

        if (!$existingKrs) {
            $rules['bukti_ukt'] = 'required|file|mimes:jpg,jpeg,png,pdf|max:2048';
        } else {
            $rules['bukti_ukt'] = 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048';
        }

        $request->validate($rules);

        if ($request->semester === 'Ganjil' && $request->nomor_semester % 2 === 0) {
            return back()->withErrors(['nomor_semester' => 'Semester Ganjil hanya bisa memilih nomor semester ganjil.'])->withInput();
        }
        if ($request->semester === 'Genap' && $request->nomor_semester % 2 !== 0) {
            return back()->withErrors(['nomor_semester' => 'Semester Genap hanya bisa memilih nomor semester genap.'])->withInput();
        }

        $nomorSemester = (int) $request->nomor_semester;

        // Validasi matkul yang dipilih benar-benar termasuk yang "sah" utk
        // semester ini (kurikulum semester ini + matkul boleh diulang dari
        // semester sebelumnya, atau untuk mode acak: matkul semester 1-8 +
        // batas total SKS) supaya tidak bisa diakali lewat form manual.
        $allowedIds = RiwayatAkademikService::getAllowedMatakuliahIds($mahasiswa, $nomorSemester);
        $tidakSah = array_diff(array_map('intval', $request->matakuliah_ids), $allowedIds);
        if (!empty($tidakSah)) {
            return back()->withErrors(['matakuliah_ids' => 'Ada mata kuliah yang dipilih tidak sesuai aturan untuk semester ini.'])->withInput();
        }

        $payload = RiwayatAkademikService::getFormPayload($mahasiswa, $nomorSemester);
        if ($payload['mode'] === 'random_fallback') {
            $totalSksDipilih = Matakuliah::whereIn('id', $request->matakuliah_ids)->sum('sks');
            if ($totalSksDipilih > RiwayatAkademikService::MAX_SKS_RANDOM) {
                return back()->withErrors(['matakuliah_ids' => 'Total SKS untuk semester ini maksimal ' . RiwayatAkademikService::MAX_SKS_RANDOM . ' SKS.'])->withInput();
            }
        }

        // Cegah dua KRS dengan nomor semester yang sama (selain KRS yang
        // memang sedang diedit/diupgrade saat ini) - kalau dibiarkan, logika
        // "semester mana yang masih berjalan vs sudah jadi masa lalu" jadi
        // tidak jelas lagi.
        $krsLainDiSemesterSama = $mahasiswa->krs()
            ->where('nomor_semester', $nomorSemester)
            ->when($existingKrs, fn ($q) => $q->where('id', '!=', $existingKrs->id))
            ->exists();
        if ($krsLainDiSemesterSama) {
            return back()->withErrors(['nomor_semester' => 'Anda sudah pernah mengajukan KRS untuk semester ini sebelumnya.'])->withInput();
        }

        $updateMahasiswa = [
            'semester_saat_ini' => $request->semester,
            'nomor_semester' => $nomorSemester,
        ];
        // Dosen PA hanya ikut diupdate kalau belum terkunci.
        if (!$paLocked) {
            $updateMahasiswa['dosen_id'] = $request->dosen_id;
        }
        $mahasiswa->update($updateMahasiswa);

        Session::put('mahasiswa', array_merge($mahasiswaSession, [
            'semester' => $request->semester,
            'nomor_semester' => $nomorSemester,
        ]));

        $filePath = null;
        if ($request->hasFile('bukti_ukt')) {
            $filePath = $request->file('bukti_ukt')->store('bukti_ukt', 'public');
        }

        if ($existingKrs) {
            $updateData = [
                'semester' => $request->semester,
                'nomor_semester' => $nomorSemester,
            ];

            if ($filePath) {
                if ($existingKrs->bukti_ukt_path && Storage::disk('public')->exists($existingKrs->bukti_ukt_path)) {
                    Storage::disk('public')->delete($existingKrs->bukti_ukt_path);
                }
                $updateData['bukti_ukt_path'] = $filePath;
            }

            $existingKrs->update($updateData);
            $existingKrs->matakuliahs()->sync($request->matakuliah_ids);
            $existingKrs->updateTotalSks();

            $message = 'KRS berhasil diperbarui!';
        } else {
            if (!$filePath) {
                return back()->withErrors(['bukti_ukt' => 'Bukti pembayaran UKT wajib diunggah.'])->withInput();
            }

            $krs = Krs::create([
                'mahasiswa_id' => $mahasiswa->id,
                'semester' => $request->semester,
                'nomor_semester' => $nomorSemester,
                'total_sks' => 0,
                'status' => 'menunggu',
                'bukti_ukt_path' => $filePath,
            ]);

            $krs->matakuliahs()->attach($request->matakuliah_ids);
            $krs->updateTotalSks();

            $message = 'KRS berhasil diajukan!';
        }

        // Mahasiswa resmi "pindah/mengajukan" ke semester $nomorSemester:
        // - semester di bawahnya yang sudah disetujui & belum dinilai
        //   sekarang dianggap selesai -> nilai difinalisasi.
        // - semester di bawahnya yang dilompati (tidak pernah diajukan sama
        //   sekali) diisi otomatis (riwayat acak) supaya riwayat masuk akal.
        // Dijalankan SETELAH KRS semester ini tersimpan final (bukan
        // sebelumnya), supaya kalau ini hasil upgrade pindah nomor semester
        // (mis. pending semester 3 diubah jadi semester 5), semester 3 ikut
        // ke-backfill dengan benar - bukan dianggap "sudah ada" karena posisi
        // lamanya belum berpindah.
        RiwayatAkademikService::prosesPerpindahanSemester($mahasiswa, $nomorSemester);

        return redirect()->route('mahasiswa.dashboard')->with('success', $message);
    }

    /**
     * Cetak KRS dalam format PDF
     */
    public function cetakKrs()
    {
        $mahasiswaSession = Session::get('mahasiswa');
        $mahasiswa = Mahasiswa::with(['dosen'])->find($mahasiswaSession['id']);

        $krs = $mahasiswa->krs()->with('matakuliahs')->where('status', 'disetujui')->latest()->first();

        if (!$krs) {
            return redirect()->route('mahasiswa.dashboard')
                ->with('error', 'Tidak ada KRS yang disetujui untuk dicetak.');
        }

        $data = [
            'krs' => $krs,
            'mahasiswa' => $mahasiswa,
            'tanggal_cetak' => now()->translatedFormat('d F Y H:i'),
        ];

        $pdf = Pdf::loadView('pdf.krs', $data);
        $pdf->setPaper('A4', 'portrait');

        return $pdf->download('KRS_' . $mahasiswa->nim . '_' . $krs->semester . '.pdf');
    }
}
