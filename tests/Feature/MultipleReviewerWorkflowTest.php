<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\FinalDraftReview;
use App\Models\FinalDraftReviewHistory;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\ReviewerApplication;
use App\Models\TahapPenyusunan;
use App\Models\User;
use App\Notifications\FinalDraftReadyForLpmNotification;
use App\Notifications\FinalDraftReviewerValidatedNotification;
use App\Notifications\FinalDraftRevisionForReviewerNotification;
use App\Notifications\FinalDraftSubmittedForReviewerNotification;
use App\Services\FinalDraftReviewService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultipleReviewerWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function resetActivePeriodeForTestTransaction(): void
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);
    }

    private function createApprovedReviewer(string $name, string $email): User
    {
        $admin = User::where('is_admin', true)->first() ?? User::factory()->create(['is_admin' => true]);

        $user = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'is_reviewer' => true,
        ]);

        ReviewerApplication::create([
            'nama_reviewer' => $name,
            'email' => $email,
            'no_wa' => '081234567890',
            'nip' => '198001012010011001',
            'nidn' => '0001018001',
            'sertifikasi_path' => 'cert.pdf',
            'sertifikasi_name' => 'cert.pdf',
            'status' => 'approved',
            'approved_at' => now(),
            'validated_by' => $admin->id,
        ]);

        return $user;
    }

    private function createFixtureContext(): array
    {
        $this->resetActivePeriodeForTestTransaction();

        $admin = User::factory()->create(['is_admin' => true]);
        $lpm = User::factory()->create(['is_lpm' => true]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'TST' . rand(100, 999),
            'nama_jurusan' => 'Jurusan Test Multiple Reviewer',
        ]);

        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'Mata Kuliah Multi Reviewer',
            'kode_mata_kuliah' => 'MK' . rand(100, 999),
            'semester' => 3,
            'sks' => 3,
        ]);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Test Multi Reviewer',
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(30)->toDateString(),
            'status' => 'active',
        ]);

        $tahap = TahapPenyusunan::create([
            'periode_id' => $periode->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode->nama_periode,
            'tanggal_mulai' => $periode->tanggal_mulai,
            'tanggal_selesai' => $periode->tanggal_selesai,
            'status' => TahapPenyusunan::STATUS_ACTIVE,
        ]);

        $penyusunUser = User::factory()->create([
            'name' => 'Penyusun Test',
            'email' => 'penyusun.' . uniqid() . '@example.com',
            'is_penyusun' => true,
        ]);

        $application = PenyusunApplication::create([
            'periode_id' => $periode->id,
            'nama_penyusun' => $penyusunUser->name,
            'email' => $penyusunUser->email,
            'no_wa' => '081234567899',
            'nip' => '199001012019011001',
            'nidn' => '0001019001',
            'judul_bahan_ajar' => 'Bahan Ajar Test',
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 3,
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => 'approved',
            'approved_at' => now(),
            'validated_by' => $admin->id,
        ]);

        for ($i = 1; $i <= 4; $i++) {
            Modul::create([
                'penyusun_application_id' => $application->id,
                'mata_kuliah_id' => $mk->id,
                'tahap_id' => $tahap->id,
                'nomor_modul' => $i,
                'judul_modul' => 'Modul ' . $i,
                'file_path' => 'moduls/m' . $i . '.docx',
                'file_name' => 'm' . $i . '.docx',
                'status' => 'approved',
                'uploaded_at' => now(),
                'validated_at' => now(),
                'validated_by' => $admin->id,
            ]);
        }

        $rev1 = $this->createApprovedReviewer('Reviewer Satu', 'rev1.' . uniqid() . '@example.com');
        $rev2 = $this->createApprovedReviewer('Reviewer Dua', 'rev2.' . uniqid() . '@example.com');
        $rev3 = $this->createApprovedReviewer('Reviewer Tiga', 'rev3.' . uniqid() . '@example.com');

        return compact('admin', 'lpm', 'jurusan', 'mk', 'periode', 'tahap', 'penyusunUser', 'application', 'rev1', 'rev2', 'rev3');
    }

    public function test_admin_can_assign_multiple_reviewers_without_duplicates_and_snapshot_is_immutable(): void
    {
        Notification::fake();
        $ctx = $this->createFixtureContext();

        // Tugaskan 3 reviewer (termasuk duplikat di input, harus tersimpan 3 unik)
        $response = $this->actingAs($ctx['admin'])->post(route('admin.mata-kuliah.assign-reviewers', $ctx['mk']), [
            'reviewer_ids' => [$ctx['rev1']->id, $ctx['rev2']->id, $ctx['rev3']->id, $ctx['rev1']->id],
        ]);
        $response->assertRedirect(route('admin.mata-kuliah.show', $ctx['mk']));
        $this->assertCount(3, $ctx['mk']->fresh()->reviewers);

        // Ajukan Final Draft -> snapshot 3 reviewer terkunci
        $service = app(FinalDraftReviewService::class);
        $draft = $service->createFinalDraftWithSnapshot($ctx['application'], $ctx['mk'], [
            'judul_modul' => 'Draft Uji Snapshot',
            'deskripsi_modul' => 'Deskripsi',
            'file_path' => 'final-drafts/test_v1.docx',
            'file_name' => 'test_v1.docx',
        ], $ctx['penyusunUser']);

        $this->assertCount(3, $draft->reviews);
        Notification::assertSentTo([$ctx['rev1'], $ctx['rev2'], $ctx['rev3']], FinalDraftSubmittedForReviewerNotification::class);

        // Admin mengubah penugasan MK menjadi hanya rev1 -> snapshot draft lama tetap 3 reviewer!
        $this->actingAs($ctx['admin'])->post(route('admin.mata-kuliah.assign-reviewers', $ctx['mk']), [
            'reviewer_ids' => [$ctx['rev1']->id],
        ]);
        $this->assertCount(1, $ctx['mk']->fresh()->reviewers);
        $this->assertCount(3, $draft->fresh()->reviews);
    }

    public function test_wait_all_aggregation_and_rejection_priority(): void
    {
        Notification::fake();
        $ctx = $this->createFixtureContext();
        $ctx['mk']->reviewers()->sync([$ctx['rev1']->id, $ctx['rev2']->id, $ctx['rev3']->id]);

        $service = app(FinalDraftReviewService::class);
        $draft = $service->createFinalDraftWithSnapshot($ctx['application'], $ctx['mk'], [
            'judul_modul' => 'Draft Uji Wait-All',
            'deskripsi_modul' => 'Deskripsi',
            'file_path' => 'final-drafts/waitall.docx',
            'file_name' => 'waitall.docx',
        ], $ctx['penyusunUser']);

        // Reviewer 1 menolak -> sistem harus TETAP menunggu Reviewer 2 & 3
        $res1 = $service->submitIndividualReview($draft, $ctx['rev1'], 'rejected', 'Tidak layak substansi');
        $this->assertFalse($res1['aggregated']);
        $this->assertEquals('pending_review', $draft->fresh()->status);

        // LPM tidak boleh memvalidasi sebelum semua reviewer selesai
        $lpmBlocked = $this->actingAs($ctx['lpm'])->post(route('lpm.final-draft.validate', $draft), [
            'status' => 'approved',
        ]);
        $lpmBlocked->assertSessionHas('error');
        $this->assertEquals('pending_review', $draft->fresh()->status);

        // Reviewer 2 meminta revisi -> tetap menunggu Reviewer 3
        $res2 = $service->submitIndividualReview($draft->fresh(), $ctx['rev2'], 'revision', 'Perbaiki daftar pustaka');
        $this->assertFalse($res2['aggregated']);
        $this->assertEquals('pending_review', $draft->fresh()->status);

        // Reviewer 3 menyetujui -> semua selesai, prioritas penolakan menang -> rejected_by_reviewer
        $res3 = $service->submitIndividualReview($draft->fresh(), $ctx['rev3'], 'approved', 'Bagus');
        $this->assertTrue($res3['aggregated']);
        $this->assertEquals('rejected_by_reviewer', $res3['final_status']);
        $this->assertEquals('rejected_by_reviewer', $draft->fresh()->status);
    }

    public function test_selective_re_review_preserves_approvals_and_notifies_only_revision_reviewers(): void
    {
        Notification::fake();
        $ctx = $this->createFixtureContext();
        $ctx['mk']->reviewers()->sync([$ctx['rev1']->id, $ctx['rev2']->id, $ctx['rev3']->id]);

        $service = app(FinalDraftReviewService::class);
        $draft = $service->createFinalDraftWithSnapshot($ctx['application'], $ctx['mk'], [
            'judul_modul' => 'Draft Selective Re-Review',
            'deskripsi_modul' => 'Deskripsi',
            'file_path' => 'final-drafts/rev_v1.docx',
            'file_name' => 'rev_v1.docx',
        ], $ctx['penyusunUser']);

        // Putaran 1: rev1 approve, rev2 revision, rev3 approve
        $service->submitIndividualReview($draft->fresh(), $ctx['rev1'], 'approved', 'Oke');
        $service->submitIndividualReview($draft->fresh(), $ctx['rev2'], 'revision', 'Perbaiki Bab 2');
        $res3 = $service->submitIndividualReview($draft->fresh(), $ctx['rev3'], 'approved', 'Mantap');

        $this->assertTrue($res3['aggregated']);
        $this->assertEquals('revision_by_reviewer', $draft->fresh()->status);

        Notification::fake(); // Reset fake untuk mengecek notifikasi revisi saja

        // Penyusun mengunggah revisi v2
        $updated = $service->submitRevision($draft->fresh(), [
            'judul_modul' => 'Draft Selective Re-Review v2',
            'deskripsi_modul' => 'Sudah diperbaiki',
            'file_path' => 'final-drafts/rev_v2.docx',
            'file_name' => 'rev_v2.docx',
        ], $ctx['penyusunUser']);

        $this->assertEquals(2, $updated->current_version);
        $this->assertEquals(2, $updated->current_round);
        $this->assertEquals('pending_review', $updated->status);

        // Hanya rev2 kembali pending; rev1 dan rev3 tetap approved!
        $rev1Task = $updated->reviewForUser($ctx['rev1']->id);
        $rev2Task = $updated->reviewForUser($ctx['rev2']->id);
        $rev3Task = $updated->reviewForUser($ctx['rev3']->id);

        $this->assertTrue($rev1Task->isApproved());
        $this->assertTrue($rev2Task->isPending());
        $this->assertTrue($rev3Task->isApproved());

        // Email revisi hanya terkirim ke rev2, TIDAK ke rev1 & rev3
        Notification::assertSentTo($ctx['rev2'], FinalDraftRevisionForReviewerNotification::class);
        Notification::assertNotSentTo($ctx['rev1'], FinalDraftRevisionForReviewerNotification::class);
        Notification::assertNotSentTo($ctx['rev3'], FinalDraftRevisionForReviewerNotification::class);

        // Putaran 2: rev2 menyetujui -> semua valid -> diteruskan ke LPM
        $finalRes = $service->submitIndividualReview($updated->fresh(), $ctx['rev2'], 'approved', 'Revisi diterima');
        $this->assertTrue($finalRes['aggregated']);
        $this->assertEquals('approved_by_reviewer', $updated->fresh()->status);

        Notification::assertSentTo($ctx['lpm'], FinalDraftReadyForLpmNotification::class);

        // LPM memvalidasi -> berhasil approved
        $lpmResp = $this->actingAs($ctx['lpm'])->post(route('lpm.final-draft.validate', $updated), [
            'status' => 'approved',
            'catatan_lpm' => 'Layak terbit',
        ]);
        $lpmResp->assertRedirect(route('lpm.final-draft.index'));
        $this->assertEquals('approved', $updated->fresh()->status);

        // Riwayat putaran sebelumnya tetap tersimpan lengkap
        $this->assertGreaterThanOrEqual(5, FinalDraftReviewHistory::where('final_draft_id', $updated->id)->count());
        $this->assertCount(2, $updated->fresh()->versions);
    }

    public function test_blind_review_blocks_other_reviewers_and_hides_peer_notes(): void
    {
        Notification::fake();
        $ctx = $this->createFixtureContext();
        $ctx['mk']->reviewers()->sync([$ctx['rev1']->id, $ctx['rev2']->id]);

        $service = app(FinalDraftReviewService::class);
        $draft = $service->createFinalDraftWithSnapshot($ctx['application'], $ctx['mk'], [
            'judul_modul' => 'Draft Blind Review',
            'deskripsi_modul' => 'Deskripsi',
            'file_path' => 'final-drafts/blind.docx',
            'file_name' => 'blind.docx',
        ], $ctx['penyusunUser']);

        // Reviewer 1 memberi catatan rahasia
        $service->submitIndividualReview($draft->fresh(), $ctx['rev1'], 'revision', 'CATATAN_RAHASIA_REV1');

        // Reviewer 2 membuka halaman review -> TIDAK boleh melihat catatan atau keputusan Reviewer 1
        $respRev2 = $this->actingAs($ctx['rev2'])->get(route('reviewer.final-draft.show', $draft));
        $respRev2->assertStatus(200);
        $respRev2->assertDontSee('CATATAN_RAHASIA_REV1');
        $respRev2->assertDontSee($ctx['rev1']->name);

        // Reviewer 3 (bukan bagian dari snapshot) ditolak 403 di show, download, validate
        $this->actingAs($ctx['rev3'])->get(route('reviewer.final-draft.show', $draft))->assertStatus(403);
        $this->actingAs($ctx['rev3'])->get(route('reviewer.final-draft.download', $draft))->assertStatus(403);
        $this->actingAs($ctx['rev3'])->post(route('reviewer.final-draft.validate', $draft), ['status' => 'approved'])->assertStatus(403);

        // Admin dapat melihat semua catatan
        $respAdmin = $this->actingAs($ctx['admin'])->get(route('admin.final-draft.show', $draft));
        $respAdmin->assertStatus(200);
        $respAdmin->assertSee('CATATAN_RAHASIA_REV1');

        // Penyusun tidak melihat catatan internal reviewer sebelum putaran selesai
        $respPenyusun = $this->actingAs($ctx['penyusunUser'])->get(route('penyusun.final-draft.show', $draft));
        $respPenyusun->assertStatus(200);
        $respPenyusun->assertDontSee('CATATAN_RAHASIA_REV1');
    }

    public function test_deactivated_reviewer_keeps_pending_task_and_resumes_after_reactivation(): void
    {
        Notification::fake();
        $ctx = $this->createFixtureContext();
        $ctx['mk']->reviewers()->sync([$ctx['rev1']->id, $ctx['rev2']->id]);

        $service = app(FinalDraftReviewService::class);
        $draft = $service->createFinalDraftWithSnapshot($ctx['application'], $ctx['mk'], [
            'judul_modul' => 'Draft Nonaktif Reviewer',
            'deskripsi_modul' => 'Deskripsi',
            'file_path' => 'final-drafts/nonaktif.docx',
            'file_name' => 'nonaktif.docx',
        ], $ctx['penyusunUser']);

        // Nonaktifkan akun rev1
        $ctx['rev1']->update(['is_reviewer' => false]);

        $this->actingAs($ctx['rev1'])->post(route('reviewer.final-draft.validate', $draft), [
            'status' => 'approved',
        ])->assertStatus(403);

        // Tugas tetap pending dan tidak diganti otomatis
        $task = $draft->fresh()->reviewForUser($ctx['rev1']->id);
        $this->assertNotNull($task);
        $this->assertTrue($task->isPending());

        // Aktifkan kembali -> bisa menyelesaikan review
        $ctx['rev1']->update(['is_reviewer' => true]);
        $this->actingAs($ctx['rev1'])->post(route('reviewer.final-draft.validate', $draft), [
            'status' => 'approved',
            'catatan_reviewer' => 'Disetujui setelah aktif',
        ])->assertRedirect(route('reviewer.final-draft.show', $draft));

        $this->assertTrue($draft->fresh()->reviewForUser($ctx['rev1']->id)->isApproved());
    }

    public function test_archived_periode_is_read_only_for_review_and_lpm(): void
    {
        Notification::fake();
        $ctx = $this->createFixtureContext();
        $ctx['mk']->reviewers()->sync([$ctx['rev1']->id]);

        $service = app(FinalDraftReviewService::class);
        $draft = $service->createFinalDraftWithSnapshot($ctx['application'], $ctx['mk'], [
            'judul_modul' => 'Draft Arsip',
            'deskripsi_modul' => 'Deskripsi',
            'file_path' => 'final-drafts/arsip.docx',
            'file_name' => 'arsip.docx',
        ], $ctx['penyusunUser']);

        // Arsipkan periode
        $ctx['periode']->update([
            'status' => 'archived',
            'archived_at' => now(),
        ]);

        // Read-only tetap bisa diakses
        $this->actingAs($ctx['admin'])->get(route('admin.final-draft.show', $draft))->assertStatus(200);
        $this->actingAs($ctx['rev1'])->get(route('reviewer.final-draft.show', $draft))->assertStatus(200);
        $this->actingAs($ctx['penyusunUser'])->get(route('penyusun.final-draft.show', $draft))->assertStatus(200);
        $this->actingAs($ctx['lpm'])->get(route('lpm.final-draft.show', $draft))->assertStatus(200);

        // Mutasi ditolak
        $this->actingAs($ctx['rev1'])->post(route('reviewer.final-draft.validate', $draft), [
            'status' => 'approved',
        ])->assertSessionHas('error');

        $this->assertEquals('pending_review', $draft->fresh()->status);

        // Dashboard seluruh role tetap berjalan normal
        $this->actingAs($ctx['admin'])->get(route('admin.dashboard'))->assertStatus(200);
        $this->actingAs($ctx['penyusunUser'])->get(route('penyusun.dashboard'))->assertStatus(200);
        $this->actingAs($ctx['rev1'])->get(route('reviewer.dashboard'))->assertStatus(200);
        $this->actingAs($ctx['lpm'])->get(route('lpm.dashboard'))->assertStatus(200);
    }
}
