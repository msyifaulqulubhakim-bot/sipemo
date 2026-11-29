<?php

namespace App\Services;

use App\Models\PenyusunApplication;
use App\Models\PeriodeHistory;
use App\Models\PeriodePenyusunan;
use App\Models\TahapPenyusunan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PeriodeArchivingService
{
    /**
     * Mengevaluasi kelayakan pengarsipan otomatis suatu periode.
     *
     * Syarat pengarsipan otomatis:
     * 1. Periode berstatus active.
     * 2. Periode memiliki tepat 4 tahap (Tahap 1..4) dan seluruhnya berstatus completed.
     * 3. Semua Penyusun yang memiliki pengajuan atau pekerjaan pada periode ini telah
     *    menyelesaikan seluruh kewajibannya (4 tahap modul approved, Final Draft approved LPM,
     *    dan Publikasi Modul approved Admin), serta tidak ada pengajuan/pekerjaan tertunda.
     */
    public function evaluateEligibility(PeriodePenyusunan $periode): array
    {
        $reasons = [];

        if ($periode->isArchived()) {
            return [
                'eligible' => false,
                'reasons' => ['Periode sudah berstatus arsip.'],
                'summary' => [
                    'tahap_total' => 0,
                    'tahap_completed' => 0,
                    'participants_total' => 0,
                    'pending_applications' => 0,
                    'unfinished_participants' => 0,
                ],
            ];
        }

        if (!$periode->isActive()) {
            $reasons[] = "Status periode saat ini adalah '{$periode->status}', bukan 'active'.";
        }

        // 1. Evaluasi tepat 4 tahap & seluruhnya Selesai
        $tahaps = TahapPenyusunan::where('periode_id', $periode->id)
            ->orderBy('tahap')
            ->get();

        $tahapNumbers = $tahaps->pluck('tahap')->sort()->values()->all();
        if ($tahaps->count() !== 4 || $tahapNumbers !== [1, 2, 3, 4]) {
            $reasons[] = "Struktur tahap tidak lengkap (ditemukan {$tahaps->count()} tahap; wajib tepat 4 tahap: 1, 2, 3, 4).";
        }

        $incompleteTahaps = $tahaps->filter(fn (TahapPenyusunan $t) => !$t->isCompletedStatus());
        if ($incompleteTahaps->isNotEmpty()) {
            $names = $incompleteTahaps->pluck('nama_tahap')->implode(', ');
            $reasons[] = "Masih terdapat tahap yang belum berstatus Selesai: {$names}.";
        }

        // 2. Hitung seluruh Penyusun yang memiliki pengajuan ATAU pekerjaan dalam periode ini
        $tahapIds = $tahaps->pluck('id')->all();

        $participants = PenyusunApplication::query()
            ->where(function ($q) use ($periode, $tahapIds) {
                $q->where('periode_id', $periode->id);
                if (!empty($tahapIds)) {
                    $q->orWhereHas('moduls', fn ($mq) => $mq->whereIn('tahap_id', $tahapIds));
                }
            })
            ->with(['moduls', 'finalDrafts', 'publicationModuls'])
            ->get();

        $pendingApplicationsCount = $participants->where('status', 'pending')->count();
        if ($pendingApplicationsCount > 0) {
            $reasons[] = "Masih terdapat {$pendingApplicationsCount} pengajuan penyusun yang berstatus pending (menunggu validasi Admin).";
        }

        $unfinishedParticipants = 0;

        foreach ($participants as $app) {
            if ($app->status === 'approved') {
                $missingDetails = [];

                // Cek kewajiban modul untuk seluruh 4 tahap periode
                if (count($tahapIds) === 4) {
                    $pendingOrRejectedModuls = $app->moduls
                        ->whereIn('tahap_id', $tahapIds)
                        ->whereIn('status', ['pending', 'rejected'])
                        ->count();

                    $approvedTahapIds = $app->moduls
                        ->whereIn('tahap_id', $tahapIds)
                        ->where('status', 'approved')
                        ->pluck('tahap_id')
                        ->unique()
                        ->count();

                    if ($approvedTahapIds < 4 || $pendingOrRejectedModuls > 0) {
                        $missingDetails[] = "modul tahap ({$approvedTahapIds}/4 disetujui)";
                    }
                } else {
                    $missingDetails[] = 'struktur tahap periode belum lengkap';
                }

                // Cek kewajiban Final Draft (disetujui Reviewer & divalidasi/approved oleh LPM)
                $hasApprovedFinalDraft = $app->finalDrafts->contains(function ($draft) {
                    return $draft->status === 'approved' && $draft->isLpmValidated();
                });

                if (!$hasApprovedFinalDraft) {
                    $missingDetails[] = 'Final Draft belum disetujui LPM';
                }

                // Cek kewajiban Publikasi Modul (disetujui & divalidasi Admin)
                $hasApprovedPublication = $app->publicationModuls->contains(function ($pub) {
                    return $pub->status === 'approved' && $pub->isAdminValidated();
                });

                if (!$hasApprovedPublication) {
                    $missingDetails[] = 'Publikasi Modul belum disetujui Admin';
                }

                if (!empty($missingDetails)) {
                    $unfinishedParticipants++;
                    $reasons[] = "Penyusun '{$app->nama_penyusun}' belum menuntaskan kewajiban: " . implode(', ', $missingDetails) . '.';
                }
            } elseif ($app->status === 'rejected') {
                // Jika pengajuan ditolak namun secara anomali memiliki pekerjaan pending, tetap tandai tertunda
                $hasPendingWork = $app->moduls->where('status', 'pending')->isNotEmpty()
                    || $app->finalDrafts->whereIn('status', ['pending', 'approved_by_reviewer'])->isNotEmpty()
                    || $app->publicationModuls->where('status', 'pending')->isNotEmpty();

                if ($hasPendingWork) {
                    $unfinishedParticipants++;
                    $reasons[] = "Pengajuan '{$app->nama_penyusun}' (ditolak) masih memiliki pekerjaan berstatus pending.";
                }
            }
        }

        return [
            'eligible' => empty($reasons),
            'reasons' => $reasons,
            'summary' => [
                'tahap_total' => $tahaps->count(),
                'tahap_completed' => $tahaps->filter(fn (TahapPenyusunan $t) => $t->isCompletedStatus())->count(),
                'participants_total' => $participants->count(),
                'pending_applications' => $pendingApplicationsCount,
                'unfinished_participants' => $unfinishedParticipants,
            ],
        ];
    }

    /**
     * Mengevaluasi dan menjalankan pengarsipan otomatis secara atomik dengan row locking.
     */
    public function tryAutoArchive(?PeriodePenyusunan $periode, string $triggerSource = 'system'): array
    {
        if (!$periode) {
            return ['archived' => false, 'reasons' => ['Periode tidak ditemukan.']];
        }

        return DB::transaction(function () use ($periode, $triggerSource) {
            $lockedPeriode = PeriodePenyusunan::where('id', $periode->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedPeriode) {
                return ['archived' => false, 'reasons' => ['Periode tidak ditemukan.']];
            }

            if ($lockedPeriode->isArchived()) {
                return ['archived' => false, 'reasons' => ['Periode sudah berstatus arsip.']];
            }

            $evaluation = $this->evaluateEligibility($lockedPeriode);

            if (!$evaluation['eligible']) {
                return [
                    'archived' => false,
                    'reasons' => $evaluation['reasons'],
                    'summary' => $evaluation['summary'],
                ];
            }

            $now = Carbon::now('Asia/Jakarta');

            $lockedPeriode->status = 'archived';
            $lockedPeriode->archived_at = $now;
            $lockedPeriode->save();

            // Cegah duplikasi entri riwayat arsip otomatis
            $historyExists = PeriodeHistory::where('periode_id', $lockedPeriode->id)
                ->where('aksi', 'archive')
                ->exists();

            if (!$historyExists) {
                PeriodeHistory::create([
                    'periode_id' => $lockedPeriode->id,
                    'user_id' => null,
                    'aksi' => 'archive',
                    'alasan' => "Pengarsipan otomatis oleh sistem ({$triggerSource}): seluruh 4 tahap telah selesai dan seluruh kewajiban Penyusun telah disetujui.",
                    'created_at' => $now,
                ]);
            }

            Log::info("SIPeMo Auto-Archive: Periode '{$lockedPeriode->nama_periode}' (ID: {$lockedPeriode->id}) otomatis diarsipkan melalui '{$triggerSource}'.");

            return [
                'archived' => true,
                'reasons' => [],
                'summary' => $evaluation['summary'],
            ];
        });
    }

    /**
     * Pengarsipan manual oleh Admin dengan pencatatan identitas, waktu, alasan, dan status sebelumnya.
     *
     * @throws \DomainException
     */
    public function manualArchive(PeriodePenyusunan $periode, User $admin, string $alasan): array
    {
        return DB::transaction(function () use ($periode, $admin, $alasan) {
            $lockedPeriode = PeriodePenyusunan::where('id', $periode->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPeriode->isArchived()) {
                throw new \DomainException('Periode ini sudah berstatus arsip dan bersifat read-only.');
            }

            $evaluation = $this->evaluateEligibility($lockedPeriode);
            $oldStatus = $lockedPeriode->status;
            $now = Carbon::now('Asia/Jakarta');

            $lockedPeriode->status = 'archived';
            $lockedPeriode->archived_at = $now;
            $lockedPeriode->save();

            $auditNote = "Pengarsipan manual oleh Admin ({$admin->name}). Status sebelumnya: {$oldStatus}. Alasan: " . trim($alasan);

            if (!$evaluation['eligible']) {
                $pendingNotes = implode(' | ', $evaluation['reasons']);
                $auditNote .= " [Catatan: Diarsipkan secara manual meskipun masih terdapat kewajiban/tahap tertunda: {$pendingNotes}]";
            }

            PeriodeHistory::create([
                'periode_id' => $lockedPeriode->id,
                'user_id' => $admin->id,
                'aksi' => 'archive_manual',
                'alasan' => $auditNote,
                'created_at' => $now,
            ]);

            Log::info("SIPeMo Manual-Archive: Periode '{$lockedPeriode->nama_periode}' (ID: {$lockedPeriode->id}) diarsipkan secara manual oleh Admin ID {$admin->id}.");

            return [
                'archived' => true,
                'had_pending_obligations' => !$evaluation['eligible'],
                'pending_reasons' => $evaluation['reasons'],
            ];
        });
    }
}
