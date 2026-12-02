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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinalDraftUploadTest extends TestCase
{
    use DatabaseTransactions;

    private function createPenyusunWithApprovedModuls(MataKuliah $mk): array
    {
        PeriodePenyusunan::where('status', 'active')->update(['status' => 'draft']);

        $admin = User::factory()->create(['is_admin' => true]);
        $periode = PeriodePenyusunan::create([
            'nama_periode' => 'Periode Uji Upload FD',
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(25)->toDateString(),
            'status' => 'active',
        ]);

        $tahaps = [];
        for ($t = 1; $t <= 4; $t++) {
            $tahaps[$t] = TahapPenyusunan::create([
                'periode_id' => $periode->id,
                'tahap' => $t,
                'nama_tahap' => 'Tahap ' . $t,
                'nama_periode' => $periode->nama_periode,
                'tanggal_mulai' => $periode->tanggal_mulai,
                'tanggal_selesai' => $periode->tanggal_selesai,
                'status' => TahapPenyusunan::STATUS_ACTIVE,
            ]);
        }

        $penyusunUser = User::factory()->create([
            'name' => 'Penyusun Uji FD',
            'email' => 'penyusun.fd.' . uniqid() . '@example.com',
            'is_penyusun' => true,
        ]);

        $application = PenyusunApplication::create([
            'periode_id' => $periode->id,
            'nama_penyusun' => $penyusunUser->name,
            'email' => $penyusunUser->email,
            'no_wa' => '081234567890',
            'nip' => '199001012020011001',
            'nidn' => '0001019002',
            'judul_bahan_ajar' => 'Modul Uji Final Draft',
            'jurusan' => $mk->jurusan->nama_jurusan,
            'semester' => $mk->semester,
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
                'tahap_id' => $tahaps[$i]->id,
                'nomor_modul' => $i,
                'judul_modul' => 'Modul ' . $i,
                'file_path' => 'moduls/uji_' . $i . '.docx',
                'file_name' => 'uji_' . $i . '.docx',
                'status' => 'approved',
                'uploaded_at' => now(),
                'validated_at' => now(),
                'validated_by' => $admin->id,
            ]);
        }

        return compact('admin', 'periode', 'penyusunUser', 'application');
    }

    public function test_missing_reviewer_shows_warning_on_create_and_blocks_upload_without_orphan_file(): void
    {
        Storage::fake('public');
        Notification::fake();

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'UFD' . rand(100, 999),
            'nama_jurusan' => 'Jurusan Uji FD',
        ]);

        $mkWithoutReviewer = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'Fiqih Uji',
            'kode_mata_kuliah' => 'FQH' . rand(100, 999),
            'semester' => 3,
            'sks' => 2,
        ]);

        $ctx = $this->createPenyusunWithApprovedModuls($mkWithoutReviewer);

        // Halaman create harus tampil dengan peringatan yang jelas
        $createResp = $this->actingAs($ctx['penyusunUser'])
            ->get(route('penyusun.final-draft.create'));
        $createResp->assertStatus(200);
        $createResp->assertSee('belum memiliki Reviewer yang ditugaskan', false);

        // Submit upload harus ditolak dengan flash error dan tidak meninggalkan file yatim
        $file = UploadedFile::fake()->createWithContent(
            'final_draft.docx',
            str_repeat("\x00\x01\x02\x03", 128)
        );

        $storeResp = $this->actingAs($ctx['penyusunUser'])
            ->from(route('penyusun.final-draft.create'))
            ->post(route('penyusun.final-draft.store'), [
                'judul_modul' => 'Final Draft Fiqih Uji',
                'deskripsi_modul' => 'Deskripsi uji',
                'file_modul' => $file,
            ]);

        $storeResp->assertRedirect(route('penyusun.final-draft.create'));
        $storeResp->assertSessionHas('error');
        $this->assertDatabaseMissing('final_drafts', [
            'penyusun_application_id' => $ctx['application']->id,
        ]);
        $this->assertEmpty(Storage::disk('public')->allFiles('final-drafts'));
    }

    public function test_upload_resolves_mata_kuliah_by_id_when_duplicate_names_exist_and_shows_success(): void
    {
        Storage::fake('public');
        Notification::fake();

        $jurusan = Jurusan::create([
            'kode_jurusan' => 'DUP' . rand(100, 999),
            'nama_jurusan' => 'Jurusan Nama Ganda',
        ]);

        // Mata kuliah pertama bernama sama, TANPA reviewer
        MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'Mata Kuliah Nama Kembar',
            'kode_mata_kuliah' => 'KMB' . rand(100, 999),
            'semester' => 3,
            'sks' => 2,
        ]);

        // Mata kuliah kedua bernama sama, DENGAN reviewer
        $mkTarget = MataKuliah::create([
            'jurusan_id' => $jurusan->id,
            'nama_mata_kuliah' => 'Mata Kuliah Nama Kembar',
            'kode_mata_kuliah' => 'KMB' . rand(100, 999),
            'semester' => 5,
            'sks' => 3,
        ]);

        $reviewer = User::factory()->create(['is_reviewer' => true]);
        $mkTarget->reviewers()->attach($reviewer->id);

        $ctx = $this->createPenyusunWithApprovedModuls($mkTarget);

        $file = UploadedFile::fake()->createWithContent(
            'final_draft_kembar.docx',
            str_repeat("\x00\x01\x02\x03", 128)
        );

        $storeResp = $this->actingAs($ctx['penyusunUser'])
            ->post(route('penyusun.final-draft.store'), [
                'judul_modul' => 'Final Draft Mata Kuliah Kembar',
                'deskripsi_modul' => 'Deskripsi lengkap',
                'file_modul' => $file,
            ]);

        $storeResp->assertRedirect(route('penyusun.final-draft.index'));
        $storeResp->assertSessionHas('success');

        $draft = FinalDraft::where('penyusun_application_id', $ctx['application']->id)->first();
        $this->assertNotNull($draft);
        $this->assertEquals($mkTarget->id, $draft->mata_kuliah_id);
        $this->assertEquals('pending_review', $draft->status);
        $this->assertCount(1, Storage::disk('public')->allFiles('final-drafts'));

        $indexResp = $this->actingAs($ctx['penyusunUser'])
            ->get(route('penyusun.final-draft.index'));
        $indexResp->assertStatus(200);
        $indexResp->assertSee('Final Draft Mata Kuliah Kembar');
    }
}
