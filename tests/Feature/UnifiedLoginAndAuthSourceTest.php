<?php

namespace Tests\Feature;

use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\ReviewerApplication;
use App\Models\User;
use App\Notifications\PenyusunApprovedNotification;
use App\Notifications\ReviewerApprovedNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UnifiedLoginAndAuthSourceTest extends TestCase
{
    use DatabaseTransactions;

    private function fakePortalSuccess(string $nip, string $nidn, string $email, string $name = 'Dosen Portal'): void
    {
        Http::fake([
            '*/api/v2/portal/login' => Http::response([
                'status' => true,
                'message' => 'Login berhasil',
                'data' => ['token' => 'portal-token-123'],
            ], 200),
            '*/api/v2/profil' => Http::response([
                'status' => true,
                'data' => [
                    'username' => $nip,
                    'nama' => $name,
                    'nip' => $nip,
                    'nidn' => $nidn,
                    'email' => $email,
                ],
            ], 200),
            '*/api/v2/logout' => Http::response([
                'status' => true,
            ], 200),
        ]);
    }

    private function fakePortalFailed(): void
    {
        Http::fake([
            '*/api/v2/portal/login' => Http::response([
                'status' => false,
                'message' => 'Username atau password salah.',
            ], 401),
        ]);
    }

    public function test_1_dosen_portal_login_valid(): void
    {
        $nip = '198701012015011001';
        $nidn = '0401018701';
        $email = 'dosen.portal.' . uniqid() . '@uinssc.ac.id';

        $dosen = User::factory()->create([
            'name' => 'Dosen Portal',
            'email' => $email,
            'username' => null,
            'nip' => $nip,
            'nidn' => $nidn,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'password' => Hash::make('local-secret-should-never-work'),
            'is_penyusun' => true,
            'is_active' => true,
        ]);

        // Password Portal valid berhasil login dan mengarah ke dashboard Penyusun
        $this->fakePortalSuccess($nip, $nidn, $email);
        $okResp = $this->post(route('login'), [
            'identity' => $nip,
            'password' => 'portal-password',
        ]);
        $this->assertAuthenticatedAs($dosen);
        $okResp->assertRedirect(route('penyusun.dashboard', absolute: false));
    }

    public function test_2_dosen_portal_login_invalid_without_local_fallback(): void
    {
        $nip = '198701012015011009';
        $nidn = '0401018709';
        $email = 'dosen.portal.fail.' . uniqid() . '@uinssc.ac.id';

        User::factory()->create([
            'name' => 'Dosen Portal',
            'email' => $email,
            'username' => null,
            'nip' => $nip,
            'nidn' => $nidn,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'password' => Hash::make('local-secret-should-never-work'),
            'is_penyusun' => true,
            'is_active' => true,
        ]);

        // Password lokal tidak boleh diterima untuk akun portal
        $this->fakePortalFailed();
        $badResp = $this->post(route('login'), [
            'identity' => $nidn,
            'password' => 'local-secret-should-never-work',
        ]);
        $this->assertGuest();
        $badResp->assertSessionHasErrors('identity');
    }

    public function test_3_and_4_reviewer_local_login_with_nidn_valid_and_invalid(): void
    {
        Http::fake();
        $nidn = '0499887766';
        $reviewer = User::factory()->create([
            'email' => 'reviewer.lokal.' . uniqid() . '@example.com',
            'username' => null,
            'nip' => null,
            'nidn' => $nidn,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => Hash::make('sipemo-pass'),
            'is_reviewer' => true,
            'is_active' => true,
        ]);

        // Password salah ditolak tanpa memanggil Portal
        $failResp = $this->post(route('login'), [
            'identity' => $nidn,
            'password' => 'salah',
        ]);
        $this->assertGuest();
        $failResp->assertSessionHasErrors('identity');
        Http::assertNothingSent();

        // Password benar berhasil login ke dashboard Reviewer
        $okResp = $this->post(route('login'), [
            'identity' => $nidn,
            'password' => 'sipemo-pass',
        ]);
        $this->assertAuthenticatedAs($reviewer);
        $okResp->assertRedirect(route('reviewer.dashboard', absolute: false));
        Http::assertNothingSent();
    }

    public function test_5_and_6_admin_pjj_and_lpm_login_with_internal_username_and_null_nip_nidn(): void
    {
        Http::fake();

        $adminUsername = 'admin_pjj_test_' . uniqid();
        $lpmUsername = 'lpm_test_' . uniqid();

        $admin = User::factory()->create([
            'username' => $adminUsername,
            'nip' => null,
            'nidn' => null,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => Hash::make('admin-secret'),
            'is_admin' => true,
            'is_active' => true,
        ]);

        $lpm = User::factory()->create([
            'username' => $lpmUsername,
            'nip' => null,
            'nidn' => null,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => Hash::make('lpm-secret'),
            'is_lpm' => true,
            'is_active' => true,
        ]);

        $adminResp = $this->post(route('login'), [
            'identity' => $adminUsername,
            'password' => 'admin-secret',
        ]);
        $this->assertAuthenticatedAs($admin);
        $adminResp->assertRedirect(route('admin.dashboard', absolute: false));
        $this->post('/logout');

        $lpmResp = $this->post(route('login'), [
            'identity' => $lpmUsername,
            'password' => 'lpm-secret',
        ]);
        $this->assertAuthenticatedAs($lpm);
        $lpmResp->assertRedirect(route('lpm.dashboard', absolute: false));
        Http::assertNothingSent();
    }

    public function test_7_and_8_inactive_account_cannot_login_and_unapproved_roleless_cannot_access_role_routes(): void
    {
        Http::fake();

        $inactiveLocal = User::factory()->create([
            'username' => 'nonaktif_' . uniqid(),
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => Hash::make('secret123'),
            'is_reviewer' => true,
            'is_active' => false,
        ]);

        $resp = $this->post(route('login'), [
            'identity' => $inactiveLocal->username,
            'password' => 'secret123',
        ]);
        $this->assertGuest();
        $resp->assertSessionHasErrors('identity');

        // Middleware juga menolak akun nonaktif
        $this->actingAs($inactiveLocal)->get(route('reviewer.dashboard'))->assertForbidden();

        // Akun tanpa role tidak boleh mengakses rute role manapun
        $roleless = User::factory()->create([
            'is_admin' => false,
            'is_penyusun' => false,
            'is_lpm' => false,
            'is_reviewer' => false,
            'is_active' => true,
        ]);
        $this->actingAs($roleless)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($roleless)->get(route('penyusun.dashboard'))->assertForbidden();
        $this->actingAs($roleless)->get(route('lpm.dashboard'))->assertForbidden();
        $this->actingAs($roleless)->get(route('reviewer.dashboard'))->assertForbidden();
    }

    public function test_9_and_10_and_15_dosen_portal_can_have_dual_role_without_duplicate_user_and_keeps_portal_auth(): void
    {
        Storage::fake('public');
        Notification::fake();
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $admin = User::factory()->create(['is_admin' => true]);
        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Dual Role',
            'tanggal_mulai' => now()->subDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(20)->toDateString(),
            'status' => 'active',
        ]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'DRL' . rand(100, 999),
            'nama_jurusan' => 'PJJ Pendidikan Agama Islam',
        ]);
        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'Fiqih Dual Role',
            'kode_mata_kuliah' => 'FDR' . rand(100, 999),
            'semester' => 3,
            'sks' => 3,
        ]);

        $nip = '198802022016011002';
        $nidn = '0402028802';
        $email = 'dosen.ganda.' . uniqid() . '@uinssc.ac.id';

        // Dosen sudah login Portal sebelumnya dan memiliki role Penyusun
        $dosen = User::factory()->create([
            'name' => 'Dr. Dosen Ganda',
            'email' => $email,
            'username' => null,
            'nip' => $nip,
            'nidn' => $nidn,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_penyusun' => true,
            'is_reviewer' => false,
            'is_active' => true,
        ]);

        // Mengajukan pendaftaran Reviewer menggunakan form yang berjalan saat ini
        $certFile = UploadedFile::fake()->createWithContent('sertifikat.pdf', "%PDF-1.4\nSertifikat Reviewer Uji\n%%EOF");
        $revApplyResp = $this->from(route('reviewer.apply.create'))->post(route('reviewer.apply.store'), [
            'nama_reviewer' => 'Dr. Dosen Ganda',
            'email' => $email,
            'no_wa' => '081234567891',
            'nip' => $nip,
            'nidn' => $nidn,
            'sertifikasi' => $certFile,
            'setuju_informasi' => '1',
        ]);
        $revApplyResp->assertRedirect(route('home'));

        $revApp = ReviewerApplication::where('email', $email)->firstOrFail();

        // Admin menyetujui pendaftaran Reviewer
        $approveResp = $this->actingAs($admin)->post(route('admin.reviewer.approve', $revApp), [
            'mata_kuliah_ids' => [$mk->id],
        ]);
        $approveResp->assertRedirect(route('admin.reviewer.show', $revApp));

        // Tidak ada akun duplikat, role penyusun tetap ada, role reviewer bertambah, auth_source tetap portal
        $this->assertEquals(1, User::where('email', $email)->count());
        $this->assertEquals(1, User::where('nidn', $nidn)->count());

        $dosen->refresh();
        $this->assertTrue($dosen->is_penyusun);
        $this->assertTrue($dosen->is_reviewer);
        $this->assertEquals(User::AUTH_SOURCE_PORTAL, $dosen->auth_source);

        // Notifikasi email dikirim ke alamat email aplikasi
        Notification::assertSentOnDemand(ReviewerApprovedNotification::class);

        // Tetap bisa login menggunakan password Portal dan mengakses dashboard Penyusun & Reviewer
        auth()->logout();
        $this->fakePortalSuccess($nip, $nidn, $email, 'Dr. Dosen Ganda');
        $loginResp = $this->post(route('login'), [
            'identity' => $nidn,
            'password' => 'portal-password',
        ]);
        $this->assertAuthenticatedAs($dosen);
        $loginResp->assertRedirect(route('penyusun.dashboard', absolute: false));

        $this->actingAs($dosen)->get(route('penyusun.dashboard'))->assertOk();
        $this->actingAs($dosen)->get(route('reviewer.dashboard'))->assertOk();
    }

    public function test_11_12_13_14_penyusun_and_reviewer_forms_validation_and_approval_preserve_portal_auth(): void
    {
        Storage::fake('public');
        Notification::fake();
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $admin = User::factory()->create(['is_admin' => true]);
        PeriodePenyusunan::create([
            'nama_periode' => 'Periode Form Test',
            'tanggal_mulai' => now()->subDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(20)->toDateString(),
            'status' => 'active',
        ]);

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'PJJPAI-S1',
            'nama_jurusan' => 'S1 PJJ Pendidikan Agama Islam',
        ]);
        $mk = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'Ilmu Kalam Uji',
            'kode_mata_kuliah' => 'IKU' . rand(100, 999),
            'semester' => 1,
            'sks' => 2,
        ]);

        // Guest tidak boleh membuka/mengirim form Penyusun; diarahkan ke login atau 403
        $this->get(route('penyusun.apply.create'))->assertRedirect(route('login'));
        $this->post(route('penyusun.apply.store'), [])->assertForbidden();

        // Akun local tidak boleh membuka atau mengirim pengajuan Penyusun
        $localViewer = User::factory()->create([
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'is_reviewer' => true,
            'is_active' => true,
        ]);
        $this->actingAs($localViewer)->get(route('penyusun.apply.create'))->assertForbidden();
        $this->actingAs($localViewer)->post(route('penyusun.apply.store'), [
            'nama_penyusun' => $localViewer->name,
            'email' => $localViewer->email,
            'no_wa' => '081234567899',
            'nip' => '199103032018011009',
            'nidn' => '0403039109',
            'judul_bahan_ajar' => 'Modul Local Ditolak',
            'jurusan_id' => $jurusan->id,
            'mata_kuliah_id' => $mk->id,
            'setuju_informasi' => '1',
            'setuju_pelaksanaan' => '1',
            'setuju_jml_modul' => '1',
            'setuju_pembiayaan' => '1',
        ])->assertForbidden();

        // Form Reviewer tetap terbuka untuk publik
        $this->get(route('reviewer.apply.create'))->assertOk()->assertSee('Pendaftaran Reviewer Modul');

        // Form Penyusun dapat diakses setelah login melalui Portal Kampus
        $penyusunEmail = 'penyusun.baru.' . uniqid() . '@uinssc.ac.id';
        $portalApplicant = User::factory()->create([
            'name' => 'Penyusun Baru',
            'email' => $penyusunEmail,
            'nip' => '199103032018011003',
            'nidn' => '0403039103',
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_active' => true,
        ]);
        $this->actingAs($portalApplicant)
            ->get(route('penyusun.apply.create'))
            ->assertOk()
            ->assertSee('Pendaftaran Penyusun Modul');

        // NIDN wajib bagi Reviewer
        $cert = UploadedFile::fake()->createWithContent('cert.pdf', "%PDF-1.4\nDummy\n%%EOF");
        $this->post(route('reviewer.apply.store'), [
            'nama_reviewer' => 'Tanpa NIDN',
            'email' => 'no.nidn.' . uniqid() . '@example.com',
            'no_wa' => '081234567890',
            'nidn' => '',
            'sertifikasi' => $cert,
            'setuju_informasi' => '1',
        ])->assertSessionHasErrors('nidn');

        // NIP wajib bagi Reviewer berstatus ASN ketika flag is_asn disertakan
        $this->post(route('reviewer.apply.store'), [
            'nama_reviewer' => 'Reviewer ASN',
            'email' => 'asn.' . uniqid() . '@example.com',
            'no_wa' => '081234567890',
            'nidn' => '0411223344',
            'is_asn' => '1',
            'nip' => '',
            'sertifikasi' => UploadedFile::fake()->createWithContent('cert2.pdf', "%PDF-1.4\nDummy\n%%EOF"),
            'setuju_informasi' => '1',
        ])->assertSessionHasErrors('nip');

        // Pengajuan Penyusun oleh user Portal & approval Admin mengaktifkan role Penyusun dengan auth_source portal
        $this->actingAs($portalApplicant)->post(route('penyusun.apply.store'), [
            'nama_penyusun' => 'Penyusun Baru',
            'email' => $penyusunEmail,
            'no_wa' => '081234567899',
            'nip' => '199103032018011003',
            'nidn' => '0403039103',
            'judul_bahan_ajar' => 'Modul Ilmu Kalam',
            'jurusan_id' => $jurusan->id,
            'mata_kuliah_id' => $mk->id,
            'setuju_informasi' => '1',
            'setuju_pelaksanaan' => '1',
            'setuju_jml_modul' => '1',
            'setuju_pembiayaan' => '1',
        ])->assertRedirect(route('home'));

        $app = PenyusunApplication::where('email', $penyusunEmail)->firstOrFail();
        $this->actingAs($admin)->post(route('admin.penyusun.approve', $app))->assertRedirect(route('admin.penyusun.index'));

        $createdPenyusun = User::where('email', $penyusunEmail)->firstOrFail();
        $this->assertEquals(User::AUTH_SOURCE_PORTAL, $createdPenyusun->auth_source);
        $this->assertEquals('199103032018011003', $createdPenyusun->nip);
        $this->assertEquals('0403039103', $createdPenyusun->nidn);
        $this->assertTrue($createdPenyusun->is_penyusun);
        Notification::assertSentOnDemand(PenyusunApprovedNotification::class);
    }

    public function test_admin_cannot_approve_penyusun_without_portal_user_or_assign_penyusun_to_local_user(): void
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);
        $admin = User::factory()->create([
            'is_admin' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'is_active' => true,
        ]);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Approval Guard Test',
            'tanggal_mulai' => now()->subDays(1)->toDateString(),
            'tanggal_selesai' => now()->addDays(15)->toDateString(),
            'status' => 'active',
        ]);

        // Aplikasi tanpa user Portal terkait tidak boleh disetujui
        $orphanApp = PenyusunApplication::create([
            'nama_penyusun' => 'Pendaftar Tanpa Akun Portal',
            'email' => 'no.portal.' . uniqid() . '@uinssc.ac.id',
            'no_wa' => '081234567801',
            'nip' => '199001012019011011',
            'nidn' => '0411119001',
            'judul_bahan_ajar' => 'Modul Tanpa Portal',
            'jurusan' => 'S1 PJJ Pendidikan Agama Islam',
            'semester' => 'Semester 1',
            'mata_kuliah' => 'Ilmu Kalam',
            'status' => 'pending',
        ]);
        $this->actingAs($admin)
            ->post(route('admin.penyusun.approve', $orphanApp))
            ->assertSessionHas('error');
        $this->assertEquals('pending', $orphanApp->fresh()->status);

        // Aplikasi yang email-nya milik user local tidak boleh disetujui
        $localUser = User::factory()->create([
            'email' => 'local.owner.' . uniqid() . '@example.com',
            'nidn' => '0422229002',
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'is_reviewer' => true,
            'is_active' => true,
        ]);
        $localApp = PenyusunApplication::create([
            'nama_penyusun' => $localUser->name,
            'email' => $localUser->email,
            'no_wa' => '081234567802',
            'nidn' => $localUser->nidn,
            'judul_bahan_ajar' => 'Modul Lokal Ditolak',
            'jurusan' => 'S1 PJJ Pendidikan Agama Islam',
            'semester' => 'Semester 1',
            'mata_kuliah' => 'Fiqih',
            'status' => 'pending',
        ]);
        $this->actingAs($admin)
            ->post(route('admin.penyusun.approve', $localApp))
            ->assertSessionHas('error');
        $this->assertEquals('pending', $localApp->fresh()->status);
        $this->assertFalse($localUser->fresh()->is_penyusun);

        // Admin user management menolak pemberian is_penyusun ke akun local
        $this->actingAs($admin)->post(route('admin.user.store'), [
            'name' => 'Lokal Penyusun Ditolak',
            'email' => 'lokal.penyusun.' . uniqid() . '@example.com',
            'username' => 'lokal_penyusun_' . uniqid(),
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_penyusun' => '1',
        ])->assertSessionHasErrors('is_penyusun');

        $this->actingAs($admin)->put(route('admin.user.update', $localUser), [
            'name' => $localUser->name,
            'email' => $localUser->email,
            'nidn' => $localUser->nidn,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'is_penyusun' => '1',
            'is_active' => '1',
        ])->assertSessionHasErrors('is_penyusun');
        $this->assertFalse($localUser->fresh()->is_penyusun);
    }

    public function test_17_and_18_ambiguous_identity_is_rejected_and_admin_user_management_prevents_conflicts(): void
    {
        Http::fake();
        $sharedNidn = '0499112233';

        User::factory()->create([
            'username' => null,
            'nidn' => $sharedNidn,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => Hash::make('pass1'),
        ]);
        User::factory()->create([
            'username' => null,
            'nidn' => $sharedNidn,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => Hash::make('pass2'),
        ]);

        // Login identitas ambigu ditolak aman tanpa memilih salah satu akun secara acak
        $ambiguousResp = $this->post(route('login'), [
            'identity' => $sharedNidn,
            'password' => 'pass1',
        ]);
        $this->assertGuest();
        $ambiguousResp->assertSessionHasErrors('identity');
        Http::assertNothingSent();

        // Admin user management menolak duplikasi NIP/NIDN/username lintas akun
        $admin = User::factory()->create([
            'username' => 'admin_mgr_' . uniqid(),
            'is_admin' => true,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $dupResp = $this->actingAs($admin)->post(route('admin.user.store'), [
            'name' => 'LPM Baru',
            'email' => 'lpm.baru.' . uniqid() . '@uinssc.ac.id',
            'username' => $sharedNidn,
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_lpm' => '1',
        ]);
        $dupResp->assertSessionHasErrors('username');
    }
}
