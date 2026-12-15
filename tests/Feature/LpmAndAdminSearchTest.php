<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\TahapPenyusunan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LpmAndAdminSearchTest extends TestCase
{
    use DatabaseTransactions;

    private function createAcademicSetup(): array
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Search Test ' . uniqid(),
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addMonths(2)->toDateString(),
            'status' => 'active',
        ]);

        $tahaps = [];
        for ($i = 1; $i <= 4; $i++) {
            $tahaps[$i] = TahapPenyusunan::create([
                'periode_id' => $periode->id,
                'tahap' => $i,
                'nama_tahap' => "Tahap {$i}",
                'nama_periode' => $periode->nama_periode,
                'tanggal_mulai' => now()->subDay()->toDateString(),
                'tanggal_selesai' => now()->addDays(15)->toDateString(),
                'status' => $i === 1 ? TahapPenyusunan::STATUS_ACTIVE : TahapPenyusunan::STATUS_INACTIVE,
            ]);
        }

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'SEARCH' . rand(100, 999),
            'nama_jurusan' => 'S1 PJJ PAI Uji Search ' . uniqid(),
        ]);

        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'Metodologi Pencarian',
            'kode_mata_kuliah' => 'MPC' . rand(100, 999),
            'semester' => 1,
            'sks' => 2,
        ]);

        return [$periode, $tahaps, $jurusan, $mk];
    }

    private function createApprovedApplication(
        PeriodePenyusunan $periode,
        MataKuliah $mk,
        Jurusan $jurusan,
        string $nama,
        string $judul,
        string $status = 'approved',
        ?int $validatedBy = null
    ): PenyusunApplication {
        return PenyusunApplication::create([
            'periode_id' => $periode->id,
            'nama_penyusun' => $nama,
            'email' => strtolower(preg_replace('/[^a-z0-9]/i', '.', $nama)) . '.' . uniqid() . '@uinssc.ac.id',
            'no_wa' => '081234567890',
            'nidn' => (string) rand(10000000, 99999999),
            'judul_bahan_ajar' => $judul,
            'jurusan' => $jurusan->nama_jurusan,
            'semester' => 'Semester 1',
            'mata_kuliah' => $mk->nama_mata_kuliah,
            'mata_kuliah_id' => $mk->id,
            'status' => $status,
            'approved_at' => $status === 'approved' ? now() : null,
            'validated_by' => $status === 'approved' ? $validatedBy : null,
        ]);
    }

    public function test_lpm_final_draft_search_filter_reset_scope_and_actions(): void
    {
        Notification::fake();
        [$periode, $tahaps, $jurusan, $mk] = $this->createAcademicSetup();

        $lpm = User::factory()->create(['is_lpm' => true, 'is_active' => true]);
        $penyusunRoleOnly = User::factory()->create(['is_penyusun' => true, 'auth_source' => User::AUTH_SOURCE_PORTAL, 'is_active' => true]);

        $appReady = $this->createApprovedApplication($periode, $mk, $jurusan, 'Dr. Ahmad Alfarisi', 'Modul Fiqih Kontemporer');
        $draftReady = FinalDraft::create([
            'penyusun_application_id' => $appReady->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Fiqih Kontemporer',
            'file_path' => 'final_drafts/fiqih.docx',
            'file_name' => 'fiqih.docx',
            'status' => 'approved_by_reviewer',
            'uploaded_at' => now(),
        ]);

        $appApproved = $this->createApprovedApplication($periode, $mk, $jurusan, 'Prof. Siti Aminah', 'Modul Ushul Tarbiyah');
        FinalDraft::create([
            'penyusun_application_id' => $appApproved->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Ushul Tarbiyah',
            'file_path' => 'final_drafts/ushul.docx',
            'file_name' => 'ushul.docx',
            'status' => 'approved',
            'lpm_validated_by' => $lpm->id,
            'lpm_validated_at' => now(),
            'uploaded_at' => now(),
        ]);

        // Data di luar kewenangan (pengajuan penyusun belum disetujui) tidak boleh muncul walau dicari
        $this->createApprovedApplication($periode, $mk, $jurusan, 'Pending Ahmad Rahasia', 'Modul Rahasia Pending', 'pending');

        // Akses non-LPM ditolak
        $this->actingAs($penyusunRoleOnly)->get(route('lpm.final-draft.index'))->assertForbidden();

        // Search berdasarkan judul modul
        $byTitle = $this->actingAs($lpm)->get(route('lpm.final-draft.index', ['search' => 'Fiqih Kontemporer']));
        $byTitle->assertOk();
        $byTitle->assertSee('Dr. Ahmad Alfarisi');
        $byTitle->assertDontSee('Prof. Siti Aminah');
        $byTitle->assertDontSee('Pending Ahmad Rahasia');

        // Search berdasarkan nama penyusun + pastikan pending application tetap tersaring
        $byAuthor = $this->actingAs($lpm)->get(route('lpm.final-draft.index', ['search' => 'Ahmad']));
        $byAuthor->assertOk();
        $byAuthor->assertSee('Dr. Ahmad Alfarisi');
        $byAuthor->assertDontSee('Pending Ahmad Rahasia');

        // Filter status sesuai status LPM
        $byStatus = $this->actingAs($lpm)->get(route('lpm.final-draft.index', ['status' => 'approved']));
        $byStatus->assertOk();
        $byStatus->assertSee('Prof. Siti Aminah');
        $byStatus->assertDontSee('Dr. Ahmad Alfarisi');

        // Tombol Reset mengembalikan seluruh daftar kewenangan LPM
        $resetResponse = $this->actingAs($lpm)->get(route('lpm.final-draft.index'));
        $resetResponse->assertOk();
        $resetResponse->assertSee('Dr. Ahmad Alfarisi');
        $resetResponse->assertSee('Prof. Siti Aminah');
        $resetResponse->assertSee('Pencarian');
        $resetResponse->assertSee('Filter Status');
        $resetResponse->assertSee('Reset');

        // Tindakan LPM yang sudah ada (show & validate) tetap berfungsi normal
        $this->actingAs($lpm)->get(route('lpm.final-draft.show', $draftReady))->assertOk();
        $this->actingAs($lpm)
            ->post(route('lpm.final-draft.validate', $draftReady), [
                'status' => 'approved',
                'catatan_lpm' => 'Layak terbit.',
            ])
            ->assertRedirect(route('lpm.final-draft.index'));
        $this->assertEquals('approved', $draftReady->fresh()->status);
    }

    public function test_admin_final_draft_and_modul_search_filter_reset_scope_and_actions(): void
    {
        Notification::fake();
        [$periode, $tahaps, $jurusan, $mk] = $this->createAcademicSetup();

        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $lpmOnly = User::factory()->create(['is_lpm' => true, 'is_active' => true]);

        $appOne = $this->createApprovedApplication($periode, $mk, $jurusan, 'Dr. Budi Santoso', 'Modul Akhlak Mulia', 'approved', $admin->id);
        $modulPending = Modul::create([
            'penyusun_application_id' => $appOne->id,
            'mata_kuliah_id' => $mk->id,
            'tahap_id' => $tahaps[1]->id,
            'nomor_modul' => 1,
            'judul_modul' => 'Bab 1 Akhlak Tasawuf',
            'file_path' => 'moduls/bab1.docx',
            'file_name' => 'bab1.docx',
            'status' => 'pending',
            'uploaded_at' => now(),
        ]);
        $draftOne = FinalDraft::create([
            'penyusun_application_id' => $appOne->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Akhlak Mulia',
            'file_path' => 'final_drafts/akhlak.docx',
            'file_name' => 'akhlak.docx',
            'status' => 'approved_by_reviewer',
            'uploaded_at' => now(),
        ]);

        $appTwo = $this->createApprovedApplication($periode, $mk, $jurusan, 'Dra. Ratna Dewi', 'Modul Tafsir Tematik');
        Modul::create([
            'penyusun_application_id' => $appTwo->id,
            'mata_kuliah_id' => $mk->id,
            'tahap_id' => $tahaps[1]->id,
            'nomor_modul' => 1,
            'judul_modul' => 'Bab 1 Tafsir Ilmi',
            'file_path' => 'moduls/tafsir1.docx',
            'file_name' => 'tafsir1.docx',
            'status' => 'rejected',
            'uploaded_at' => now(),
        ]);
        FinalDraft::create([
            'penyusun_application_id' => $appTwo->id,
            'mata_kuliah_id' => $mk->id,
            'judul_modul' => 'Final Draft Tafsir Tematik',
            'file_path' => 'final_drafts/tafsir.docx',
            'file_name' => 'tafsir.docx',
            'status' => 'rejected',
            'uploaded_at' => now(),
        ]);

        // Aplikasi penyusun belum approved tidak boleh muncul di kedua halaman Admin
        $this->createApprovedApplication($periode, $mk, $jurusan, 'Ditolak Budi', 'Modul Ditolak Akhlak', 'rejected');

        // Akses non-Admin ditolak
        $this->actingAs($lpmOnly)->get(route('admin.final-draft.index'))->assertForbidden();
        $this->actingAs($lpmOnly)->get(route('admin.modul.index'))->assertForbidden();

        // 1. /admin/final-draft: cari judul & nama, filter status, reset
        $adminFdSearch = $this->actingAs($admin)->get(route('admin.final-draft.index', ['search' => 'Akhlak']));
        $adminFdSearch->assertOk();
        $adminFdSearch->assertSee('Dr. Budi Santoso');
        $adminFdSearch->assertDontSee('Dra. Ratna Dewi');
        $adminFdSearch->assertDontSee('Ditolak Budi');

        $adminFdStatus = $this->actingAs($admin)->get(route('admin.final-draft.index', ['status' => 'rejected']));
        $adminFdStatus->assertOk();
        $adminFdStatus->assertSee('Dra. Ratna Dewi');
        $adminFdStatus->assertDontSee('Dr. Budi Santoso');

        $adminFdReset = $this->actingAs($admin)->get(route('admin.final-draft.index'));
        $adminFdReset->assertOk();
        $adminFdReset->assertSee('Dr. Budi Santoso');
        $adminFdReset->assertSee('Dra. Ratna Dewi');

        // 2. /admin/modul: cari judul & nama, filter status, reset
        $adminModulSearch = $this->actingAs($admin)->get(route('admin.modul.index', ['search' => 'Ratna Dewi']));
        $adminModulSearch->assertOk();
        $adminModulSearch->assertSee('Dra. Ratna Dewi');
        $adminModulSearch->assertDontSee('Dr. Budi Santoso');

        $adminModulByChildTitle = $this->actingAs($admin)->get(route('admin.modul.index', ['search' => 'Akhlak Tasawuf']));
        $adminModulByChildTitle->assertOk();
        $adminModulByChildTitle->assertSee('Dr. Budi Santoso');
        $adminModulByChildTitle->assertDontSee('Dra. Ratna Dewi');

        $adminModulStatus = $this->actingAs($admin)->get(route('admin.modul.index', ['status' => 'pending']));
        $adminModulStatus->assertOk();
        $adminModulStatus->assertSee('Dr. Budi Santoso');
        $adminModulStatus->assertDontSee('Dra. Ratna Dewi');

        $adminModulReset = $this->actingAs($admin)->get(route('admin.modul.index'));
        $adminModulReset->assertOk();
        $adminModulReset->assertSee('Dr. Budi Santoso');
        $adminModulReset->assertSee('Dra. Ratna Dewi');

        // Tindakan Admin yang sudah ada (detail & approve modul) tetap berfungsi normal
        $this->actingAs($admin)->get(route('admin.final-draft.show', $draftOne))->assertOk();
        $this->actingAs($admin)->get(route('admin.modul.show', $appOne->id))->assertOk();
        $this->actingAs($admin)->post(route('admin.modul.approve', $modulPending))->assertRedirect();
        $this->assertEquals('approved', $modulPending->fresh()->status);
    }

    public function test_pagination_preserves_search_and_status_parameters_on_lpm_and_admin(): void
    {
        [$periode, $tahaps, $jurusan, $mk] = $this->createAcademicSetup();

        $lpm = User::factory()->create(['is_lpm' => true, 'is_active' => true]);
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);

        // Buat 18 penyusun cocok kata kunci & status agar terbagi ke > 1 halaman (paginate 15)
        for ($i = 1; $i <= 18; $i++) {
            $app = $this->createApprovedApplication(
                $periode,
                $mk,
                $jurusan,
                sprintf('Dosen Paginasi %02d', $i),
                sprintf('Modul Paginasi Khusus %02d', $i)
            );
            FinalDraft::create([
                'penyusun_application_id' => $app->id,
                'mata_kuliah_id' => $mk->id,
                'judul_modul' => sprintf('Draft Paginasi Khusus %02d', $i),
                'file_path' => "final_drafts/p{$i}.docx",
                'file_name' => "p{$i}.docx",
                'status' => 'approved_by_reviewer',
                'uploaded_at' => now()->subMinutes(20 - $i),
            ]);
            Modul::create([
                'penyusun_application_id' => $app->id,
                'mata_kuliah_id' => $mk->id,
                'tahap_id' => $tahaps[1]->id,
                'nomor_modul' => 1,
                'judul_modul' => sprintf('Bab Paginasi Khusus %02d', $i),
                'file_path' => "moduls/p{$i}.docx",
                'file_name' => "p{$i}.docx",
                'status' => 'pending',
                'uploaded_at' => now()->subMinutes(20 - $i),
            ]);
        }

        // Item pengganggu yang tidak boleh ikut
        $this->createApprovedApplication($periode, $mk, $jurusan, 'Dosen Lain Terpisah', 'Modul Lain Terpisah');

        // Halaman 1 LPM membawa query search & status pada link halaman 2
        $lpmPage1 = $this->actingAs($lpm)->get(route('lpm.final-draft.index', [
            'search' => 'Paginasi Khusus',
            'status' => 'approved_by_reviewer',
        ]));
        $lpmPage1->assertOk();
        $lpmPage1->assertSee('search=Paginasi', false);
        $lpmPage1->assertSee('status=approved_by_reviewer', false);
        $lpmPage1->assertSee('page=2', false);
        $lpmPage1->assertDontSee('Dosen Lain Terpisah');

        // Halaman 2 LPM tetap mempertahankan filter
        $lpmPage2 = $this->actingAs($lpm)->get(route('lpm.final-draft.index', [
            'search' => 'Paginasi Khusus',
            'status' => 'approved_by_reviewer',
            'page' => 2,
        ]));
        $lpmPage2->assertOk();
        $lpmPage2->assertSee('Dosen Paginasi');
        $lpmPage2->assertDontSee('Dosen Lain Terpisah');

        // Halaman 1 & 2 Admin Final Draft
        $adminFdPage1 = $this->actingAs($admin)->get(route('admin.final-draft.index', [
            'search' => 'Paginasi Khusus',
            'status' => 'approved_by_reviewer',
        ]));
        $adminFdPage1->assertOk();
        $adminFdPage1->assertSee('search=Paginasi', false);
        $adminFdPage1->assertSee('status=approved_by_reviewer', false);
        $adminFdPage1->assertSee('page=2', false);

        $adminFdPage2 = $this->actingAs($admin)->get(route('admin.final-draft.index', [
            'search' => 'Paginasi Khusus',
            'status' => 'approved_by_reviewer',
            'page' => 2,
        ]));
        $adminFdPage2->assertOk();
        $adminFdPage2->assertSee('Dosen Paginasi');
        $adminFdPage2->assertDontSee('Dosen Lain Terpisah');

        // Halaman 1 & 2 Admin Modul
        $adminModulPage1 = $this->actingAs($admin)->get(route('admin.modul.index', [
            'search' => 'Paginasi Khusus',
            'status' => 'pending',
        ]));
        $adminModulPage1->assertOk();
        $adminModulPage1->assertSee('search=Paginasi', false);
        $adminModulPage1->assertSee('status=pending', false);
        $adminModulPage1->assertSee('page=2', false);

        $adminModulPage2 = $this->actingAs($admin)->get(route('admin.modul.index', [
            'search' => 'Paginasi Khusus',
            'status' => 'pending',
            'page' => 2,
        ]));
        $adminModulPage2->assertOk();
        $adminModulPage2->assertSee('Dosen Paginasi');
        $adminModulPage2->assertDontSee('Dosen Lain Terpisah');
    }
}
