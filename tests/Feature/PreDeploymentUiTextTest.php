<?php

namespace Tests\Feature;

use App\Models\FinalDraft;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\TahapPenyusunan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PreDeploymentUiTextTest extends TestCase
{
    use DatabaseTransactions;

    public function test_footer_copyright_is_removed_across_home_and_all_role_dashboards(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $penyusun = User::factory()->create([
            'is_penyusun' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_active' => true,
        ]);
        $reviewer = User::factory()->create(['is_reviewer' => true, 'is_active' => true]);
        $lpm = User::factory()->create(['is_lpm' => true, 'is_active' => true]);

        $pages = [
            $this->get('/'),
            $this->actingAs($admin)->get(route('admin.dashboard')),
            $this->actingAs($penyusun)->get(route('penyusun.dashboard')),
            $this->actingAs($reviewer)->get(route('reviewer.dashboard')),
            $this->actingAs($lpm)->get(route('lpm.dashboard')),
        ];

        foreach ($pages as $response) {
            $response->assertOk();
            $response->assertDontSee('Developed by');
            $response->assertDontSee('Suhadi Parman');
            $response->assertDontSee('All rights reserved.');
        }
    }

    public function test_tahap_status_label_shows_nonaktif_instead_of_nonaktif_sementara(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Label Tahap Uji',
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'active',
        ]);

        $activeTahap = TahapPenyusunan::create([
            'periode_id' => $periode->id,
            'tahap' => 1,
            'nama_tahap' => 'Tahap 1',
            'nama_periode' => $periode->nama_periode,
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addDays(7)->toDateString(),
            'status' => TahapPenyusunan::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);

        $inactiveTahap = TahapPenyusunan::create([
            'periode_id' => $periode->id,
            'tahap' => 2,
            'nama_tahap' => 'Tahap 2',
            'nama_periode' => $periode->nama_periode,
            'tanggal_mulai' => now()->addDays(8)->toDateString(),
            'tanggal_selesai' => now()->addDays(15)->toDateString(),
            'status' => TahapPenyusunan::STATUS_INACTIVE,
        ]);

        $this->assertSame('Aktif', $activeTahap->status_label);
        $this->assertSame('Nonaktif', $inactiveTahap->status_label);
        $this->assertSame(TahapPenyusunan::STATUS_INACTIVE, $inactiveTahap->status);

        $response = $this->actingAs($admin)->get(route('admin.periode.show', $periode));
        $response->assertOk();
        $response->assertSee('Aktif');
        $response->assertSee('Nonaktif');
        $response->assertDontSee('Nonaktif Sementara');
        $response->assertDontSee('Nonaktif sementara');
    }

    public function test_penyusun_upload_publication_notification_removes_action_required_prefix(): void
    {
        $penyusun = User::factory()->create([
            'is_penyusun' => true,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_active' => true,
        ]);

        $application = PenyusunApplication::create([
            'nama_penyusun' => $penyusun->name,
            'email' => $penyusun->email,
            'no_wa' => '081234567890',
            'nidn' => '0412345678',
            'judul_bahan_ajar' => 'Modul Uji Notifikasi',
            'jurusan' => 'S1 PJJ Pendidikan Agama Islam',
            'semester' => 'Semester 1',
            'mata_kuliah' => 'Fiqih',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $finalDraft = new FinalDraft([
            'penyusun_application_id' => $application->id,
            'judul_modul' => 'Final Draft Uji',
            'file_path' => 'final_drafts/test.docx',
            'file_name' => 'test.docx',
            'status' => 'approved',
        ]);
        $application->setRelation('moduls', collect());
        $application->setRelation('finalDrafts', collect([$finalDraft]));
        $application->setRelation('publicationModuls', collect());

        $this->actingAs($penyusun);

        $view = $this->blade(
            '<x-notification-summary :penyusunApplications="$apps" />',
            ['apps' => collect([$application])]
        );

        $view->assertSee('Upload Bukti Publikasi');
        $view->assertSee('Final draft Anda telah disetujui! Silakan segera upload bukti publikasi modul Anda.');
        $view->assertDontSee('Action Required:');
    }
}
