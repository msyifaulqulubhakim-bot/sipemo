<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\PeriodeHistory;
use App\Models\PeriodePenyusunan;
use App\Models\PublicationModul;
use App\Models\TahapPenyusunan;
use App\Models\User;
use App\Services\PeriodeArchivingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PeriodeManagementAndArchivingTest extends TestCase
{
    use DatabaseTransactions;

    private function createActivePeriodeWithFourTahaps(string $nama = 'Periode Uji Coba'): array
    {
        DB::table('periode_penyusunans')->where('status', 'active')->update(['status' => 'draft']);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => $nama,
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->addDays(20)->toDateString(),
            'status' => 'active',
        ]);

        $descriptions = [
            1 => 'Penyusunan modul 1-2',
            2 => 'Penyusunan modul 3-4',
            3 => 'Penyusunan modul 5',
            4 => 'Penyusunan modul 6',
        ];

        $tahaps = [];
        for ($i = 1; $i <= 4; $i++) {
            $tahaps[$i] = TahapPenyusunan::create([
                'periode_id' => $periode->id,
                'tahap' => $i,
                'nama_tahap' => "Tahap {$i}",
                'nama_periode' => $periode->nama_periode,
                'tanggal_mulai' => now()->subDays(10)->toDateString(),
                'tanggal_selesai' => now()->addDays(20)->toDateString(),
                'deskripsi' => $descriptions[$i],
                'status' => TahapPenyusunan::STATUS_INACTIVE,
            ]);
        }

        return [$periode, $tahaps];
    }

    private function createApprovedPenyusunWithObligations(
        PeriodePenyusunan $periode,
        array $tahaps,
        User $admin,
        User $lpm,
        bool $completeAll = true
    ): array {
        $jurusan = Jurusan::create([
            'kode_jurusan' => 'JUR' . rand(100, 999),
            'nama_jurusan' => 'Jurusan Uji ' . uniqid(),
            'jenjang' => 'S1',
        ]);

        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'MK' . rand(1000, 9999),
            'nama_mata_kuliah' => 'Mata Kuliah Uji ' . uniqid(),
            'semester' => 1,
            'sks' => 2,
        ]);

        $email = 'penyusun_' . uniqid() . '@example.com';
        $penyusunUser = User::factory()->create([
            'email' => $email,
            'is_penyusun' => true,
        ]);

        $app = PenyusunApplication::create([
            'periode_id' => $periode->id,
            'nama_penyusun' => $penyusunUser->name,
            'email' => $email,
            'no_wa' => '081234567890',
            'nip' => '199001012020011001',
            'nidn' => '0001019001',
            'judul_bahan_ajar' => 'Bahan Ajar Uji',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 1,
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now(),
            'validated_by' => $admin->id,
            'setuju_informasi' => true,
            'setuju_pelaksanaan' => true,
            'setuju_jml_modul' => true,
            'setuju_pembiayaan' => true,
        ]);

        foreach ([1, 2, 3, 4] as $num) {
            Modul::create([
                'penyusun_application_id' => $app->id,
                'mata_kuliah_id' => $mk->id,
                'tahap_id' => $tahaps[$num]->id,
                'nomor_modul' => $num,
                'judul_modul' => "Modul Tahap {$num}",
                'file_path' => "moduls/test_{$num}.docx",
                'file_name' => "test_{$num}.docx",
                'status' => 'approved',
                'uploaded_at' => now(),
                'validated_at' => now(),
                'validated_by' => $admin->id,
            ]);
        }

        $finalDraft = FinalDraft::create([
            'penyusun_application_id' => $app->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Uji',
            'file_path' => 'final-drafts/test.pdf',
            'file_name' => 'test.pdf',
            'status' => $completeAll ? 'approved' : 'approved_by_reviewer',
            'uploaded_at' => now(),
            'lpm_validated_at' => $completeAll ? now() : null,
            'lpm_validated_by' => $completeAll ? $lpm->id : null,
        ]);

        $publication = null;
        if ($completeAll) {
            $publication = PublicationModul::create([
                'penyusun_application_id' => $app->id,
                'final_draft_id' => $finalDraft->id,
                'judul_modul' => 'Publikasi Uji',
                'final_modul_file_path' => 'publications/final.pdf',
                'final_modul_file_name' => 'final.pdf',
                'sertifikat_hki_file_path' => 'publications/hki.pdf',
                'sertifikat_hki_file_name' => 'hki.pdf',
                'nama_bank' => 'BSI',
                'nomor_rekening' => '1234567890',
                'nama_pemilik_rekening' => $penyusunUser->name,
                'nik' => '1234567890123456',
                'npwp' => '123456789012345',
                'status' => 'approved',
                'uploaded_at' => now(),
                'validated_at' => now(),
                'validated_by' => $admin->id,
            ]);
        }

        return [$penyusunUser, $app, $finalDraft, $publication];
    }

    /**
     * A. Struktur tahap: periode baru dibuat dengan tepat 4 tahap dan pemetaan 6 modul benar.
     */
    public function test_new_periode_creates_exactly_four_tahaps_with_correct_modul_mapping(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        DB::table('periode_penyusunans')->where('status', 'active')->update(['status' => 'draft']);

        $response = $this->actingAs($admin)->post(route('admin.periode.store'), [
            'nama_periode' => 'Periode Semester Ganjil 2026',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->toDateString(),
            'status' => 'draft',
            'deskripsi' => 'Deskripsi test',
        ]);

        $response->assertRedirect(route('admin.periode.index'));
        $periode = PeriodePenyusunan::where('nama_periode', 'Periode Semester Ganjil 2026')->firstOrFail();

        $tahaps = $periode->tahapPenyusunans()->orderBy('tahap')->get();
        $this->assertCount(4, $tahaps);
        $this->assertEquals([1, 2, 3, 4], $tahaps->pluck('tahap')->all());

        // Pemetaan modul
        $this->assertEquals(1, $tahaps[0]->getModulStart());
        $this->assertEquals(2, $tahaps[0]->getModulEnd());
        $this->assertEquals(3, $tahaps[1]->getModulStart());
        $this->assertEquals(4, $tahaps[1]->getModulEnd());
        $this->assertEquals(5, $tahaps[2]->getModulStart());
        $this->assertEquals(5, $tahaps[2]->getModulEnd());
        $this->assertEquals(6, $tahaps[3]->getModulStart());
        $this->assertEquals(6, $tahaps[3]->getModulEnd());
    }

    /**
     * C. Pengarsipan otomatis: tidak diarsipkan jika masih ada tahap belum selesai atau kewajiban tertunda,
     * dan otomatis diarsipkan ketika semua syarat terpenuhi (termasuk melalui trigger controller & scheduler).
     */
    public function test_auto_archiving_requires_all_four_tahaps_completed_and_all_obligations_approved(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lpm = User::factory()->create(['is_lpm' => true]);
        [$periode, $tahaps] = $this->createActivePeriodeWithFourTahaps('Periode Auto Archive');

        // Buat penyusun dengan kewajiban Final Draft belum disetujui LPM
        [, $app, $finalDraft] = $this->createApprovedPenyusunWithObligations($periode, $tahaps, $admin, $lpm, false);

        // Penyusun di periode LAIN yang belum selesai -> tidak boleh menghalangi periode ini
        $otherPeriode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Lain',
            'tanggal_mulai' => now()->subMonth()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'draft',
        ]);
        PenyusunApplication::create([
            'periode_id' => $otherPeriode->id,
            'nama_penyusun' => 'Penyusun Periode Lain',
            'email' => 'other_' . uniqid() . '@example.com',
            'no_wa' => '08111111111',
            'judul_bahan_ajar' => 'Lainnya',
            'jurusan' => 'PAI',
            'semester' => 1,
            'mata_kuliah' => 'MK Lain',
            'status' => 'pending',
            'setuju_informasi' => true,
            'setuju_pelaksanaan' => true,
            'setuju_jml_modul' => true,
            'setuju_pembiayaan' => true,
        ]);

        // Selesaikan ke-4 tahap
        foreach ([1, 2, 3, 4] as $num) {
            $this->actingAs($admin)
                ->post(route('admin.periode.tahap.complete', [$periode, $tahaps[$num]]))
                ->assertSessionHas('success');
        }

        // Periode HARUS tetap active karena Final Draft & Publikasi belum selesai
        $this->assertEquals('active', $periode->fresh()->status);

        // Jalankan scheduler meski tanggal_selesai dibuat lampau -> tetap TIDAK diarsipkan
        DB::table('periode_penyusunans')->where('id', $periode->id)->update(['tanggal_selesai' => now()->subDay()->toDateString()]);
        $this->artisan('periode:archive-expired')->assertExitCode(0);
        $this->assertEquals('active', $periode->fresh()->status);

        // LPM menyetujui Final Draft
        $this->actingAs($lpm)
            ->post(route('lpm.final-draft.validate', $finalDraft), [
                'status' => 'approved',
                'catatan_lpm' => 'Sudah lengkap',
            ]);
        // Masih tetap active karena Publikasi Modul belum ada/disetujui
        $this->assertEquals('active', $periode->fresh()->status);

        // Buat Publikasi Modul pending lalu Admin menyetujuinya -> harus memicu auto-archive!
        $publication = PublicationModul::create([
            'penyusun_application_id' => $app->id,
            'final_draft_id' => $finalDraft->id,
            'judul_modul' => 'Publikasi Uji',
            'final_modul_file_path' => 'publications/final.pdf',
            'final_modul_file_name' => 'final.pdf',
            'sertifikat_hki_file_path' => 'publications/hki.pdf',
            'sertifikat_hki_file_name' => 'hki.pdf',
            'nama_bank' => 'BSI',
            'nomor_rekening' => '1234567890',
            'nama_pemilik_rekening' => 'Nama Penyusun',
            'nik' => '1234567890123456',
            'npwp' => '123456789012345',
            'status' => 'pending',
            'uploaded_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.publication.validate', $publication), [
                'status' => 'approved',
                'catatan_admin' => 'Siap terbit',
            ])
            ->assertRedirect(route('admin.publication.index'));

        $periode->refresh();
        $this->assertEquals('archived', $periode->status);
        $this->assertNotNull($periode->archived_at);
        $this->assertTrue(PeriodeHistory::where('periode_id', $periode->id)->where('aksi', 'archive')->exists());
    }

    /**
     * D. Pengarsipan manual oleh Admin: otorisasi, alasan wajib, peringatan kewajiban tertunda, audit history, dan proteksi data.
     */
    public function test_manual_archiving_requires_admin_and_reason_and_preserves_data(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $nonAdmin = User::factory()->create(['is_admin' => false, 'is_penyusun' => true]);
        [$periode, $tahaps] = $this->createActivePeriodeWithFourTahaps('Periode Manual Archive');

        // Non-admin ditolak (403)
        $this->actingAs($nonAdmin)
            ->post(route('admin.periode.archive', $periode), ['alasan' => 'Mencoba akses tidak sah'])
            ->assertStatus(403);

        // Alasan wajib diisi
        $this->actingAs($admin)
            ->post(route('admin.periode.archive', $periode), ['alasan' => ''])
            ->assertSessionHasErrors('alasan');
        $this->assertEquals('active', $periode->fresh()->status);

        // Halaman detail menampilkan tombol arsipkan & peringatan kewajiban tertunda
        $showResponse = $this->actingAs($admin)->get(route('admin.periode.show', $periode));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Arsipkan Periode');
        $showResponse->assertSee('Peringatan: Masih terdapat tahap atau kewajiban Penyusun yang belum selesai!');

        // Admin mengarsipkan manual dengan alasan valid
        $archiveResponse = $this->actingAs($admin)
            ->post(route('admin.periode.archive', $periode), [
                'alasan' => 'Periode ditutup karena penyesuaian kalender akademik.',
            ]);
        $archiveResponse->assertRedirect(route('admin.periode.show', $periode));
        $archiveResponse->assertSessionHas('success');

        $periode->refresh();
        $this->assertEquals('archived', $periode->status);
        $this->assertNotNull($periode->archived_at);

        // Data tahap tetap utuh (4 tahap)
        $this->assertCount(4, $periode->tahapPenyusunans);

        // Riwayat audit manual tercatat
        $history = PeriodeHistory::where('periode_id', $periode->id)
            ->where('aksi', 'archive_manual')
            ->first();
        $this->assertNotNull($history);
        $this->assertEquals($admin->id, $history->user_id);
        $this->assertStringContainsString('Periode ditutup karena penyesuaian kalender akademik.', $history->alasan);
        $this->assertStringContainsString('Status sebelumnya: active', $history->alasan);

        // Periode arsip tidak bisa diaktifkan kembali
        $this->actingAs($admin)
            ->post(route('admin.periode.activate', $periode))
            ->assertSessionHas('error');
        $this->assertEquals('archived', $periode->fresh()->status);
    }

    /**
     * E. Navigasi Edit Periode: tombol Kembali/Batal dan redirect update mengarah ke admin.periode.index (Kelola Periode).
     */
    public function test_edit_periode_navigation_points_to_kelola_periode_index(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        [$periode] = $this->createActivePeriodeWithFourTahaps('Periode Navigasi Test');

        $editResponse = $this->actingAs($admin)->get(route('admin.periode.edit', $periode));
        $editResponse->assertStatus(200);
        $editResponse->assertSee('href="' . route('admin.periode.index') . '"', false);

        $updateResponse = $this->actingAs($admin)->put(route('admin.periode.update', $periode), [
            'nama_periode' => 'Periode Navigasi Updated',
            'tanggal_mulai' => $periode->tanggal_mulai->format('Y-m-d'),
            'tanggal_selesai' => $periode->tanggal_selesai->format('Y-m-d'),
            'status' => 'active',
            'deskripsi' => 'Diperbarui',
        ]);

        $updateResponse->assertRedirect(route('admin.periode.index'));
        $updateResponse->assertSessionHas('success');
    }

    /**
     * F. Proteksi Arsip: Admin/LPM bisa membaca arsip, Penyusun tidak bisa mengubah data arsip.
     */
    public function test_archived_periode_is_readable_by_admin_and_lpm_and_read_only_for_penyusun(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lpm = User::factory()->create(['is_lpm' => true]);
        [$periode, $tahaps] = $this->createActivePeriodeWithFourTahaps('Periode Proteksi Arsip');
        [$penyusunUser, $app, $finalDraft] = $this->createApprovedPenyusunWithObligations($periode, $tahaps, $admin, $lpm, true);

        app(PeriodeArchivingService::class)->manualArchive($periode, $admin, 'Arsip untuk uji proteksi');
        $periode->refresh();

        // Admin tetap bisa mengakses halaman detail & arsip
        $this->actingAs($admin)->get(route('admin.periode.show', $periode))->assertStatus(200);
        $this->actingAs($admin)->get(route('admin.periode.arsip'))->assertStatus(200);

        // LPM tetap bisa membaca final draft pada periode arsip
        $this->actingAs($lpm)->get(route('lpm.final-draft.show', $finalDraft))->assertStatus(200);

        // Penyusun tidak bisa mengakses create publikasi atau create modul pada periode arsip
        $this->actingAs($penyusunUser)
            ->get(route('penyusun.publication.create', $app))
            ->assertRedirect(route('penyusun.publication.index'))
            ->assertSessionHas('error');

        $this->actingAs($penyusunUser)
            ->get(route('penyusun.modul.create', 1))
            ->assertRedirect(route('penyusun.modul.index'))
            ->assertSessionHas('error');
    }
}
