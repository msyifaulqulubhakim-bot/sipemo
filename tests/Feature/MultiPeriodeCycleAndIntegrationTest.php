<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\FinalDraftReview;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\PublicationModul;
use App\Models\TahapPenyusunan;
use App\Models\User;
use App\Services\FinalDraftReviewService;
use App\Services\PeriodeArchivingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultiPeriodeCycleAndIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    private function resetActivePeriodes(): void
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'username' => 'admin_t3_' . uniqid(),
            'is_admin' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
    }

    private function createLpm(): User
    {
        return User::factory()->create([
            'username' => 'lpm_t3_' . uniqid(),
            'is_lpm' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
    }

    private function createJurusanWithMataKuliah(string $suffix = ''): array
    {
        $jurusan = Jurusan::create([
            'kode_jurusan' => 'PJJPAI-S1',
            'nama_jurusan' => 'S1 PJJ Pendidikan Agama Islam ' . $suffix,
        ]);

        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'MK' . rand(1000, 9999),
            'nama_mata_kuliah' => 'Fikih Kontemporer ' . $suffix . ' ' . uniqid(),
            'semester' => 2,
            'sks' => 2,
        ]);

        return [$jurusan, $mk];
    }

    private function completePeriodObligations(
        PeriodePenyusunan $periode,
        PenyusunApplication $application,
        MataKuliah $mk,
        User $admin,
        User $lpm,
        array $reviewers = []
    ): array {
        $tahaps = TahapPenyusunan::where('periode_id', $periode->id)->orderBy('tahap')->get();
        $moduls = [];

        foreach ($tahaps as $tahap) {
            $moduls[$tahap->tahap] = Modul::create([
                'penyusun_application_id' => $application->id,
                'mata_kuliah_id' => $mk->id,
                'tahap_id' => $tahap->id,
                'nomor_modul' => $tahap->tahap,
                'judul_modul' => "Modul {$tahap->tahap} ({$periode->nama_periode})",
                'deskripsi_modul' => 'Modul uji lengkap',
                'file_path' => "moduls/t{$tahap->tahap}_" . uniqid() . '.docx',
                'file_name' => "modul_{$tahap->tahap}.docx",
                'status' => 'approved',
                'uploaded_at' => now()->subDays(5),
                'validated_at' => now()->subDays(4),
                'validated_by' => $admin->id,
            ]);
        }

        $finalDraft = FinalDraft::create([
            'penyusun_application_id' => $application->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => "Final Draft {$periode->nama_periode}",
            'deskripsi' => 'Final draft uji',
            'file_path' => 'final-drafts/fd_' . uniqid() . '.docx',
            'file_name' => 'final_draft.docx',
            'file_size' => 23456,
            'status' => 'approved',
            'current_version' => 1,
            'current_round' => 1,
            'uploaded_at' => now()->subDays(3),
            'lpm_validated_at' => now()->subDays(2),
            'lpm_validated_by' => $lpm->id,
        ]);

        foreach ($reviewers as $reviewer) {
            FinalDraftReview::create([
                'final_draft_id' => $finalDraft->id,
                'reviewer_id' => $reviewer->id,
                'round' => 1,
                'task_status' => FinalDraftReview::TASK_COMPLETED,
                'decision' => FinalDraftReview::DECISION_APPROVED,
                'catatan' => 'Disetujui pada ' . $periode->nama_periode,
                'reviewed_at' => now()->subDays(2),
            ]);
        }

        $publication = PublicationModul::create([
            'penyusun_application_id' => $application->id,
            'final_draft_id' => $finalDraft->id,
            'judul_modul' => "Publikasi {$periode->nama_periode}",
            'deskripsi_modul' => 'Publikasi lengkap',
            'final_modul_file_path' => 'publications/pub_' . uniqid() . '.pdf',
            'final_modul_file_name' => 'pub.pdf',
            'final_modul_file_size' => 12345,
            'sertifikat_hki_file_path' => 'publications/hki_' . uniqid() . '.pdf',
            'sertifikat_hki_file_name' => 'hki.pdf',
            'sertifikat_hki_file_size' => 12345,
            'nik' => '1234567890123456',
            'npwp' => '123456789012345',
            'nama_bank' => 'BNI',
            'nomor_rekening' => '1234567890',
            'nama_pemilik_rekening' => $application->nama_penyusun,
            'status' => 'approved',
            'uploaded_at' => now()->subDay(),
            'validated_at' => now()->subHours(12),
            'validated_by' => $admin->id,
        ]);

        return [$moduls, $finalDraft, $publication];
    }

    public function test_1_to_10_periode_creation_4_tahaps_single_upload_and_archiving_preserve_data(): void
    {
        Storage::fake('public');
        Notification::fake();
        $this->resetActivePeriodes();

        $admin = $this->createAdmin();
        $lpm = $this->createLpm();
        [$jurusan, $mk] = $this->createJurusanWithMataKuliah('P1');

        // 1-6: Admin membuat periode baru -> tepat 4 tahap dengan pembagian modul tetap
        $this->actingAs($admin)->post(route('admin.periode.store'), [
            'nama_periode' => 'Periode Ganjil 2026',
            'tanggal_mulai' => now()->subDays(2)->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->toDateString(),
            'status' => 'active',
            'deskripsi' => 'Periode pertama',
        ])->assertRedirect(route('admin.periode.index'));

        $periode1 = PeriodePenyusunan::where('nama_periode', 'Periode Ganjil 2026')->firstOrFail();
        $tahaps = TahapPenyusunan::where('periode_id', $periode1->id)->orderBy('tahap')->get();

        $this->assertCount(4, $tahaps);
        $this->assertEquals([1, 2, 3, 4], $tahaps->pluck('tahap')->all());
        $this->assertStringContainsString('1-2', $tahaps[0]->deskripsi);
        $this->assertStringContainsString('3-4', $tahaps[1]->deskripsi);
        $this->assertStringContainsString('modul 5', $tahaps[2]->deskripsi);
        $this->assertStringContainsString('modul 6', $tahaps[3]->deskripsi);

        // Aktifkan Tahap 1 agar Penyusun dapat upload satu modul per proses
        $tahap1 = $tahaps[0];
        $tahap1->update(['status' => TahapPenyusunan::STATUS_ACTIVE]);

        $penyusun = User::factory()->create([
            'email' => 'penyusun.p1.' . uniqid() . '@uinssc.ac.id',
            'nidn' => '0411111111',
            'nip' => '199101012020011001',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);

        $app1 = PenyusunApplication::create([
            'user_id' => $penyusun->id,
            'periode_id' => $periode1->id,
            'nama_penyusun' => $penyusun->name,
            'email' => $penyusun->email,
            'no_wa' => '081234567890',
            'nip' => $penyusun->nip,
            'nidn' => $penyusun->nidn,
            'judul_bahan_ajar' => 'Bahan Ajar P1',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 2',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now(),
            'validated_by' => $admin->id,
        ]);

        // 7: Upload satu modul pada Tahap 1 tetap berfungsi
        $file = UploadedFile::fake()->createWithContent('modul1_single.doc', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
        $this->actingAs($penyusun)->post(route('penyusun.modul.store', ['tahap' => 1]), [
            'judul_modul' => 'Modul 1 Single Upload',
            'deskripsi_modul' => 'Satu file per unggahan',
            'file_modul' => $file,
        ])->assertRedirect(route('penyusun.modul.index'));

        $this->assertDatabaseHas('moduls', [
            'penyusun_application_id' => $app1->id,
            'tahap_id' => $tahap1->id,
            'judul_modul' => 'Modul 1 Single Upload',
        ]);

        // Lengkapi seluruh kewajiban agar auto-archive & manual archive dapat diuji
        Modul::where('penyusun_application_id', $app1->id)->delete();
        [$moduls1, $fd1, $pub1] = $this->completePeriodObligations($periode1, $app1, $mk, $admin, $lpm);

        // 9: Pengarsipan otomatis mengikuti kriteria penyelesaian (4 tahap completed + semua kewajiban approved)
        TahapPenyusunan::where('periode_id', $periode1->id)->update(['status' => TahapPenyusunan::STATUS_COMPLETED]);
        DB::table('periode_penyusunans')->where('id', $periode1->id)->update([
            'tanggal_selesai' => now()->subDay()->toDateString(),
        ]);
        $autoArchived = app(PeriodeArchivingService::class)->tryAutoArchive($periode1->fresh(), 'test_auto');
        $this->assertTrue($autoArchived['archived'] ?? false);
        $this->assertEquals('archived', $periode1->fresh()->status);

        // 10: Pengarsipan tidak menghapus data
        $this->assertDatabaseHas('penyusun_applications', ['id' => $app1->id]);
        $this->assertDatabaseHas('final_drafts', ['id' => $fd1->id]);
        $this->assertDatabaseHas('publication_moduls', ['id' => $pub1->id]);
        $this->assertCount(4, Modul::where('penyusun_application_id', $app1->id)->get());

        // 8: Pengarsipan manual oleh Admin pada periode lain juga tetap berfungsi & mempertahankan data
        $periodeManual = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Manual Arsip ' . uniqid(),
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addMonths(1)->toDateString(),
            'status' => 'active',
        ]);
        $this->actingAs($admin)->post(route('admin.periode.archive', $periodeManual), [
            'alasan' => 'Penutupan manual periode untuk arsip uji coba.',
        ])->assertRedirect(route('admin.periode.show', $periodeManual));
        $this->assertEquals('archived', $periodeManual->fresh()->status);
    }

    public function test_11_to_19_penyusun_starts_fresh_cycle_in_new_periode_and_archive_is_read_only(): void
    {
        Storage::fake('public');
        Notification::fake();
        $this->resetActivePeriodes();

        $admin = $this->createAdmin();
        $lpm = $this->createLpm();
        [$jurusan, $mk] = $this->createJurusanWithMataKuliah('Siklus');

        // Periode 1 dibuat dan diarsipkan dengan progress lengkap
        $periode1 = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Ganjil 2026',
            'tanggal_mulai' => now()->subMonths(4)->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
            'status' => 'draft',
        ]);
        $descriptions = [
            1 => 'Penyusunan modul 1-2',
            2 => 'Penyusunan modul 3-4',
            3 => 'Penyusunan modul 5',
            4 => 'Penyusunan modul 6',
        ];
        for ($i = 1; $i <= 4; $i++) {
            TahapPenyusunan::create([
                'periode_id' => $periode1->id,
                'tahap' => $i,
                'nama_tahap' => "Tahap {$i}",
                'nama_periode' => $periode1->nama_periode,
                'tanggal_mulai' => now()->subMonths(4)->toDateString(),
                'tanggal_selesai' => now()->subDay()->toDateString(),
                'deskripsi' => $descriptions[$i],
                'status' => TahapPenyusunan::STATUS_COMPLETED,
            ]);
        }

        $penyusun = User::factory()->create([
            'name' => 'Dosen Multi Periode',
            'email' => 'dosen.siklus.' . uniqid() . '@uinssc.ac.id',
            'nidn' => '0422222222',
            'nip' => '198802022015011001',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);

        $app1 = PenyusunApplication::create([
            'user_id' => $penyusun->id,
            'periode_id' => $periode1->id,
            'nama_penyusun' => $penyusun->name,
            'email' => $penyusun->email,
            'no_wa' => '081234567890',
            'nip' => $penyusun->nip,
            'nidn' => $penyusun->nidn,
            'judul_bahan_ajar' => 'Modul Periode 1 Selesai',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 2',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now()->subMonths(3),
            'validated_by' => $admin->id,
        ]);

        [$moduls1, $fd1, $pub1] = $this->completePeriodObligations($periode1, $app1, $mk, $admin, $lpm);
        $periode1->update(['status' => 'archived']);

        // 19: Penyusun tidak dapat mengubah data periode arsip (upload modul & upload publikasi ditolak)
        $this->actingAs($penyusun)->get(route('penyusun.modul.create', ['tahap' => 1]))
            ->assertRedirect(route('penyusun.modul.index'))
            ->assertSessionHas('error');
        $this->actingAs($penyusun)->get(route('penyusun.publication.create', $app1))
            ->assertRedirect(route('penyusun.publication.index'))
            ->assertSessionHas('error');

        // Penyusun masih bisa melihat arsip miliknya secara read-only
        $this->actingAs($penyusun)->get(route('penyusun.modul.show', $moduls1[1]))->assertOk();
        $this->actingAs($penyusun)->get(route('penyusun.final-draft.show', $fd1))->assertOk();
        $this->actingAs($penyusun)->get(route('penyusun.publication.show', $pub1))->assertOk();

        // Admin membuka Periode 2 baru
        $this->actingAs($admin)->post(route('admin.periode.store'), [
            'nama_periode' => 'Periode Genap 2027',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonths(4)->toDateString(),
            'status' => 'active',
        ])->assertRedirect(route('admin.periode.index'));

        $periode2 = PeriodePenyusunan::where('nama_periode', 'Periode Genap 2027')->firstOrFail();

        // 18: Sebelum punya aplikasi di Periode 2, dashboard menampilkan prompt periode baru & TIDAK memakai progress P1
        $this->actingAs($penyusun)->get(route('penyusun.dashboard'))
            ->assertOk()
            ->assertSee('Periode Aktif: Periode Genap 2027')
            ->assertSee('Ajukan Penyusunan Periode Baru')
            ->assertSee('Riwayat Periode Sebelumnya (Arsip)')
            ->assertDontSee('Selamat! Penyusunan Modul Anda Telah selesai.')
            ->assertDontSee('Ajukan Final Draft');

        // API daftar mata kuliah menganggap MK tersedia lagi di Periode 2 karena P1 sudah arsip
        $this->getJson('/api/mata-kuliah/' . $jurusan->id)
            ->assertOk()
            ->assertJsonFragment([
                'id' => $mk->id,
                'is_available' => true,
            ]);

        // 11 & 30: Penyusun yang sama mengajukan diri di Periode 2 dengan akun Portal yang sama
        $this->actingAs($penyusun)->post(route('penyusun.apply.store'), [
            'nama_penyusun' => $penyusun->name,
            'email' => $penyusun->email,
            'no_wa' => '081234567890',
            'nip' => $penyusun->nip,
            'nidn' => $penyusun->nidn,
            'judul_bahan_ajar' => 'Modul Periode 2 Baru',
            'jurusan_id' => $jurusan->id,
            'mata_kuliah_id' => $mk->id,
            'setuju_informasi' => '1',
            'setuju_pelaksanaan' => '1',
            'setuju_jml_modul' => '1',
            'setuju_pembiayaan' => '1',
        ])->assertRedirect(route('home'));

        $app2 = PenyusunApplication::where('periode_id', $periode2->id)
            ->where('user_id', $penyusun->id)
            ->firstOrFail();
        $this->assertNotEquals($app1->id, $app2->id);
        $this->assertEquals(1, User::where('email', $penyusun->email)->count());

        // Admin approve aplikasi Periode 2 (tidak menimpa app1)
        $this->actingAs($admin)->post(route('admin.penyusun.approve', $app2))
            ->assertRedirect(route('admin.penyusun.index'));

        $app1Fresh = $app1->fresh();
        $app2Fresh = $app2->fresh();
        $this->assertEquals('approved', $app1Fresh->status);
        $this->assertEquals($periode1->id, $app1Fresh->periode_id);
        $this->assertEquals('approved', $app2Fresh->status);
        $this->assertEquals($periode2->id, $app2Fresh->periode_id);

        // 13-17: Dashboard, Modul, Final Draft, Publikasi menampilkan siklus kosong Periode 2 (bukan P1)
        $this->actingAs($penyusun)->get(route('penyusun.dashboard'))
            ->assertOk()
            ->assertSee('Periode Aktif: Periode Genap 2027')
            ->assertSee('Anda telah mengupload 0 dari 4 modul yang diperlukan.')
            ->assertDontSee('Ajukan Final Draft')
            ->assertDontSee('Selamat! Penyusunan Modul Anda Telah selesai.');

        $this->actingAs($penyusun)->get(route('penyusun.modul.index'))
            ->assertOk()
            ->assertSee('Periode Genap 2027')
            ->assertSee('Tahap 1')
            ->assertDontSee('Disetujui Admin')
            ->assertSee('Riwayat Modul Periode Sebelumnya (Arsip)')
            ->assertSee('Modul 1 (Periode Ganjil 2026)');

        $this->actingAs($penyusun)->get(route('penyusun.final-draft.index'))
            ->assertRedirect(route('penyusun.dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($penyusun)->get(route('penyusun.publication.index'))
            ->assertOk()
            ->assertSee('Total: 1 modul')
            ->assertSee('Modul Periode 2 Baru')
            ->assertSee('Belum Tersedia')
            ->assertSee('Riwayat Publikasi Periode Sebelumnya (Arsip)')
            ->assertSee('Publikasi Periode Ganjil 2026');
    }

    public function test_20_to_29_reviewer_lpm_and_admin_isolation_and_archive_read_only(): void
    {
        Notification::fake();
        $this->resetActivePeriodes();

        $admin = $this->createAdmin();
        $lpm = $this->createLpm();
        [$jurusan, $mk] = $this->createJurusanWithMataKuliah('Roles');

        $reviewer1 = User::factory()->create([
            'nidn' => '0433333331',
            'is_reviewer' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
        $reviewer2 = User::factory()->create([
            'nidn' => '0433333332',
            'is_reviewer' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
        $unassignedReviewer = User::factory()->create([
            'nidn' => '0433333339',
            'is_reviewer' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        // Periode 1 (Diarsipkan)
        $periode1 = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Arsip 2026',
            'tanggal_mulai' => now()->subMonths(5)->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
            'status' => 'draft',
        ]);
        $tahapP1 = TahapPenyusunan::create([
            'periode_id' => $periode1->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode1->nama_periode,
            'tanggal_mulai' => now()->subMonths(5)->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
            'status' => TahapPenyusunan::STATUS_COMPLETED,
        ]);

        $penyusunUser = User::factory()->create([
            'email' => 'penyusun.roles.' . uniqid() . '@uinssc.ac.id',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);

        $app1 = PenyusunApplication::create([
            'user_id' => $penyusunUser->id,
            'periode_id' => $periode1->id,
            'nama_penyusun' => 'Penyusun Arsip R1',
            'email' => $penyusunUser->email,
            'judul_bahan_ajar' => 'Arsip Judul P1',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 2',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now()->subMonths(4),
            'validated_by' => $admin->id,
        ]);

        [$moduls1, $fd1, $pub1] = $this->completePeriodObligations($periode1, $app1, $mk, $admin, $lpm, [$reviewer1, $reviewer2]);
        $periode1->update(['status' => 'archived']);

        // 20 & 21: Reviewer akses sesuai snapshot penugasan; reviewer non-penugasan ditolak 403
        $this->actingAs($reviewer1)->get(route('reviewer.final-draft.show', $fd1))->assertOk();
        $this->actingAs($unassignedReviewer)->get(route('reviewer.final-draft.show', $fd1))->assertForbidden();

        // Reviewer tidak dapat mengubah review periode arsip
        $this->actingAs($reviewer1)->post(route('reviewer.final-draft.validate', $fd1), [
            'status' => 'rejected',
            'catatan_reviewer' => 'Coba ubah arsip',
        ])->assertRedirect();
        $this->assertEquals('approved', $fd1->fresh()->status);

        // 25: LPM & Admin tidak dapat mengubah arsip yang sudah ditutup
        $this->actingAs($lpm)->post(route('lpm.final-draft.validate', $fd1), [
            'status' => 'rejected',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertEquals('approved', $fd1->fresh()->status);

        $this->actingAs($admin)->post(route('admin.modul.reject', $moduls1[1]), [
            'catatan_admin' => 'Coba tolak arsip',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertEquals('approved', $moduls1[1]->fresh()->status);

        $this->actingAs($admin)->post(route('admin.publication.validate', $pub1), [
            'status' => 'rejected',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertEquals('approved', $pub1->fresh()->status);

        // Periode 2 Aktif
        $periode2 = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Aktif 2027',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->toDateString(),
            'status' => 'active',
        ]);
        $tahapP2 = TahapPenyusunan::create([
            'periode_id' => $periode2->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode2->nama_periode,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonths(1)->toDateString(),
            'status' => TahapPenyusunan::STATUS_ACTIVE,
        ]);

        $app2 = PenyusunApplication::create([
            'user_id' => $penyusunUser->id,
            'periode_id' => $periode2->id,
            'nama_penyusun' => 'Penyusun Aktif P2',
            'email' => $penyusunUser->email,
            'judul_bahan_ajar' => 'Aktif Judul P2',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 2',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now(),
            'validated_by' => $admin->id,
        ]);

        $fd2 = FinalDraft::create([
            'penyusun_application_id' => $app2->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Aktif P2',
            'file_path' => 'final-drafts/fd2.docx',
            'file_name' => 'fd2.docx',
            'file_size' => 11111,
            'status' => 'pending_review',
            'current_version' => 1,
            'current_round' => 1,
            'uploaded_at' => now(),
        ]);

        // 22-23: Multiple reviewer tetap berfungsi di Periode 2 secara terpisah dari Periode 1
        FinalDraftReview::create([
            'final_draft_id' => $fd2->id,
            'reviewer_id' => $reviewer1->id,
            'round' => 1,
            'task_status' => FinalDraftReview::TASK_PENDING,
        ]);
        FinalDraftReview::create([
            'final_draft_id' => $fd2->id,
            'reviewer_id' => $reviewer2->id,
            'round' => 1,
            'task_status' => FinalDraftReview::TASK_PENDING,
        ]);

        $this->actingAs($reviewer1)->post(route('reviewer.final-draft.validate', $fd2), [
            'status' => 'approved',
        ])->assertRedirect(route('reviewer.final-draft.show', $fd2));
        $this->assertEquals('pending_review', $fd2->fresh()->status); // Wait-All

        $this->actingAs($reviewer2)->post(route('reviewer.final-draft.validate', $fd2), [
            'status' => 'approved',
        ])->assertRedirect(route('reviewer.final-draft.show', $fd2));
        $this->assertEquals('approved_by_reviewer', $fd2->fresh()->status);
        $this->assertEquals('approved', $fd1->fresh()->status); // Period 1 unchanged

        // 24, 26, 28: LPM & Admin monitoring aktif terpisah dari arsip
        $this->actingAs($lpm)->get(route('lpm.final-draft.index'))
            ->assertOk()
            ->assertSee('Penyusun Aktif P2')
            ->assertDontSee('Penyusun Arsip R1');

        $this->actingAs($lpm)->get(route('lpm.monitoring'))
            ->assertOk()
            ->assertSee('Penyusun Aktif P2')
            ->assertDontSee('Penyusun Arsip R1');

        $this->actingAs($admin)->get(route('admin.modul.index'))
            ->assertOk()
            ->assertSee('Penyusun Aktif P2')
            ->assertDontSee('Penyusun Arsip R1');

        $this->actingAs($admin)->get(route('admin.final-draft.index'))
            ->assertOk()
            ->assertSee('Penyusun Aktif P2')
            ->assertDontSee('Penyusun Arsip R1');

        $this->actingAs($admin)->get(route('admin.publication.index'))
            ->assertOk()
            ->assertSee('Penyusun Aktif P2')
            ->assertDontSee('Penyusun Arsip R1');

        // 27: Admin dapat membuka arsip periode lama
        $this->actingAs($admin)->get(route('admin.periode.arsip'))
            ->assertOk()
            ->assertSee('Periode Arsip 2026');
        $this->actingAs($admin)->get(route('admin.periode.show', $periode1))
            ->assertOk()
            ->assertSee('Periode Arsip 2026')
            ->assertSee('Penyusun Arsip R1');
    }

    public function test_31_to_35_deleted_user_email_reused_in_new_periode_never_mixes_private_history(): void
    {
        Notification::fake();
        $this->resetActivePeriodes();

        $admin = $this->createAdmin();
        $lpm = $this->createLpm();
        [$jurusan, $mk] = $this->createJurusanWithMataKuliah('Integrasi');

        $sharedEmail = 'shared.reuse.' . uniqid() . '@uinssc.ac.id';

        // Akun lama mengikuti Periode 1 dan selesai lalu periode diarsipkan
        $periode1 = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Arsip Integrasi',
            'tanggal_mulai' => now()->subMonths(4)->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
            'status' => 'draft',
        ]);
        TahapPenyusunan::create([
            'periode_id' => $periode1->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode1->nama_periode,
            'tanggal_mulai' => now()->subMonths(4)->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
            'status' => TahapPenyusunan::STATUS_COMPLETED,
        ]);

        $oldUser = User::factory()->create([
            'name' => 'Pemilik Akun Lama',
            'email' => $sharedEmail,
            'nidn' => '0488000001',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);

        $appOld = PenyusunApplication::create([
            'user_id' => $oldUser->id,
            'periode_id' => $periode1->id,
            'nama_penyusun' => 'Pemilik Akun Lama',
            'email' => $sharedEmail,
            'judul_bahan_ajar' => 'Dokumen Rahasia Lama',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 2',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now()->subMonths(3),
            'validated_by' => $admin->id,
        ]);

        [$modulsOld, $fdOld, $pubOld] = $this->completePeriodObligations($periode1, $appOld, $mk, $admin, $lpm);
        $periode1->update(['status' => 'archived']);

        // Admin menghapus akun lama
        $this->actingAs($admin)->delete(route('admin.user.destroy', $oldUser))
            ->assertRedirect(route('admin.user.index'));
        $this->assertSoftDeleted('users', ['id' => $oldUser->id]);

        // Periode 2 dibuka dan akun Portal baru memakai email yang sama
        $periode2 = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Baru Integrasi',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->toDateString(),
            'status' => 'active',
        ]);
        TahapPenyusunan::create([
            'periode_id' => $periode2->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode2->nama_periode,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonths(1)->toDateString(),
            'status' => TahapPenyusunan::STATUS_ACTIVE,
        ]);

        $newUser = User::factory()->create([
            'name' => 'Pemilik Akun Baru',
            'email' => $sharedEmail,
            'nidn' => '0488000002',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);
        $this->assertNotEquals($oldUser->id, $newUser->id);

        // 32: Akun baru TIDAK memperoleh akses ke histori privat akun lama meskipun email sama
        $this->actingAs($newUser)->get(route('penyusun.modul.show', $modulsOld[1]))->assertForbidden();
        $this->actingAs($newUser)->get(route('penyusun.final-draft.show', $fdOld))->assertForbidden();
        $this->actingAs($newUser)->get(route('penyusun.publication.show', $pubOld))->assertForbidden();

        // Dashboard & index akun baru tidak menampilkan histori akun lama
        $this->actingAs($newUser)->get(route('penyusun.dashboard'))
            ->assertOk()
            ->assertDontSee('Periode Arsip Integrasi')
            ->assertDontSee('Riwayat Periode Sebelumnya (Arsip)');

        // 34 & 35: Pengajuan akun baru di Periode 2 tidak ditolak oleh aplikasi lama yang diarsipkan
        $this->actingAs($newUser)->post(route('penyusun.apply.store'), [
            'nama_penyusun' => $newUser->name,
            'email' => $sharedEmail,
            'no_wa' => '081234567899',
            'nip' => '199505052024011002',
            'nidn' => '0488000002',
            'judul_bahan_ajar' => 'Dokumen Periode 2 Akun Baru',
            'jurusan_id' => $jurusan->id,
            'mata_kuliah_id' => $mk->id,
            'setuju_informasi' => '1',
            'setuju_pelaksanaan' => '1',
            'setuju_jml_modul' => '1',
            'setuju_pembiayaan' => '1',
        ])->assertRedirect(route('home'));

        $appNew = PenyusunApplication::where('periode_id', $periode2->id)
            ->where('user_id', $newUser->id)
            ->firstOrFail();

        $this->assertNotEquals($appOld->id, $appNew->id);
        $this->assertEquals($oldUser->id, $appOld->fresh()->user_id);
        $this->assertEquals('Pemilik Akun Lama', $appOld->fresh()->user_name);
    }
}
