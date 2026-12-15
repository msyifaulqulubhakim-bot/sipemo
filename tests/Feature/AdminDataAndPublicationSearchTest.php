<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\PublicationModul;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminDataAndPublicationSearchTest extends TestCase
{
    use DatabaseTransactions;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'is_admin' => true,
            'is_active' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);
    }

    public function test_non_admin_cannot_access_the_four_admin_pages(): void
    {
        $penyusun = User::factory()->create(['is_penyusun' => true, 'auth_source' => User::AUTH_SOURCE_PORTAL, 'is_active' => true]);
        $lpm = User::factory()->create(['is_lpm' => true, 'is_active' => true]);
        $reviewer = User::factory()->create(['is_reviewer' => true, 'is_active' => true]);

        foreach ([$penyusun, $lpm, $reviewer] as $actor) {
            $this->actingAs($actor)->get(route('admin.jurusan.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.mata-kuliah.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.user.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.publication.index'))->assertForbidden();
        }
    }

    public function test_kelola_jurusan_search_empty_reset_and_pagination(): void
    {
        $admin = $this->createAdmin();

        $jTarget = Jurusan::create([
            'kode_jurusan' => 'JRS901',
            'nama_jurusan' => 'S1 PJJ Hukum Keluarga Islam Uji',
        ]);
        $jOther = Jurusan::create([
            'kode_jurusan' => 'JRS902',
            'nama_jurusan' => 'S2 PJJ Ekonomi Syariah Uji',
        ]);

        // Buat 12 jurusan matching untuk uji pagination 10 per halaman
        for ($i = 1; $i <= 12; $i++) {
            Jurusan::create([
                'kode_jurusan' => sprintf('PGJ%03d', $i),
                'nama_jurusan' => sprintf('Jurusan Paginasi Khusus %02d', $i),
            ]);
        }

        // Tanpa search tampil normal
        $all = $this->actingAs($admin)->get(route('admin.jurusan.index'));
        $all->assertOk();
        $all->assertSee('Pencarian');
        $all->assertSee('Filter');
        $all->assertSee('Reset');
        $all->assertSee('S1 PJJ Hukum Keluarga Islam Uji');
        $all->assertSee('S2 PJJ Ekonomi Syariah Uji');

        // Search nama jurusan
        $byName = $this->actingAs($admin)->get(route('admin.jurusan.index', ['search' => 'Hukum Keluarga Islam']));
        $byName->assertOk();
        $byName->assertSee($jTarget->nama_jurusan);
        $byName->assertDontSee($jOther->nama_jurusan);

        // Search kode jurusan
        $byCode = $this->actingAs($admin)->get(route('admin.jurusan.index', ['search' => 'JRS902']));
        $byCode->assertOk();
        $byCode->assertSee($jOther->nama_jurusan);
        $byCode->assertDontSee($jTarget->nama_jurusan);

        // Search tanpa hasil
        $empty = $this->actingAs($admin)->get(route('admin.jurusan.index', ['search' => 'TidakMungkinAda999']));
        $empty->assertOk();
        $empty->assertSee('Tidak ada data jurusan yang sesuai dengan pencarian.');

        // Pagination mempertahankan parameter search
        $page1 = $this->actingAs($admin)->get(route('admin.jurusan.index', ['search' => 'Jurusan Paginasi Khusus']));
        $page1->assertOk();
        $page1->assertSee('page=2', false);
        $page1->assertSee('search=Jurusan', false);

        $page2 = $this->actingAs($admin)->get(route('admin.jurusan.index', ['search' => 'Jurusan Paginasi Khusus', 'page' => 2]));
        $page2->assertOk();
        $page2->assertSee('Jurusan Paginasi Khusus');
        $page2->assertDontSee('S1 PJJ Hukum Keluarga Islam Uji');

        // Reset ke URL index tanpa query parameter mengembalikan daftar penuh
        $reset = $this->actingAs($admin)->get(route('admin.jurusan.index'));
        $reset->assertOk();
        $reset->assertSee('S1 PJJ Hukum Keluarga Islam Uji');
    }

    public function test_kelola_mata_kuliah_search_relations_order_reset_and_pagination(): void
    {
        $admin = $this->createAdmin();
        $reviewer = User::factory()->create(['is_reviewer' => true, 'is_active' => true]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'MKJ901',
            'nama_jurusan' => 'S1 PJJ PAI Relasi Uji',
        ]);

        $mkSem5 = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'MKU501',
            'nama_mata_kuliah' => 'Metodologi Riset Islam Sem 5',
            'semester' => 5,
            'sks' => 2,
        ]);
        $mkSem2 = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'MKU201',
            'nama_mata_kuliah' => 'Metodologi Riset Islam Sem 2',
            'semester' => 2,
            'sks' => 3,
        ]);
        $mkSem2->reviewers()->attach($reviewer->id, ['assigned_by' => $admin->id]);

        $mkOther = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'LAIN99',
            'nama_mata_kuliah' => 'Astronomi Terapan',
            'semester' => 4,
            'sks' => 2,
        ]);

        // 12 MK untuk uji pagination 10 per halaman
        for ($i = 1; $i <= 12; $i++) {
            MataKuliah::create([
                'jurusan_id' => $jurusan->id,
                'kode_mata_kuliah' => sprintf('PGMK%02d', $i),
                'nama_mata_kuliah' => sprintf('Mata Kuliah Paginasi %02d', $i),
                'semester' => ($i % 8) + 1,
                'sks' => 2,
            ]);
        }

        // Search berdasarkan nama: cek urutan semester asc & relasi jurusan + jumlah reviewer
        $byName = $this->actingAs($admin)->get(route('admin.mata-kuliah.index', ['search' => 'Metodologi Riset Islam']));
        $byName->assertOk();
        $byName->assertSeeInOrder([$mkSem2->nama_mata_kuliah, $mkSem5->nama_mata_kuliah]);
        $byName->assertSee($jurusan->nama_jurusan);
        $byName->assertSee('1 Reviewer');
        $byName->assertDontSee($mkOther->nama_mata_kuliah);

        // Search berdasarkan kode MK
        $byCode = $this->actingAs($admin)->get(route('admin.mata-kuliah.index', ['search' => 'LAIN99']));
        $byCode->assertOk();
        $byCode->assertSee($mkOther->nama_mata_kuliah);
        $byCode->assertDontSee($mkSem2->nama_mata_kuliah);

        // Pagination mempertahankan search
        $page1 = $this->actingAs($admin)->get(route('admin.mata-kuliah.index', ['search' => 'Mata Kuliah Paginasi']));
        $page1->assertOk();
        $page1->assertSee('page=2', false);
        $page1->assertSee('search=Mata', false);

        $page2 = $this->actingAs($admin)->get(route('admin.mata-kuliah.index', ['search' => 'Mata Kuliah Paginasi', 'page' => 2]));
        $page2->assertOk();
        $page2->assertSee('Mata Kuliah Paginasi');
        $page2->assertDontSee('Astronomi Terapan');

        // Reset kembali menampilkan semua
        $reset = $this->actingAs($admin)->get(route('admin.mata-kuliah.index'));
        $reset->assertOk();
        $reset->assertSee('Astronomi Terapan');
    }

    public function test_kelola_user_search_roles_reset_pagination_and_crud_preserved(): void
    {
        $admin = $this->createAdmin();

        $uPenyusun = User::factory()->create([
            'name' => 'Zaki Penyusun Uji',
            'email' => 'zaki.penyusun.' . uniqid() . '@uinssc.ac.id',
            'nidn' => '0488776655',
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_penyusun' => true,
            'is_active' => true,
        ]);
        $uLpm = User::factory()->create([
            'name' => 'Lestari LPM Uji',
            'email' => 'lestari.lpm.' . uniqid() . '@uinssc.ac.id',
            'username' => 'lpm_uji_' . uniqid(),
            'nidn' => null,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'is_lpm' => true,
            'is_active' => true,
        ]);
        $uReviewer = User::factory()->create([
            'name' => 'Hasan Reviewer Uji',
            'email' => 'hasan.reviewer.' . uniqid() . '@uinssc.ac.id',
            'nidn' => '0499887766',
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'is_reviewer' => true,
            'is_active' => true,
        ]);

        // 12 user paginasi
        for ($i = 1; $i <= 12; $i++) {
            User::factory()->create([
                'name' => sprintf('User Paginasi %02d', $i),
                'email' => 'user.paginasi.' . $i . '.' . uniqid() . '@uinssc.ac.id',
                'is_active' => true,
            ]);
        }

        // Search by name (plus badge role tampil)
        $byName = $this->actingAs($admin)->get(route('admin.user.index', ['search' => 'Zaki Penyusun Uji']));
        $byName->assertOk();
        $byName->assertSee('Zaki Penyusun Uji');
        $byName->assertSee('Penyusun');
        $byName->assertDontSee('Lestari LPM Uji');

        // Search by email
        $byEmail = $this->actingAs($admin)->get(route('admin.user.index', ['search' => $uLpm->email]));
        $byEmail->assertOk();
        $byEmail->assertSee('Lestari LPM Uji');
        $byEmail->assertSee('LPM');
        $byEmail->assertDontSee('Zaki Penyusun Uji');

        // Search by NIDN
        $byNidn = $this->actingAs($admin)->get(route('admin.user.index', ['search' => '0499887766']));
        $byNidn->assertOk();
        $byNidn->assertSee('Hasan Reviewer Uji');
        $byNidn->assertSee('Reviewer');
        $byNidn->assertDontSee('Zaki Penyusun Uji');

        // Search kosong hasil
        $noMatch = $this->actingAs($admin)->get(route('admin.user.index', ['search' => 'UserTidakDitemukan999']));
        $noMatch->assertOk();
        $noMatch->assertSee('Tidak ada user yang sesuai dengan pencarian.');

        // Pagination mempertahankan search
        $page1 = $this->actingAs($admin)->get(route('admin.user.index', ['search' => 'User Paginasi']));
        $page1->assertOk();
        $page1->assertSee('page=2', false);
        $page1->assertSee('search=User', false);

        // Reset mengembalikan daftar awal
        $reset = $this->actingAs($admin)->get(route('admin.user.index'));
        $reset->assertOk();
        $reset->assertSee($admin->name);

        // CRUD user (edit form) tetap berjalan tanpa gangguan
        $this->actingAs($admin)->get(route('admin.user.edit', $uLpm))->assertOk();
    }

    public function test_admin_publication_search_five_statuses_summary_pagination_and_actions(): void
    {
        Notification::fake();
        $admin = $this->createAdmin();
        $lpm = User::factory()->create(['is_lpm' => true, 'is_active' => true]);

        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);
        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Publikasi Uji ' . uniqid(),
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'active',
        ]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'PUB' . rand(100, 999),
            'nama_jurusan' => 'S1 PJJ PAI Publikasi Uji ' . uniqid(),
        ]);

        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'kode_mata_kuliah' => 'MKP' . rand(100, 999),
            'nama_mata_kuliah' => 'Pendidikan Karakter Uji',
            'semester' => 3,
            'sks' => 2,
        ]);

        $makeApp = function (string $nama, string $judul) use ($periode, $jurusan, $mk, $admin): PenyusunApplication {
            $email = strtolower(preg_replace('/[^a-z0-9]/i', '.', $nama)) . '.' . uniqid() . '@uinssc.ac.id';
            $nidn = (string) rand(10000000, 99999999);
            User::factory()->create([
                'name' => $nama,
                'email' => $email,
                'nidn' => $nidn,
                'auth_source' => User::AUTH_SOURCE_PORTAL,
                'is_penyusun' => true,
                'is_active' => true,
            ]);

            return PenyusunApplication::create([
                'periode_id' => $periode->id,
                'nama_penyusun' => $nama,
                'email' => $email,
                'no_wa' => '081234567890',
                'nidn' => $nidn,
                'judul_bahan_ajar' => $judul,
                'jurusan' => $jurusan->nama_jurusan,
                'semester' => 'Semester 3',
                'mata_kuliah' => $mk->nama_mata_kuliah,
                'mata_kuliah_id' => $mk->id,
                'status' => 'approved',
                'approved_at' => now(),
                'validated_by' => $admin->id,
            ]);
        };

        $makeApprovedDraft = function (PenyusunApplication $app, string $draftTitle) use ($mk, $lpm): FinalDraft {
            return FinalDraft::create([
                'penyusun_application_id' => $app->id,
                'mata_kuliah_id' => $mk->id,
                'judul_modul' => $draftTitle,
                'file_path' => 'final_drafts/test.docx',
                'file_name' => 'test.docx',
                'status' => 'approved',
                'lpm_validated_at' => now(),
                'lpm_validated_by' => $lpm->id,
                'uploaded_at' => now(),
            ]);
        };

        $makePub = function (PenyusunApplication $app, FinalDraft $draft, string $pubTitle, string $status) use ($admin): PublicationModul {
            return PublicationModul::create([
                'penyusun_application_id' => $app->id,
                'final_draft_id' => $draft->id,
                'judul_modul' => $pubTitle,
                'final_modul_file_path' => 'publications/final.pdf',
                'final_modul_file_name' => 'final.pdf',
                'sertifikat_hki_file_path' => 'publications/hki.pdf',
                'sertifikat_hki_file_name' => 'hki.pdf',
                'nama_bank' => 'BSI',
                'nomor_rekening' => '1234567890',
                'nama_pemilik_rekening' => $app->nama_penyusun,
                'nik' => '1234567890123456',
                'npwp' => '123456789012345',
                'status' => $status,
                'uploaded_at' => now(),
                'validated_at' => $status === 'pending' ? null : now(),
                'validated_by' => $status === 'pending' ? null : $admin->id,
            ]);
        };

        // 1. approved
        $appApproved = $makeApp('Penyusun Pub Approved', 'Modul Dasar Approved');
        $draftApproved = $makeApprovedDraft($appApproved, 'Draft Approved');
        $pubApproved = $makePub($appApproved, $draftApproved, 'Publikasi Spesifik Disetujui', 'approved');

        // 2. rejected
        $appRejected = $makeApp('Penyusun Pub Rejected', 'Modul Dasar Rejected');
        $draftRejected = $makeApprovedDraft($appRejected, 'Draft Rejected');
        $makePub($appRejected, $draftRejected, 'Publikasi Spesifik Ditolak', 'rejected');

        // 3. pending
        $appPending = $makeApp('Penyusun Pub Pending', 'Modul Dasar Pending');
        $draftPending = $makeApprovedDraft($appPending, 'Draft Pending');
        $pubPending = $makePub($appPending, $draftPending, 'Publikasi Spesifik Menunggu', 'pending');

        // 4. siap_upload (Final draft approved LPM, belum ada publikasi)
        $appSiap = $makeApp('Penyusun Siap Upload', 'Modul Siap Upload Khusus');
        $draftSiap = $makeApprovedDraft($appSiap, 'Draft Siap Upload');

        // 5. belum_tersedia (Belum ada final draft approved LPM maupun publikasi)
        $appBelum = $makeApp('Penyusun Belum Tersedia', 'Modul Belum Tersedia Khusus');

        // Ambil baseline summary
        $baselineRes = $this->actingAs($admin)->get(route('admin.publication.index'));
        $baselineRes->assertOk();
        $baselineSummary = $baselineRes->viewData('summary');

        // Search nama penyusun + cek summary tetap sama & jurusan tampil
        $searchAuthor = $this->actingAs($admin)->get(route('admin.publication.index', ['search' => 'Penyusun Pub Approved']));
        $searchAuthor->assertOk();
        $searchAuthor->assertSee('Penyusun Pub Approved');
        $searchAuthor->assertSee($jurusan->nama_jurusan);
        $searchAuthor->assertDontSee('Penyusun Pub Rejected');
        $searchAuthor->assertDontSee('Penyusun Siap Upload');
        $this->assertEquals($baselineSummary, $searchAuthor->viewData('summary'));

        // Search judul modul dari PublicationModul
        $searchTitle = $this->actingAs($admin)->get(route('admin.publication.index', ['search' => 'Publikasi Spesifik Menunggu']));
        $searchTitle->assertOk();
        $searchTitle->assertSee('Penyusun Pub Pending');
        $searchTitle->assertDontSee('Penyusun Pub Approved');

        // Filter 5 status
        $fApproved = $this->actingAs($admin)->get(route('admin.publication.index', ['status' => 'approved']));
        $fApproved->assertOk()->assertSee('Penyusun Pub Approved')->assertDontSee('Penyusun Pub Rejected')->assertDontSee('Penyusun Siap Upload');

        $fRejected = $this->actingAs($admin)->get(route('admin.publication.index', ['status' => 'rejected']));
        $fRejected->assertOk()->assertSee('Penyusun Pub Rejected')->assertDontSee('Penyusun Pub Approved');

        $fPending = $this->actingAs($admin)->get(route('admin.publication.index', ['status' => 'pending']));
        $fPending->assertOk()->assertSee('Penyusun Pub Pending')->assertDontSee('Penyusun Pub Approved');

        $fSiap = $this->actingAs($admin)->get(route('admin.publication.index', ['status' => 'siap_upload']));
        $fSiap->assertOk()->assertSee('Penyusun Siap Upload')->assertDontSee('Penyusun Pub Approved')->assertDontSee('Penyusun Belum Tersedia');

        $fBelum = $this->actingAs($admin)->get(route('admin.publication.index', ['status' => 'belum_tersedia']));
        $fBelum->assertOk()->assertSee('Penyusun Belum Tersedia')->assertDontSee('Penyusun Siap Upload')->assertDontSee('Penyusun Pub Approved');

        // Gabungan search + status
        $combo = $this->actingAs($admin)->get(route('admin.publication.index', [
            'search' => 'Penyusun Pub',
            'status' => 'pending',
        ]));
        $combo->assertOk()->assertSee('Penyusun Pub Pending')->assertDontSee('Penyusun Pub Approved');

        // Tombol aksi Validasi dan Lihat Draft tetap bekerja
        $fPending->assertSee(route('admin.publication.show', $pubPending), false);
        $fSiap->assertSee(route('admin.final-draft.show', $draftSiap), false);
        $this->actingAs($admin)->get(route('admin.publication.show', $pubPending))->assertOk();
        $this->actingAs($admin)->post(route('admin.publication.validate', $pubPending), [
            'status' => 'approved',
            'catatan_admin' => 'Validasi publikasi oke.',
        ])->assertRedirect();
        $this->assertEquals('approved', $pubPending->fresh()->status);

        // Pagination 15 per halaman mempertahankan search & status
        for ($i = 1; $i <= 17; $i++) {
            $pApp = $makeApp(sprintf('Dosen Pub Page %02d', $i), sprintf('Modul Pub Page Khusus %02d', $i));
            $pDraft = $makeApprovedDraft($pApp, sprintf('Draft Pub Page %02d', $i));
            $makePub($pApp, $pDraft, sprintf('Publikasi Page Khusus %02d', $i), 'approved');
        }

        $pubPage1 = $this->actingAs($admin)->get(route('admin.publication.index', [
            'search' => 'Dosen Pub Page',
            'status' => 'approved',
        ]));
        $pubPage1->assertOk();
        $pubPage1->assertSee('page=2', false);
        $pubPage1->assertSee('search=Dosen', false);
        $pubPage1->assertSee('status=approved', false);

        $pubPage2 = $this->actingAs($admin)->get(route('admin.publication.index', [
            'search' => 'Dosen Pub Page',
            'status' => 'approved',
            'page' => 2,
        ]));
        $pubPage2->assertOk();
        $pubPage2->assertSee('Dosen Pub Page');
        $pubPage2->assertDontSee('Penyusun Belum Tersedia');

        // Reset tanpa parameter search & status mengembalikan daftar lengkap (22 hasil terpaginasi, terbaru di halaman 1 dan terlama di halaman 2)
        $resetPage1 = $this->actingAs($admin)->get(route('admin.publication.index'));
        $resetPage1->assertOk()->assertSee('Dosen Pub Page 17');
        $resetPage1->assertDontSee('search=Dosen');

        $resetPage2 = $this->actingAs($admin)->get(route('admin.publication.index', ['page' => 2]));
        $resetPage2->assertOk()->assertSee('Penyusun Belum Tersedia');
        $this->assertNotNull($pubApproved->fresh());
    }
}
