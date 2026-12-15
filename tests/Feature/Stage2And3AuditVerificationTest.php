<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\FinalDraftReview;
use App\Models\FinalDraftReviewHistory;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\PeriodeHistory;
use App\Models\PeriodePenyusunan;
use App\Models\PublicationModul;
use App\Models\ReviewerApplication;
use App\Models\TahapPenyusunan;
use App\Models\User;
use App\Services\PeriodeContextService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class Stage2And3AuditVerificationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_legacy_null_periode_records_are_never_treated_as_active_period_work(): void
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $admin = User::factory()->create([
            'username' => 'adm_audit_' . uniqid(),
            'is_admin' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
        $lpm = User::factory()->create([
            'username' => 'lpm_audit_' . uniqid(),
            'is_lpm' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'AUD' . rand(100, 999),
            'nama_jurusan' => 'Jurusan Audit Null ' . uniqid(),
        ]);
        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'MKN' . rand(100, 999),
            'nama_mata_kuliah' => 'MK Legacy Audit',
            'semester' => 1,
            'sks' => 2,
        ]);

        $penyusun = User::factory()->create([
            'name' => 'Penyusun Legacy Null',
            'email' => 'legacy.null.' . uniqid() . '@uinssc.ac.id',
            'nidn' => '0477770001',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);

        $legacyApp = PenyusunApplication::create([
            'user_id' => $penyusun->id,
            'periode_id' => null,
            'nama_penyusun' => 'Penyusun Legacy Null',
            'email' => $penyusun->email,
            'judul_bahan_ajar' => 'Judul Legacy Null Periode',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 1',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now()->subMonths(6),
            'validated_by' => $admin->id,
        ]);

        $legacyModul = Modul::create([
            'penyusun_application_id' => $legacyApp->id,
            'mata_kuliah_id' => $mk->id,
            'tahap_id' => null,
            'nomor_modul' => 1,
            'judul_modul' => 'Modul Legacy Null',
            'deskripsi_modul' => 'Modul legacy tanpa periode',
            'file_path' => 'moduls/legacy.docx',
            'file_name' => 'legacy.docx',
            'status' => 'pending',
            'uploaded_at' => now()->subMonths(6),
        ]);

        $legacyFinalDraft = FinalDraft::create([
            'penyusun_application_id' => $legacyApp->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Legacy Null',
            'file_path' => 'final-drafts/legacy_fd.docx',
            'file_name' => 'legacy_fd.docx',
            'status' => 'approved_by_reviewer',
            'uploaded_at' => now()->subMonths(5),
        ]);

        $legacyPub = PublicationModul::create([
            'penyusun_application_id' => $legacyApp->id,
            'final_draft_id' => $legacyFinalDraft->id,
            'judul_modul' => 'Publikasi Legacy Null',
            'final_modul_file_path' => 'publications/legacy.pdf',
            'final_modul_file_name' => 'legacy.pdf',
            'sertifikat_hki_file_path' => 'publications/legacy_hki.pdf',
            'sertifikat_hki_file_name' => 'legacy_hki.pdf',
            'nik' => '1234567890123456',
            'npwp' => '123456789012345',
            'nama_bank' => 'BNI',
            'nomor_rekening' => '1234567890',
            'nama_pemilik_rekening' => 'Penyusun Legacy Null',
            'status' => 'pending',
            'uploaded_at' => now()->subMonths(5),
        ]);

        // Buka periode aktif baru
        $newPeriode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Baru Ketat 2027',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->toDateString(),
            'status' => 'active',
        ]);
        TahapPenyusunan::create([
            'periode_id' => $newPeriode->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $newPeriode->nama_periode,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => TahapPenyusunan::STATUS_ACTIVE,
        ]);

        // Service tidak boleh menganggap legacyApp (periode_id NULL) sebagai aplikasi aktif
        $context = app(PeriodeContextService::class);
        $this->assertNull($context->getActiveApplicationForPenyusun($penyusun, $newPeriode));
        $this->assertNull($context->getLatestPendingOrRejectedForCurrentCycle($penyusun, $newPeriode));

        // Dashboard Penyusun & modul/final-draft/publication tidak mengambil pekerjaan legacy
        $this->actingAs($penyusun)->get(route('penyusun.dashboard'))
            ->assertOk()
            ->assertSee('Periode Aktif: Periode Baru Ketat 2027')
            ->assertSee('Ajukan Penyusunan Periode Baru')
            ->assertDontSee('Final Draft Legacy Null');

        $this->actingAs($penyusun)->get(route('penyusun.modul.index'))
            ->assertRedirect(route('penyusun.dashboard'));

        $this->actingAs($penyusun)->get(route('penyusun.publication.index'))
            ->assertOk()
            ->assertDontSee('Publikasi Legacy Null');

        // Halaman monitoring Admin, LPM, progres publik, & navbar badges tidak menampilkan pekerjaan legacy
        $adminDashboard = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $adminNav = $adminDashboard->viewData('navbarNotifications');
        $this->assertEquals(0, $adminNav['modulDalamProses']);
        $this->assertEquals(0, $adminNav['finalModulPending']);
        $this->assertEquals(0, $adminNav['publikasiModulPending']);

        $this->actingAs($admin)->get(route('admin.modul.index'))
            ->assertOk()
            ->assertDontSee('Penyusun Legacy Null');

        $this->actingAs($admin)->get(route('admin.final-draft.index'))
            ->assertOk()
            ->assertDontSee('Penyusun Legacy Null');

        $this->actingAs($admin)->get(route('admin.publication.index'))
            ->assertOk()
            ->assertDontSee('Penyusun Legacy Null');

        $this->actingAs($lpm)->get(route('lpm.final-draft.index'))
            ->assertOk()
            ->assertDontSee('Penyusun Legacy Null');

        $lpmDashboard = $this->actingAs($lpm)->get(route('lpm.dashboard'))->assertOk();
        $lpmNav = $lpmDashboard->viewData('navbarNotifications');
        $this->assertEquals(0, $lpmNav['finalModulPending']);

        $this->actingAs($lpm)->get(route('lpm.monitoring'))
            ->assertOk()
            ->assertDontSee('Penyusun Legacy Null');

        $this->get(route('progres-penyusunan'))
            ->assertOk()
            ->assertDontSee('Penyusun Legacy Null');

        // Record legacy tetap utuh di DB (tidak diubah atau dihapus)
        $this->assertDatabaseHas('penyusun_applications', ['id' => $legacyApp->id, 'periode_id' => null]);
        $this->assertDatabaseHas('moduls', ['id' => $legacyModul->id]);
        $this->assertDatabaseHas('final_drafts', ['id' => $legacyFinalDraft->id]);
        $this->assertDatabaseHas('publication_moduls', ['id' => $legacyPub->id]);
    }

    public function test_historical_actor_identities_display_after_soft_delete_and_new_email_user_cannot_access_private_docs(): void
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $activeAdmin = User::factory()->create([
            'username' => 'adm_active_' . uniqid(),
            'is_admin' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
        $activeLpm = User::factory()->create([
            'username' => 'lpm_active_' . uniqid(),
            'is_lpm' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        // Pelaku historis yang nantinya di-soft-delete
        $histAdmin = User::factory()->create([
            'name' => 'Admin Historis Dihapus',
            'username' => 'hist_adm_' . uniqid(),
            'email' => 'hist.adm.' . uniqid() . '@uinssc.ac.id',
            'is_admin' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
        $histReviewer = User::factory()->create([
            'name' => 'Reviewer Historis Dihapus',
            'nidn' => '0488811122',
            'email' => 'hist.rev.' . uniqid() . '@uinssc.ac.id',
            'is_reviewer' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
        $histLpm = User::factory()->create([
            'name' => 'LPM Historis Dihapus',
            'username' => 'hist_lpm_' . uniqid(),
            'email' => 'hist.lpm.' . uniqid() . '@uinssc.ac.id',
            'is_lpm' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $sharedEmail = 'reuse.actor.' . uniqid() . '@uinssc.ac.id';
        $histPenyusun = User::factory()->create([
            'name' => 'Penyusun Historis Asli',
            'email' => $sharedEmail,
            'nidn' => '0488822233',
            'is_penyusun' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'HIS' . rand(100, 999),
            'nama_jurusan' => 'Jurusan Historis ' . uniqid(),
        ]);
        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'MKH' . rand(100, 999),
            'nama_mata_kuliah' => 'MK Historis Audit',
            'semester' => 2,
            'sks' => 2,
        ]);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Historis 2026',
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->addMonths(1)->toDateString(),
            'status' => 'active',
        ]);
        $tahap1 = TahapPenyusunan::create([
            'periode_id' => $periode->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode->nama_periode,
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->addDays(15)->toDateString(),
            'status' => TahapPenyusunan::STATUS_COMPLETED,
            'activated_at' => now()->subDays(9),
            'activated_by' => $histAdmin->id,
            'completed_at' => now()->subDays(2),
            'completed_by' => $histAdmin->id,
        ]);

        PeriodeHistory::create([
            'periode_id' => $periode->id,
            'tahap_id' => $tahap1->id,
            'user_id' => $histAdmin->id,
            'aksi' => 'tahap_complete',
            'alasan' => 'Audit penyelesaian tahap',
        ]);

        $reviewerApp = ReviewerApplication::create([
            'user_id' => $histReviewer->id,
            'nama_reviewer' => $histReviewer->name,
            'email' => $histReviewer->email,
            'no_wa' => '081234567890',
            'nidn' => $histReviewer->nidn,
            'sertifikasi_path' => 'cert/hist.pdf',
            'sertifikasi_name' => 'hist.pdf',
            'status' => 'approved',
            'approved_at' => now()->subDays(10),
            'validated_by' => $histAdmin->id,
        ]);

        $app = PenyusunApplication::create([
            'user_id' => $histPenyusun->id,
            'periode_id' => $periode->id,
            'nama_penyusun' => 'Penyusun Historis Asli',
            'email' => $sharedEmail,
            'no_wa' => '081234567891',
            'nidn' => $histPenyusun->nidn,
            'judul_bahan_ajar' => 'Bahan Ajar Historis Rahasia',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 2',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now()->subDays(8),
            'validated_by' => $histAdmin->id,
        ]);

        $modul = Modul::create([
            'penyusun_application_id' => $app->id,
            'mata_kuliah_id' => $mk->id,
            'tahap_id' => $tahap1->id,
            'nomor_modul' => 1,
            'judul_modul' => 'Modul Historis Rahasia',
            'deskripsi_modul' => 'Deskripsi modul historis',
            'file_path' => 'moduls/hist_priv.docx',
            'file_name' => 'hist_priv.docx',
            'status' => 'approved',
            'uploaded_at' => now()->subDays(7),
            'validated_at' => now()->subDays(6),
            'validated_by' => $histAdmin->id,
        ]);

        $finalDraft = FinalDraft::create([
            'penyusun_application_id' => $app->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Historis Rahasia',
            'file_path' => 'final-drafts/hist_fd.docx',
            'file_name' => 'hist_fd.docx',
            'status' => 'approved',
            'current_version' => 1,
            'current_round' => 1,
            'uploaded_at' => now()->subDays(5),
            'reviewer_validated_at' => now()->subDays(4),
            'reviewer_validated_by' => $histReviewer->id,
            'lpm_validated_at' => now()->subDays(3),
            'lpm_validated_by' => $histLpm->id,
        ]);

        $review = FinalDraftReview::create([
            'final_draft_id' => $finalDraft->id,
            'reviewer_id' => $histReviewer->id,
            'round' => 1,
            'task_status' => FinalDraftReview::TASK_COMPLETED,
            'decision' => FinalDraftReview::DECISION_APPROVED,
            'catatan' => 'Catatan review historis',
            'reviewed_at' => now()->subDays(4),
        ]);

        $reviewHistory = FinalDraftReviewHistory::create([
            'final_draft_id' => $finalDraft->id,
            'reviewer_id' => $histReviewer->id,
            'actor_id' => $histReviewer->id,
            'round' => 1,
            'document_version' => 1,
            'action' => 'review_submitted',
            'decision' => FinalDraftReview::DECISION_APPROVED,
            'catatan' => 'Audit log historis',
        ]);

        $publication = PublicationModul::create([
            'penyusun_application_id' => $app->id,
            'final_draft_id' => $finalDraft->id,
            'judul_modul' => 'Publikasi Historis Rahasia',
            'final_modul_file_path' => 'publications/hist_pub.pdf',
            'final_modul_file_name' => 'hist_pub.pdf',
            'sertifikat_hki_file_path' => 'publications/hist_hki.pdf',
            'sertifikat_hki_file_name' => 'hist_hki.pdf',
            'nik' => '1234567890123456',
            'npwp' => '123456789012345',
            'nama_bank' => 'BNI',
            'nomor_rekening' => '1234567890',
            'nama_pemilik_rekening' => 'Penyusun Historis Asli',
            'status' => 'approved',
            'uploaded_at' => now()->subDays(2),
            'validated_at' => now()->subDay(),
            'validated_by' => $histAdmin->id,
        ]);

        // Soft-delete seluruh pelaku historis
        $histAdmin->delete();
        $histReviewer->delete();
        $histLpm->delete();
        $histPenyusun->delete();

        // Buat user baru dengan email yang sama persis dengan Penyusun lama
        $newEmailUser = User::factory()->create([
            'name' => 'Pemilik Baru Email Sama',
            'email' => $sharedEmail,
            'nidn' => '0488899900',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);
        $this->assertNotEquals($histPenyusun->id, $newEmailUser->id);

        // 1) Verifikasi relasi Eloquent historis tetap resolve pelaku yang sudah di-soft-delete
        $this->assertEquals('Admin Historis Dihapus', $tahap1->fresh()->activator?->name);
        $this->assertEquals('Admin Historis Dihapus', $tahap1->fresh()->completer?->name);
        $this->assertEquals('Admin Historis Dihapus', $modul->fresh()->validator?->name);
        $this->assertEquals('Admin Historis Dihapus', $app->fresh()->validator?->name);
        $this->assertEquals('Admin Historis Dihapus', $reviewerApp->fresh()->validator?->name);
        $this->assertEquals('Admin Historis Dihapus', $publication->fresh()->validator?->name);
        $this->assertEquals('Reviewer Historis Dihapus', $review->fresh()->reviewer?->name);
        $this->assertEquals('Reviewer Historis Dihapus', $reviewHistory->fresh()->reviewer?->name);
        $this->assertEquals('Reviewer Historis Dihapus', $reviewHistory->fresh()->actor?->name);
        $this->assertEquals('LPM Historis Dihapus', $finalDraft->fresh()->lpmValidator?->name);
        $this->assertEquals('Reviewer Historis Dihapus', $finalDraft->fresh()->reviewerValidator?->name);
        $this->assertEquals('Reviewer Historis Dihapus', $reviewerApp->fresh()->historicalUser?->name);

        // Identitas pemilik historis aplikasi tidak tertimpa oleh pemilik baru ber-email sama
        $this->assertEquals('Penyusun Historis Asli', $app->fresh()->user_name);
        $this->assertEquals($histPenyusun->id, $app->fresh()->historicalOwner?->id);

        // 2) Tampilan Admin & LPM menampilkan identitas seluruh pelaku historis setelah soft delete
        $this->actingAs($activeAdmin)->get(route('admin.modul.show', $app))
            ->assertOk()
            ->assertSee('Admin Historis Dihapus');

        $this->actingAs($activeAdmin)->get(route('admin.final-draft.show', $finalDraft))
            ->assertOk()
            ->assertSee('Reviewer Historis Dihapus')
            ->assertSee('LPM Historis Dihapus');

        $this->actingAs($activeAdmin)->get(route('admin.publication.show', $publication))
            ->assertOk()
            ->assertSee('Penyusun Historis Asli')
            ->assertDontSee('Pemilik Baru Email Sama')
            ->assertSee('Admin Historis Dihapus');

        $this->actingAs($activeAdmin)->get(route('admin.periode.show', $periode))
            ->assertOk()
            ->assertSee('Admin Historis Dihapus');

        $this->actingAs($activeLpm)->get(route('lpm.final-draft.show', $finalDraft))
            ->assertOk()
            ->assertSee('Reviewer Historis Dihapus')
            ->assertSee('LPM Historis Dihapus');

        // 3) Akun baru dengan email sama DILARANG mengakses seluruh dokumen privat milik akun lama
        $this->actingAs($newEmailUser)->get(route('penyusun.modul.show', $modul))->assertForbidden();
        $this->actingAs($newEmailUser)->get(route('penyusun.modul.download', $modul))->assertForbidden();
        $this->actingAs($newEmailUser)->get(route('penyusun.final-draft.show', $finalDraft))->assertForbidden();
        $this->actingAs($newEmailUser)->get(route('penyusun.final-draft.download', $finalDraft))->assertForbidden();
        $this->actingAs($newEmailUser)->get(route('penyusun.publication.show', $publication))->assertForbidden();
        $this->actingAs($newEmailUser)->get(route('penyusun.publication.download-final-modul', $publication))->assertForbidden();
        $this->actingAs($newEmailUser)->get(route('penyusun.publication.download-sertifikat-hki', $publication))->assertForbidden();
    }

    public function test_generated_columns_active_email_and_active_username_enforce_active_uniqueness_and_allow_soft_deleted_reuse(): void
    {
        $email = 'gen.col.' . uniqid() . '@uinssc.ac.id';
        $username = 'gen_user_' . rand(1000, 9999);

        $firstUser = User::factory()->create([
            'email' => $email,
            'username' => $username,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        // Kolom generated pada DB bernilai sama dengan email/username saat aktif
        $rawActive = DB::table('users')->where('id', $firstUser->id)->first();
        $this->assertEquals($email, $rawActive->active_email);
        $this->assertEquals($username, $rawActive->active_username);

        // Duplikasi email pada akun aktif ditolak oleh unique index users_active_email_unique
        $duplicateEmailRejected = false;
        try {
            User::factory()->create([
                'email' => $email,
                'username' => $username . '_other',
                'is_active' => true,
            ]);
        } catch (QueryException) {
            $duplicateEmailRejected = true;
        }
        $this->assertTrue($duplicateEmailRejected);

        // Duplikasi username pada akun aktif ditolak oleh unique index users_active_username_unique
        $duplicateUsernameRejected = false;
        try {
            User::factory()->create([
                'email' => 'other.' . $email,
                'username' => $username,
                'is_active' => true,
            ]);
        } catch (QueryException) {
            $duplicateUsernameRejected = true;
        }
        $this->assertTrue($duplicateUsernameRejected);

        // Setelah soft-delete, active_email dan active_username otomatis NULL sedangkan email/username historis utuh
        $firstUser->delete();
        $rawDeleted = DB::table('users')->where('id', $firstUser->id)->first();
        $this->assertNotNull($rawDeleted->deleted_at);
        $this->assertNull($rawDeleted->active_email);
        $this->assertNull($rawDeleted->active_username);
        $this->assertEquals($email, $rawDeleted->email);
        $this->assertEquals($username, $rawDeleted->username);

        // Akun baru dengan email dan username yang sama kini berhasil dibuat
        $reusedUser = User::factory()->create([
            'email' => $email,
            'username' => $username,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $this->assertNotEquals($firstUser->id, $reusedUser->id);
        $rawReused = DB::table('users')->where('id', $reusedUser->id)->first();
        $this->assertEquals($email, $rawReused->active_email);
        $this->assertEquals($username, $rawReused->active_username);
    }
}
