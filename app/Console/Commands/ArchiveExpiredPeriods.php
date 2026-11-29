<?php

namespace App\Console\Commands;

use App\Models\PeriodePenyusunan;
use App\Services\PeriodeArchivingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ArchiveExpiredPeriods extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'periode:archive-expired {--dry-run : Menjalankan simulasi pengarsipan tanpa mengubah database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mengevaluasi dan mengarsipkan periode penyusunan aktif yang memenuhi seluruh syarat kelayakan pengarsipan otomatis';

    /**
     * Execute the console command.
     */
    public function handle(PeriodeArchivingService $archivingService): int
    {
        $timezone = 'Asia/Jakarta';
        $now = Carbon::now($timezone);
        $today = $now->toDateString();
        $isDryRun = (bool) $this->option('dry-run');

        $this->info("=== Evaluasi Pengarsipan Otomatis Periode SIPeMo ===");
        $this->line("Waktu Eksekusi: " . $now->format('d/m/Y H:i:s') . " ({$timezone})");

        if ($isDryRun) {
            $this->warn("[DRY-RUN MODE] Tidak ada perubahan yang akan disimpan ke database.");
        }

        // Ambil seluruh periode aktif untuk dievaluasi kelayakannya melalui service terpusat
        $activePeriods = PeriodePenyusunan::query()
            ->where('status', 'active')
            ->get();

        if ($activePeriods->isEmpty()) {
            $this->info("Tidak ditemukan periode berstatus aktif ({$today}).");
            return Command::SUCCESS;
        }

        $this->line("Mengevaluasi " . $activePeriods->count() . " periode aktif.");

        $tableData = [];
        $archivedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;

        foreach ($activePeriods as $periode) {
            $tanggalSelesaiFormatted = $periode->tanggal_selesai
                ? $periode->tanggal_selesai->format('d/m/Y')
                : '-';

            $evaluation = $archivingService->evaluateEligibility($periode);

            if (!$evaluation['eligible']) {
                $skippedCount++;
                $reasonText = implode(' | ', $evaluation['reasons']);
                $tableData[] = [
                    $periode->id,
                    $periode->nama_periode,
                    $periode->status,
                    $tanggalSelesaiFormatted,
                    'Tetap Aktif: ' . $reasonText,
                ];

                Log::info("SIPeMo Scheduler Archive Check: Periode '{$periode->nama_periode}' (ID: {$periode->id}) belum layak diarsipkan.", [
                    'reasons' => $evaluation['reasons'],
                ]);
                continue;
            }

            if ($isDryRun) {
                $tableData[] = [
                    $periode->id,
                    $periode->nama_periode,
                    $periode->status,
                    $tanggalSelesaiFormatted,
                    '[DRY-RUN] Layak Diarsipkan',
                ];
                $archivedCount++;
                continue;
            }

            try {
                $result = $archivingService->tryAutoArchive($periode, 'scheduler_archive_expired');

                if ($result['archived']) {
                    $archivedCount++;
                    $tableData[] = [
                        $periode->id,
                        $periode->nama_periode,
                        'archived',
                        $tanggalSelesaiFormatted,
                        'Berhasil Diarsipkan Otomatis',
                    ];
                } else {
                    $skippedCount++;
                    $tableData[] = [
                        $periode->id,
                        $periode->nama_periode,
                        $periode->status,
                        $tanggalSelesaiFormatted,
                        'Dilewati: ' . implode(' | ', $result['reasons']),
                    ];
                }
            } catch (\Throwable $e) {
                $failedCount++;
                $tableData[] = [
                    $periode->id,
                    $periode->nama_periode,
                    $periode->status,
                    $tanggalSelesaiFormatted,
                    'Gagal: ' . $e->getMessage(),
                ];

                $this->error("Gagal mengarsipkan periode ID {$periode->id}: " . $e->getMessage());
                Log::error("SIPeMo Auto-Archive Error pada periode ID {$periode->id}: " . $e->getMessage());
            }
        }

        $this->table(
            ['ID', 'Nama Periode', 'Status Akhir', 'Tanggal Selesai', 'Keterangan'],
            $tableData
        );

        if ($isDryRun) {
            $this->info("Simulasi selesai. Layak arsip: {$archivedCount}, Belum layak: {$skippedCount}.");
        } else {
            $this->info("Evaluasi selesai. Diarsipkan: {$archivedCount}, Tetap aktif (belum layak): {$skippedCount}, Gagal: {$failedCount}.");
        }

        return $failedCount > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
