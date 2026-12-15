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
use App\Notifications\PenyusunApprovedNotification;
use App\Notifications\ReviewerApprovedNotification;
use App\Services\FinalDraftReviewService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeletedEmailReuseTest extends TestCase
{
    use DatabaseTransactions;

    private function createSetup(): array
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Tahap 2 Uji ' . uniqid(),
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addMonths(2)->toDateString(),
            'status' => 'active',
        ]);

        $tahap1 = TahapPenyusunan::create([
            'periode_id' => $periode->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode->nama_periode,
            'tanggal_mulai' => now()->subDays(3)->toDateString(),
            'tanggal_selesai' => now()->addDays(15)->toDateString(),
            'status' => TahapPenyusunan::STATUS_ACTIVE,
        ]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'PJJPAI-S1',
            'nama_jurusan' => 'S1 PJJ Pendidikan Agama Islam',
        ]);

        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'T2MK' . rand(100, 999),
            'nama_mata_kuliah' => 'Ilmu Hadis Tahap 2',
            'semester' => 2,
            'sks' => 2,
        ]);

        return [$periode, $tahap1, $jurusan, $mk];
    }

    public function test_1_2_3_6_7_16_deleted_user_with_fk_relations_is_soft_deleted_blocked_from_login_and_username_reusable(): void
    {
        Http::fake(['*' => Http::response(['status' => false], 401)]);
        [$periode, $tahap1, $jurusan, $mk] = $this->createSetup();

        $admin = User::factory()->create([
            'username' => 'super_admin_' . uniqid(),
            'is_admin' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $oldEmail = 'histori.reviewer.' . uniqid() . '@uinssc.ac.id';
        $oldUsername = 'internal_old_' . rand(100, 999);
        $oldNidn = '0477112233';

        $oldReviewer = User::factory()->create([
            'name' => 'Reviewer Lama Historis',
            'email' => $oldEmail,
            'username' => $oldUsername,
            'nidn' => $oldNidn,
            'password' => Hash::make('secret123'),
            'is_reviewer' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $penyusun = User::factory()->create([
            'email' => 'penyusun.ref.' . uniqid() . '@uinssc.ac.id',
            'nidn' => '0477001122',
            'is_penyusun' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
        ]);

        $app = PenyusunApplication::create([
            'user_id' => $penyusun->id,
            'periode_id' => $periode->id,
            'nama_penyusun' => $penyusun->name,
            'email' => $penyusun->email,
            'no_wa' => '081234567890',
            'nidn' => $penyusun->nidn,
            'judul_bahan_ajar' => 'Modul Referensi Review',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 2',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now(),
            'validated_by' => $oldReviewer->id,
        ]);

        // Reviewer lama memiliki relasi FK ke final_draft_reviews (restrictOnDelete), tahap, periode_histories
        $mk->reviewers()->attach($oldReviewer->id, ['assigned_by' => $admin->id]);
        $mk->update(['reviewer_id' => $oldReviewer->id]);

        $finalDraft = app(FinalDraftReviewService::class)->createFinalDraftWithSnapshot($app, $mk, [
            'judul_modul' => 'Final Draft Uji FK',
            'file_path' => 'final_drafts/fk.docx',
            'file_name' => 'fk.docx',
        ], $penyusun);

        $tahap1->update(['activated_by' => $oldReviewer->id]);
        PeriodeHistory::create([
            'periode_id' => $periode->id,
            'user_id' => $oldReviewer->id,
            'aksi' => 'activate',
            'alasan' => 'Audit historis test',
            'created_at' => now(),
        ]);

        // Admin menghapus akun Reviewer lama tanpa error FK
        $delResp = $this->actingAs($admin)->delete(route('admin.user.destroy', $oldReviewer));
        $delResp->assertRedirect(route('admin.user.index'));
        $delResp->assertSessionHas('success');

        $deletedRow = User::withTrashed()->findOrFail($oldReviewer->id);
        $this->assertNotNull($deletedRow->deleted_at);
        $this->assertFalse($deletedRow->isActiveAccount());
        $this->assertSame($oldEmail, $deletedRow->email);
        $this->assertSame($oldUsername, $deletedRow->username);

        // Akun tidak muncul di Kelola User aktif
        $userList = $this->actingAs($admin)->get(route('admin.user.index', ['search' => $oldEmail]));
        $userList->assertOk()->assertDontSee('Reviewer Lama Historis');

        // Pastikan sesi saat ini logout sebelum menguji login sebagai guest
        $this->post(route('logout'));

        // Akun yang dihapus tidak bisa login (baik via username maupun NIDN)
        $this->post(route('login'), ['identity' => $oldUsername, 'password' => 'secret123'])
            ->assertSessionHasErrors('identity');
        $this->post(route('login'), ['identity' => $oldNidn, 'password' => 'secret123'])
            ->assertSessionHasErrors('identity');
        $this->assertGuest();

        // Jika masih memiliki instance sesi lama, langsung ditolak di dashboard/profile
        $this->actingAs($deletedRow)->get('/dashboard')->assertForbidden();
        $this->actingAs($deletedRow)->get('/profile')->assertForbidden();

        // Relasi historis tetap terjaga dan menampilkan nama reviewer lama via withTrashed()
        $review = FinalDraftReview::where('final_draft_id', $finalDraft->id)->firstOrFail();
        $this->assertEquals($oldReviewer->id, $review->reviewer_id);
        $this->assertSame('Reviewer Lama Historis', $review->reviewer?->name);
        $this->assertSame('Reviewer Lama Historis', $tahap1->fresh()->activator?->name);

        // Penugasan masa depan pada mata kuliah sudah dilepas
        $this->assertFalse($mk->fresh()->reviewers()->where('users.id', $oldReviewer->id)->exists());
        $this->assertNull($mk->fresh()->reviewer_id);

        // Email & username akun lama boleh dipakai lagi untuk akun internal baru dengan ID berbeda
        $recreateResp = $this->actingAs($admin)->post(route('admin.user.store'), [
            'name' => 'Pemegang Username Baru',
            'email' => $oldEmail,
            'username' => $oldUsername,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => 'newsecret123',
            'password_confirmation' => 'newsecret123',
            'is_lpm' => '1',
            'is_active' => '1',
        ]);
        $recreateResp->assertRedirect(route('admin.user.index'));
        $recreateResp->assertSessionHasNoErrors();

        $newUser = User::where('email', $oldEmail)->firstOrFail();
        $this->assertNotEquals($oldReviewer->id, $newUser->id);
        $this->assertSame($oldUsername, $newUser->username);
    }

    public function test_4_5_8_10_11_15_reviewer_email_reuse_preserves_old_history_and_blocks_active_duplicates(): void
    {
        Storage::fake('public');
        Notification::fake();
        [$periode, $tahap1, $jurusan, $mk] = $this->createSetup();

        $admin = User::factory()->create([
            'is_admin' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $email = 'rev.reuse.' . uniqid() . '@example.com';
        $nidnOld = '0455667788';

        // Daftar Reviewer 1 & disetujui Admin
        $this->post(route('reviewer.apply.store'), [
            'nama_reviewer' => 'Reviewer Pertama',
            'email' => $email,
            'no_wa' => '081234567890',
            'nidn' => $nidnOld,
            'sertifikasi' => UploadedFile::fake()->createWithContent('cert1.pdf', "%PDF-1.4\nDummy\n%%EOF"),
            'setuju_informasi' => '1',
        ])->assertRedirect(route('home'));

        $oldRevApp = ReviewerApplication::where('email', $email)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.reviewer.approve', $oldRevApp), [
            'mata_kuliah_ids' => [$mk->id],
        ])->assertRedirect(route('admin.reviewer.show', $oldRevApp));

        $oldRevUser = User::where('email', $email)->firstOrFail();
        $this->assertEquals($oldRevUser->id, $oldRevApp->fresh()->user_id);

        // Saat akun masih aktif, pendaftaran ulang dengan email sama HARUS ditolak
        $this->post(route('reviewer.apply.store'), [
            'nama_reviewer' => 'Reviewer Duplikat Aktif',
            'email' => $email,
            'no_wa' => '081234567891',
            'nidn' => '0499881122',
            'sertifikasi' => UploadedFile::fake()->createWithContent('certdup.pdf', "%PDF-1.4\nDummy\n%%EOF"),
            'setuju_informasi' => '1',
        ])->assertSessionHasErrors('email');

        // Admin menghapus akun Reviewer lama melalui Kelola User
        $this->actingAs($admin)->delete(route('admin.user.destroy', $oldRevUser))->assertRedirect();

        // Aplikasi Reviewer lama tetap tersimpan utuh
        $this->assertSame('approved', $oldRevApp->fresh()->status);
        $this->assertSame($email, $oldRevApp->fresh()->email);

        // Sekarang orang tersebut mendaftar ulang sebagai Reviewer dengan email yang sama
        $nidnNew = '0466778899';
        $this->post(route('reviewer.apply.store'), [
            'nama_reviewer' => 'Reviewer Kedua Baru',
            'email' => $email,
            'no_wa' => '081299887766',
            'nidn' => $nidnNew,
            'sertifikasi' => UploadedFile::fake()->createWithContent('cert2.pdf', "%PDF-1.4\nDummy\n%%EOF"),
            'setuju_informasi' => '1',
        ])->assertRedirect(route('home'));

        $newRevApp = ReviewerApplication::where('email', $email)->orderByDesc('id')->firstOrFail();
        $this->assertNotEquals($oldRevApp->id, $newRevApp->id);

        $this->actingAs($admin)->post(route('admin.reviewer.approve', $newRevApp), [
            'mata_kuliah_ids' => [$mk->id],
        ])->assertRedirect(route('admin.reviewer.show', $newRevApp));

        Notification::assertSentOnDemand(ReviewerApprovedNotification::class);

        $newRevUser = User::where('email', $email)->firstOrFail();
        $this->assertNotEquals($oldRevUser->id, $newRevUser->id);
        $this->assertEquals($newRevUser->id, $newRevApp->fresh()->user_id);

        // Logout admin sebelum menguji login Reviewer lokal baru
        $this->post(route('logout'));

        // Akun Reviewer lokal baru dapat login dengan NIDN & password lokal
        $loginResp = $this->post(route('login'), ['identity' => $nidnNew, 'password' => $nidnNew]);
        $loginResp->assertRedirect(route('reviewer.dashboard'));
        $this->assertAuthenticatedAs($newRevUser);
    }

    public function test_4_8_10_12_13_14_15_17_penyusun_portal_email_reuse_isolates_old_documents_and_preserves_rules(): void
    {
        Storage::fake('public');
        Notification::fake();
        Http::fake();
        [$periode, $tahap1, $jurusan, $mk] = $this->createSetup();

        $admin = User::factory()->create([
            'username' => 'adm_pjj_' . uniqid(),
            'is_admin' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
        $lpm = User::factory()->create([
            'username' => 'lpm_keep_' . uniqid(),
            'is_lpm' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $sharedEmail = 'dosen.portal.reuse.' . uniqid() . '@uinssc.ac.id';
        $sharedNidn = '0411229988';

        // Akun Penyusun Portal lama mendaftar, divalidasi, punya Modul, FinalDraft, dan Publikasi
        $oldPortalUser = User::factory()->create([
            'name' => 'Dosen Portal Lama',
            'email' => $sharedEmail,
            'nip' => '198801012015011001',
            'nidn' => $sharedNidn,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_active' => true,
        ]);

        $this->actingAs($oldPortalUser)->post(route('penyusun.apply.store'), [
            'nama_penyusun' => 'Dosen Portal Lama',
            'email' => $sharedEmail,
            'no_wa' => '081234567890',
            'nip' => '198801012015011001',
            'nidn' => $sharedNidn,
            'judul_bahan_ajar' => 'Modul Lama Akun Dihapus',
            'jurusan_id' => $jurusan->id,
            'mata_kuliah_id' => $mk->id,
            'setuju_informasi' => '1',
            'setuju_pelaksanaan' => '1',
            'setuju_jml_modul' => '1',
            'setuju_pembiayaan' => '1',
        ])->assertRedirect(route('home'));

        $oldApp = PenyusunApplication::where('email', $sharedEmail)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.penyusun.approve', $oldApp))->assertRedirect();
        $this->assertEquals($oldPortalUser->id, $oldApp->fresh()->user_id);

        $oldModul = Modul::create([
            'penyusun_application_id' => $oldApp->id,
            'mata_kuliah_id' => $mk->id,
            'tahap_id' => $tahap1->id,
            'nomor_modul' => 1,
            'judul_modul' => 'Modul 1 Milik Akun Lama',
            'status' => 'approved',
            'validated_by' => $admin->id,
            'validated_at' => now(),
        ]);
        $oldDraft = FinalDraft::create([
            'penyusun_application_id' => $oldApp->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Akun Lama',
            'file_path' => 'final_drafts/old.docx',
            'file_name' => 'old.docx',
            'status' => 'approved',
            'lpm_validated_by' => $lpm->id,
            'lpm_validated_at' => now(),
            'uploaded_at' => now(),
        ]);
        $oldPub = PublicationModul::create([
            'penyusun_application_id' => $oldApp->id,
            'final_draft_id' => $oldDraft->id,
            'judul_modul' => 'Publikasi Akun Lama',
            'final_modul_file_path' => 'publications/old.pdf',
            'final_modul_file_name' => 'old.pdf',
            'sertifikat_hki_file_path' => 'publications/old_hki.pdf',
            'sertifikat_hki_file_name' => 'old_hki.pdf',
            'nama_bank' => 'BSI',
            'nomor_rekening' => '123456',
            'nama_pemilik_rekening' => 'Dosen Portal Lama',
            'nik' => '1234567890123456',
            'npwp' => '123456789012345',
            'status' => 'approved',
            'uploaded_at' => now(),
            'validated_by' => $admin->id,
            'validated_at' => now(),
        ]);

        // Selama akun Portal lama aktif, email tidak boleh diajukan lagi pada periode non-arsip
        $this->assertTrue(PenyusunApplication::isEmailValidatedByAdmin($sharedEmail));

        // Admin menghapus akun Penyusun Portal lama
        $this->actingAs($admin)->delete(route('admin.user.destroy', $oldPortalUser))->assertRedirect();

        // Riwayat dokumen lama tetap utuh dan masih terbaca oleh Admin di halaman publikasi/final draft
        $this->assertNotNull($oldApp->fresh());
        $this->assertNotNull($oldModul->fresh());
        $this->assertNotNull($oldDraft->fresh());
        $this->assertNotNull($oldPub->fresh());
        $this->actingAs($admin)->get(route('admin.publication.show', $oldPub))
            ->assertOk()
            ->assertSee('Dosen Portal Lama')
            ->assertSee($sharedEmail);

        // Email kini tidak lagi diblokir oleh EmailNotValidatedByAdmin
        $this->assertFalse(PenyusunApplication::isEmailValidatedByAdmin($sharedEmail));

        // Akun Portal baru dibuat dengan email yang sama
        $newPortalUser = User::factory()->create([
            'name' => 'Dosen Portal Baru',
            'email' => $sharedEmail,
            'nip' => '199202022019011002',
            'nidn' => '0422334455',
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_active' => true,
        ]);
        $this->assertNotEquals($oldPortalUser->id, $newPortalUser->id);

        // Akun baru TIDAK mewarisi aplikasi / publikasi / final draft / modul privat milik akun lama
        $this->actingAs($newPortalUser)->get(route('penyusun.publication.show', $oldPub))->assertForbidden();

        // Akun baru dapat mengajukan pendaftaran Penyusun lagi melalui Portal
        $mk2 = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'T2NEW' . rand(100, 999),
            'nama_mata_kuliah' => 'Fikih Ibadah Baru',
            'semester' => 3,
            'sks' => 2,
        ]);

        $this->actingAs($newPortalUser)->post(route('penyusun.apply.store'), [
            'nama_penyusun' => 'Dosen Portal Baru',
            'email' => $sharedEmail,
            'no_wa' => '081200001111',
            'nip' => '199202022019011002',
            'nidn' => '0422334455',
            'judul_bahan_ajar' => 'Modul Baru Pasca Hapus Akun',
            'jurusan_id' => $jurusan->id,
            'mata_kuliah_id' => $mk2->id,
            'setuju_informasi' => '1',
            'setuju_pelaksanaan' => '1',
            'setuju_jml_modul' => '1',
            'setuju_pembiayaan' => '1',
        ])->assertRedirect(route('home'));

        $newApp = PenyusunApplication::where('email', $sharedEmail)->orderByDesc('id')->firstOrFail();
        $this->assertNotEquals($oldApp->id, $newApp->id);

        $this->actingAs($admin)->post(route('admin.penyusun.approve', $newApp))->assertRedirect();
        Notification::assertSentOnDemand(PenyusunApprovedNotification::class);
        $this->assertEquals($newPortalUser->id, $newApp->fresh()->user_id);

        // Aturan Penyusun tetap wajib Portal (akun lokal tetap ditolak) & Portal nonaktif tetap ditolak
        $localOnly = User::factory()->create(['auth_source' => User::AUTH_SOURCE_LOCAL, 'is_reviewer' => true, 'is_active' => true]);
        $this->actingAs($localOnly)->get(route('penyusun.apply.create'))->assertForbidden();

        // Logout sebelum menguji login akun Portal nonaktif dan login Admin/LPM
        $this->post(route('logout'));

        $inactivePortal = User::factory()->create([
            'nip' => '197001012000011001',
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_active' => false,
        ]);
        $this->post(route('login'), ['identity' => '197001012000011001', 'password' => 'apapun'])
            ->assertSessionHasErrors('identity');
        $this->assertGuest();

        // Admin dan LPM tetap dapat login normal dengan username internalnya
        $this->post(route('login'), ['identity' => $admin->username, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->post(route('logout'));
        $this->post(route('login'), ['identity' => $lpm->username, 'password' => 'password'])
            ->assertRedirect(route('lpm.dashboard'));
        $this->assertAuthenticatedAs($lpm);
    }
}
