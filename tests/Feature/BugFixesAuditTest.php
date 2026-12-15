<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\FinalDraftReview;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\ReviewerApplication;
use App\Models\TahapPenyusunan;
use App\Models\User;
use App\Services\FinalDraftReviewService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BugFixesAuditTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    private function createBug1Context(): array
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $admin = User::factory()->create(['is_admin' => true]);
        $jurusan = Jurusan::create([
            'kode_jurusan' => 'BG1' . rand(100, 999),
            'nama_jurusan' => 'Jurusan Bug1 Test',
        ]);

        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'MK Bug1 Test',
            'kode_mata_kuliah' => 'MK1' . rand(100, 999),
            'semester' => 3,
            'sks' => 3,
        ]);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Bug1 Test',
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

        $penyusun = User::factory()->create([
            'name' => 'Penyusun Bug1',
            'email' => 'penyusun.bug1.' . uniqid() . '@example.com',
            'is_penyusun' => true,
        ]);

        $app = PenyusunApplication::create([
            'periode_id' => $periode->id,
            'nama_penyusun' => $penyusun->name,
            'email' => $penyusun->email,
            'no_wa' => '081234567899',
            'nip' => '199001012019011001',
            'nidn' => '0001019001',
            'judul_bahan_ajar' => 'Bahan Ajar Bug1',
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
                'penyusun_application_id' => $app->id,
                'tahap_id' => $tahap->id,
                'mata_kuliah_id' => $mk->id,
                'nomor_modul' => $i,
                'judul_modul' => "Modul {$i}",
                'file_path' => "moduls/m{$i}.pdf",
                'file_name' => "m{$i}.pdf",
                'status' => 'approved',
                'uploaded_at' => now(),
                'validated_at' => now(),
                'validated_by' => $admin->id,
            ]);
        }

        $rev1 = $this->createApprovedReviewer('Reviewer Satu', 'rev1.' . uniqid() . '@example.com');
        $rev2 = $this->createApprovedReviewer('Reviewer Dua', 'rev2.' . uniqid() . '@example.com');
        $outsider = $this->createApprovedReviewer('Reviewer Luar', 'rev.out.' . uniqid() . '@example.com');

        $mk->reviewers()->sync([
            $rev1->id => ['assigned_by' => $admin->id],
            $rev2->id => ['assigned_by' => $admin->id],
        ]);

        $finalDraft = app(FinalDraftReviewService::class)->createFinalDraftWithSnapshot($app, $mk, [
            'judul_modul' => 'Final Draft Bug1',
            'deskripsi_modul' => 'Deskripsi Bug1',
            'file_path' => 'final-drafts/v1.docx',
            'file_name' => 'v1.docx',
        ], $penyusun);

        return compact('admin', 'periode', 'penyusun', 'app', 'mk', 'rev1', 'rev2', 'outsider', 'finalDraft');
    }

    public function test_bug1_pending_reviewer_sees_revision_option_and_can_submit_with_notes(): void
    {
        $ctx = $this->createBug1Context();
        $rev1 = $ctx['rev1'];
        $rev2 = $ctx['rev2'];
        $finalDraft = $ctx['finalDraft'];

        // Pending reviewer sees the form including Minta Revisi
        $response = $this->actingAs($rev1)->get(route('reviewer.final-draft.show', $finalDraft));
        $response->assertOk();
        $response->assertSee('value="revision"', false);
        $response->assertSee('Minta Revisi (Perbaikan)');

        // Submitting revision without notes fails validation
        $invalid = $this->actingAs($rev1)->post(route('reviewer.final-draft.validate', $finalDraft), [
            'status' => 'revision',
            'catatan_reviewer' => '',
        ]);
        $invalid->assertSessionHasErrors('catatan_reviewer');

        // Submitting revision with notes succeeds
        $valid = $this->actingAs($rev1)->post(route('reviewer.final-draft.validate', $finalDraft), [
            'status' => 'revision',
            'catatan_reviewer' => 'Perbaiki bab 2 dan daftar pustaka.',
        ]);
        $valid->assertRedirect(route('reviewer.final-draft.show', $finalDraft));

        // Already-reviewed reviewer cannot submit again & form is hidden
        $after = $this->actingAs($rev1)->get(route('reviewer.final-draft.show', $finalDraft));
        $after->assertOk();
        $after->assertDontSee('Simpan & Kirim Penilaian', false);
        $after->assertSee('Anda Meminta Revisi');

        $repeat = $this->actingAs($rev1)->post(route('reviewer.final-draft.validate', $finalDraft), [
            'status' => 'approved',
        ]);
        $repeat->assertSessionHas('error');

        // Blind review: rev2 still sees form and does not see rev1's note
        $rev2Show = $this->actingAs($rev2)->get(route('reviewer.final-draft.show', $finalDraft));
        $rev2Show->assertOk();
        $rev2Show->assertSee('value="revision"', false);
        $rev2Show->assertDontSee('Perbaiki bab 2 dan daftar pustaka.');
    }

    public function test_bug1_outsider_cannot_access_and_archived_is_readonly_and_selective_rereview_works(): void
    {
        $ctx = $this->createBug1Context();
        $rev1 = $ctx['rev1'];
        $rev2 = $ctx['rev2'];
        $outsider = $ctx['outsider'];
        $penyusun = $ctx['penyusun'];
        $finalDraft = $ctx['finalDraft'];

        // Outsider outside snapshot gets 403
        $this->actingAs($outsider)->get(route('reviewer.final-draft.show', $finalDraft))->assertForbidden();
        $this->actingAs($outsider)->post(route('reviewer.final-draft.validate', $finalDraft), [
            'status' => 'approved',
        ])->assertForbidden();

        // Selective re-review: rev1 approves, rev2 requests revision -> aggregated revision_by_reviewer
        $this->actingAs($rev1)->post(route('reviewer.final-draft.validate', $finalDraft), [
            'status' => 'approved',
        ]);
        $this->actingAs($rev2)->post(route('reviewer.final-draft.validate', $finalDraft), [
            'status' => 'revision',
            'catatan_reviewer' => 'Mohon lengkapi contoh soal.',
        ]);

        $finalDraft->refresh();
        $this->assertEquals('revision_by_reviewer', $finalDraft->status);
        $this->assertStringContainsString('Mohon lengkapi contoh soal.', (string) $finalDraft->catatan_reviewer);

        // Penyusun uploads v2
        Storage::fake('public');
        $this->actingAs($penyusun)->post(route('penyusun.final-draft.store'), [
            'judul_modul' => 'Final Draft Bug1 v2',
            'deskripsi_modul' => 'Sudah direvisi',
            'file_modul' => UploadedFile::fake()->createWithContent('revisi.doc', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
        ])->assertRedirect(route('penyusun.final-draft.index'));

        $finalDraft->refresh();
        $this->assertEquals('pending_review', $finalDraft->status);
        $this->assertEquals(2, $finalDraft->current_version);

        // rev1 stays approved (form hidden), rev2 is pending again (sees form & revision option)
        $this->actingAs($rev1)->get(route('reviewer.final-draft.show', $finalDraft))
            ->assertDontSee('Simpan & Kirim Penilaian', false);
        $this->actingAs($rev2)->get(route('reviewer.final-draft.show', $finalDraft))
            ->assertSee('value="revision"', false)
            ->assertSee('Simpan & Kirim Penilaian', false);

        // Archived period makes it read-only
        $ctx['periode']->update(['status' => 'archived', 'archived_at' => now()]);
        $archivedShow = $this->actingAs($rev2)->get(route('reviewer.final-draft.show', $finalDraft));
        $archivedShow->assertOk();
        $archivedShow->assertSee('read-only');
        $archivedShow->assertDontSee('Simpan & Kirim Penilaian', false);

        $this->actingAs($rev2)->post(route('reviewer.final-draft.validate', $finalDraft), [
            'status' => 'approved',
        ])->assertSessionHas('error');
    }

    public function test_bug2_tahap_countdown_formats_cleanly_and_ignores_active_or_completed(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 29, 21, 56, 50, config('app.timezone')));

        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Bug2 Test',
            'tanggal_mulai' => '2026-11-20',
            'tanggal_selesai' => '2026-12-10',
            'status' => 'active',
        ]);

        $tahap4 = TahapPenyusunan::create([
            'periode_id' => $periode->id,
            'tahap' => 4,
            'nama_tahap' => 'Tahap 4',
            'nama_periode' => $periode->nama_periode,
            'tanggal_mulai' => '2026-11-30',
            'tanggal_selesai' => '2026-12-05',
            'status' => TahapPenyusunan::STATUS_INACTIVE,
        ]);

        $penyusun = User::factory()->create(['is_penyusun' => true]);
        $apps = collect();

        // Case A: < 1 day remaining (2026-11-29 21:56:50 vs 2026-11-30 00:00:00)
        $this->actingAs($penyusun);
        $htmlLessThanOneDay = $this->blade('<x-notification-summary :penyusun-applications="$apps" />', ['apps' => $apps]);
        $this->assertStringContainsString('Tahap 4 akan dimulai dalam kurang dari 1 hari.', $htmlLessThanOneDay);
        $this->assertDoesNotMatchRegularExpression('/\d+\.\d+\s*hari/', strip_tags($htmlLessThanOneDay));

        // Case B: >= 1 day remaining (2026-11-27 10:00:00 vs 2026-11-30 00:00:00 -> floor(2.583) = 2 hari)
        Carbon::setTestNow(Carbon::create(2026, 11, 27, 10, 0, 0, config('app.timezone')));
        $htmlMultipleDays = $this->blade('<x-notification-summary :penyusun-applications="$apps" />', ['apps' => $apps]);
        $this->assertStringContainsString('Tahap 4 akan dimulai dalam 2 hari.', $htmlMultipleDays);
        $this->assertDoesNotMatchRegularExpression('/\d+\.\d+\s*hari/', strip_tags($htmlMultipleDays));

        // Case C: Active tahap must NOT show "akan dimulai"
        $tahap4->update(['status' => TahapPenyusunan::STATUS_ACTIVE]);
        $htmlActive = $this->blade('<x-notification-summary :penyusun-applications="$apps" />', ['apps' => $apps]);
        $this->assertStringNotContainsString('Tahap 4 akan dimulai', $htmlActive);

        // Case D: Completed tahap must NOT show "akan dimulai"
        $tahap4->update(['status' => TahapPenyusunan::STATUS_COMPLETED]);
        $htmlCompleted = $this->blade('<x-notification-summary :penyusun-applications="$apps" />', ['apps' => $apps]);
        $this->assertStringNotContainsString('Tahap 4 akan dimulai', $htmlCompleted);

        // Schedule data unchanged
        $tahap4->refresh();
        $this->assertEquals('2026-11-30', $tahap4->tanggal_mulai->toDateString());
        $this->assertEquals('2026-12-05', $tahap4->tanggal_selesai->toDateString());
    }

    public function test_bug3_admin_user_role_management_enforces_approved_reviewer_and_protections(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $candidate = User::factory()->create([
            'name' => 'Calon Reviewer',
            'email' => 'calon.' . uniqid() . '@example.com',
            'is_reviewer' => false,
            'is_penyusun' => false,
        ]);

        // Admin sees Reviewer option on edit page (disabled with reason because no approved application)
        $editPage = $this->actingAs($admin)->get(route('admin.user.edit', $candidate));
        $editPage->assertOk();
        $editPage->assertSee('name="is_reviewer"', false);
        $editPage->assertSee('Reviewer');
        $editPage->assertSee('pendaftaran Reviewer yang telah disetujui Admin');

        // Direct PUT to grant is_reviewer without approved ReviewerApplication is blocked by backend
        $blocked = $this->actingAs($admin)->put(route('admin.user.update', $candidate), [
            'name' => $candidate->name,
            'email' => $candidate->email,
            'is_reviewer' => '1',
        ]);
        $blocked->assertSessionHasErrors('is_reviewer');
        $candidate->refresh();
        $this->assertFalse((bool) $candidate->is_reviewer);

        // Pending application also cannot grant is_reviewer
        $app = ReviewerApplication::create([
            'nama_reviewer' => $candidate->name,
            'email' => $candidate->email,
            'no_wa' => '081234567890',
            'nip' => '198001012010011001',
            'nidn' => '0001018001',
            'sertifikasi_path' => 'cert.pdf',
            'sertifikasi_name' => 'cert.pdf',
            'status' => 'pending',
        ]);
        $blockedPending = $this->actingAs($admin)->put(route('admin.user.update', $candidate), [
            'name' => $candidate->name,
            'email' => $candidate->email,
            'is_reviewer' => '1',
        ]);
        $blockedPending->assertSessionHasErrors('is_reviewer');
        $this->assertFalse((bool) $candidate->fresh()->is_reviewer);

        // Once application is approved, Admin can grant is_reviewer and index shows Reviewer badge
        $app->update(['status' => 'approved', 'approved_at' => now(), 'validated_by' => $admin->id]);
        $granted = $this->actingAs($admin)->put(route('admin.user.update', $candidate), [
            'name' => $candidate->name,
            'email' => $candidate->email,
            'is_reviewer' => '1',
        ]);
        $granted->assertRedirect(route('admin.user.index'));
        $this->assertTrue((bool) $candidate->fresh()->is_reviewer);

        // User index shows Reviewer badge for the approved reviewer
        $indexPage = $this->actingAs($admin)->get(route('admin.user.index'));
        $indexPage->assertOk();
        $indexPage->assertSee('Reviewer');

        // Last admin protection: if only one admin exists, cannot remove is_admin
        User::where('id', '!=', $admin->id)->where('is_admin', true)->update(['is_admin' => false]);
        $lastAdminBlocked = $this->actingAs($admin)->put(route('admin.user.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_penyusun' => '1',
        ]);
        $lastAdminBlocked->assertSessionHasErrors('is_admin');
        $this->assertTrue((bool) $admin->fresh()->is_admin);

        // Regular non-admin user cannot self-elevate via admin.user.update or profile.update
        $regular = User::factory()->create(['is_admin' => false, 'is_reviewer' => false]);
        $this->actingAs($regular)->put(route('admin.user.update', $regular), [
            'name' => $regular->name,
            'email' => $regular->email,
            'is_admin' => '1',
            'is_reviewer' => '1',
        ])->assertForbidden();

        $this->actingAs($regular)->patch(route('profile.update'), [
            'name' => 'Updated Name',
            'email' => $regular->email,
            'is_admin' => 1,
            'is_reviewer' => 1,
        ]);
        $regular->refresh();
        $this->assertFalse((bool) $regular->is_admin);
        $this->assertFalse((bool) $regular->is_reviewer);
    }
}
