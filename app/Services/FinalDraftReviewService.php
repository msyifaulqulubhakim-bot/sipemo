<?php

namespace App\Services;

use App\Models\FinalDraft;
use App\Models\FinalDraftReview;
use App\Models\FinalDraftReviewHistory;
use App\Models\FinalDraftVersion;
use App\Models\MataKuliah;
use App\Models\PenyusunApplication;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FinalDraftReviewService
{
    public function __construct(
        private NotificationService $notificationService
    ) {
    }

    /**
     * Buat Final Draft baru beserta snapshot reviewer dan versi v1.
     */
    public function createFinalDraftWithSnapshot(
        PenyusunApplication $application,
        MataKuliah $mataKuliah,
        array $payload,
        User $actor
    ): FinalDraft {
        [$finalDraft, $reviewers] = DB::transaction(function () use ($application, $mataKuliah, $payload, $actor) {
            $reviewers = $this->resolveAssignedReviewers($mataKuliah);

            if ($reviewers->isEmpty()) {
                throw new \DomainException('Mata kuliah ini belum memiliki Reviewer yang ditugaskan. Hubungi Admin untuk menugaskan minimal satu Reviewer.');
            }

            $now = now();

            $finalDraft = FinalDraft::create([
                'penyusun_application_id' => $application->id,
                'mata_kuliah_id' => $mataKuliah->id,
                'judul_modul' => $payload['judul_modul'],
                'deskripsi_modul' => $payload['deskripsi_modul'] ?? null,
                'file_path' => $payload['file_path'],
                'file_name' => $payload['file_name'],
                'status' => 'pending_review',
                'current_version' => 1,
                'current_round' => 1,
                'uploaded_at' => $now,
            ]);

            FinalDraftVersion::create([
                'final_draft_id' => $finalDraft->id,
                'version_number' => 1,
                'judul_modul' => $finalDraft->judul_modul,
                'deskripsi_modul' => $finalDraft->deskripsi_modul,
                'file_path' => $finalDraft->file_path,
                'file_name' => $finalDraft->file_name,
                'uploaded_by' => $actor->id,
                'uploaded_at' => $now,
            ]);

            foreach ($reviewers as $reviewer) {
                $review = FinalDraftReview::create([
                    'final_draft_id' => $finalDraft->id,
                    'reviewer_id' => $reviewer->id,
                    'task_status' => FinalDraftReview::TASK_PENDING,
                    'decision' => null,
                    'catatan' => null,
                    'round' => 1,
                    'document_version' => 1,
                    'reviewed_at' => null,
                    'snapshot_at' => $now,
                ]);

                FinalDraftReviewHistory::create([
                    'final_draft_id' => $finalDraft->id,
                    'final_draft_review_id' => $review->id,
                    'reviewer_id' => $reviewer->id,
                    'actor_id' => $actor->id,
                    'round' => 1,
                    'document_version' => 1,
                    'action' => 'snapshot_created',
                    'status_before' => null,
                    'status_after' => FinalDraftReview::TASK_PENDING,
                    'decision' => null,
                    'catatan' => 'Snapshot penugasan reviewer dibuat saat pengajuan Final Draft.',
                ]);
            }

            return [$finalDraft, $reviewers];
        });

        $finalDraft->loadMissing(['penyusunApplication', 'mataKuliah']);
        $this->notificationService->sendFinalDraftSubmittedToReviewers($finalDraft, $reviewers);

        return $finalDraft;
    }

    /**
     * Unggah revisi Final Draft (selective re-review jika status revision_by_reviewer).
     */
    public function submitRevision(
        FinalDraft $finalDraft,
        array $payload,
        User $actor
    ): FinalDraft {
        [$updatedDraft, $targetReviewers] = DB::transaction(function () use ($finalDraft, $payload, $actor) {
            /** @var FinalDraft $lockedDraft */
            $lockedDraft = FinalDraft::whereKey($finalDraft->id)->lockForUpdate()->firstOrFail();

            if ($lockedDraft->isArchivedPeriode()) {
                throw new \DomainException('Final Draft pada periode yang telah diarsipkan bersifat read-only dan tidak dapat diubah.');
            }

            $oldStatus = $lockedDraft->status;
            if (!in_array($oldStatus, ['revision_by_reviewer', 'rejected_by_reviewer', 'rejected'], true)) {
                throw new \DomainException('Final Draft saat ini tidak berada dalam status yang mengizinkan unggah ulang revisi.');
            }

            $now = now();
            $newVersion = ((int) ($lockedDraft->current_version ?? 1)) + 1;
            $newRound = ((int) ($lockedDraft->current_round ?? 1)) + 1;

            $lockedDraft->update([
                'judul_modul' => $payload['judul_modul'],
                'deskripsi_modul' => $payload['deskripsi_modul'] ?? null,
                'file_path' => $payload['file_path'],
                'file_name' => $payload['file_name'],
                'status' => 'pending_review',
                'current_version' => $newVersion,
                'current_round' => $newRound,
                'uploaded_at' => $now,
                'catatan_reviewer' => null,
                'reviewer_validated_at' => null,
                'reviewer_validated_by' => null,
                'catatan_lpm' => null,
                'lpm_validated_at' => null,
                'lpm_validated_by' => null,
            ]);

            FinalDraftVersion::create([
                'final_draft_id' => $lockedDraft->id,
                'version_number' => $newVersion,
                'judul_modul' => $lockedDraft->judul_modul,
                'deskripsi_modul' => $lockedDraft->deskripsi_modul,
                'file_path' => $lockedDraft->file_path,
                'file_name' => $lockedDraft->file_name,
                'uploaded_by' => $actor->id,
                'uploaded_at' => $now,
            ]);

            $reviews = FinalDraftReview::where('final_draft_id', $lockedDraft->id)
                ->lockForUpdate()
                ->with('reviewer')
                ->get();

            // Jika snapshot belum ada (kompatibilitas data lama), buat dari mata kuliah
            if ($reviews->isEmpty()) {
                $assigned = $this->resolveAssignedReviewers($lockedDraft->mataKuliah);
                if ($assigned->isEmpty()) {
                    throw new \DomainException('Mata kuliah ini belum memiliki Reviewer yang ditugaskan.');
                }

                foreach ($assigned as $reviewer) {
                    $review = FinalDraftReview::create([
                        'final_draft_id' => $lockedDraft->id,
                        'reviewer_id' => $reviewer->id,
                        'task_status' => FinalDraftReview::TASK_PENDING,
                        'decision' => null,
                        'catatan' => null,
                        'round' => $newRound,
                        'document_version' => $newVersion,
                        'reviewed_at' => null,
                        'snapshot_at' => $now,
                    ]);
                    $review->setRelation('reviewer', $reviewer);
                    $reviews->push($review);
                }

                $targetReviews = $reviews;
            } elseif ($oldStatus === 'revision_by_reviewer') {
                // Selective re-review: hanya reviewer yang meminta revisi yang wajib review ulang.
                // Reviewer yang sudah menyetujui tetap mempertahankan persetujuannya.
                $targetReviews = $reviews->filter(fn (FinalDraftReview $r) => $r->isRevisionRequested());

                foreach ($targetReviews as $review) {
                    $review->update([
                        'task_status' => FinalDraftReview::TASK_PENDING,
                        'decision' => null,
                        'catatan' => null,
                        'round' => $newRound,
                        'document_version' => $newVersion,
                        'reviewed_at' => null,
                    ]);
                }
            } else {
                // Jika ditolak penuh (rejected_by_reviewer atau rejected oleh LPM),
                // seluruh reviewer pada snapshot meninjau ulang versi baru (snapshot tetap utuh).
                $targetReviews = $reviews;

                foreach ($targetReviews as $review) {
                    $review->update([
                        'task_status' => FinalDraftReview::TASK_PENDING,
                        'decision' => null,
                        'catatan' => null,
                        'round' => $newRound,
                        'document_version' => $newVersion,
                        'reviewed_at' => null,
                    ]);
                }
            }

            FinalDraftReviewHistory::create([
                'final_draft_id' => $lockedDraft->id,
                'final_draft_review_id' => null,
                'reviewer_id' => null,
                'actor_id' => $actor->id,
                'round' => $newRound,
                'document_version' => $newVersion,
                'action' => 'revision_uploaded',
                'status_before' => $oldStatus,
                'status_after' => 'pending_review',
                'decision' => null,
                'catatan' => 'Penyusun mengunggah dokumen versi ' . $newVersion . ' untuk putaran review ke-' . $newRound . '.',
            ]);

            $targetReviewers = $targetReviews
                ->map(fn (FinalDraftReview $r) => $r->reviewer)
                ->filter()
                ->values();

            return [$lockedDraft, $targetReviewers];
        });

        $updatedDraft->loadMissing(['penyusunApplication', 'mataKuliah']);
        $this->notificationService->sendFinalDraftRevisionToReviewers($updatedDraft, $targetReviewers);

        return $updatedDraft;
    }

    /**
     * Simpan keputusan review individual & terapkan mekanisme Wait-All.
     *
     * @return array{review: FinalDraftReview, aggregated: bool, final_status: string}
     */
    public function submitIndividualReview(
        FinalDraft $finalDraft,
        User $reviewer,
        string $decision,
        ?string $catatan
    ): array {
        if (!$reviewer->isActiveReviewer()) {
            throw new \DomainException('Akun Reviewer Anda sedang nonaktif dan tidak dapat memberikan penilaian.');
        }

        if (!in_array($decision, [
            FinalDraftReview::DECISION_APPROVED,
            FinalDraftReview::DECISION_REVISION,
            FinalDraftReview::DECISION_REJECTED,
        ], true)) {
            throw new \InvalidArgumentException('Keputusan review tidak valid.');
        }

        if (in_array($decision, [FinalDraftReview::DECISION_REVISION, FinalDraftReview::DECISION_REJECTED], true) && trim((string) $catatan) === '') {
            throw new \InvalidArgumentException('Catatan reviewer wajib diisi untuk permintaan revisi atau penolakan.');
        }

        $result = DB::transaction(function () use ($finalDraft, $reviewer, $decision, $catatan) {
            /** @var FinalDraft $lockedDraft */
            $lockedDraft = FinalDraft::whereKey($finalDraft->id)->lockForUpdate()->firstOrFail();

            if ($lockedDraft->isArchivedPeriode()) {
                throw new \DomainException('Final Draft pada periode yang telah diarsipkan bersifat read-only dan tidak dapat direview.');
            }

            if ($lockedDraft->status !== 'pending_review') {
                throw new \DomainException('Final Draft ini tidak sedang dalam tahap menunggu review.');
            }

            /** @var FinalDraftReview|null $review */
            $review = FinalDraftReview::where('final_draft_id', $lockedDraft->id)
                ->where('reviewer_id', $reviewer->id)
                ->lockForUpdate()
                ->first();

            if (!$review) {
                throw new \DomainException('Anda tidak terdaftar pada snapshot Reviewer untuk Final Draft ini.');
            }

            if (!$review->isPending()) {
                throw new \DomainException('Anda sudah menyelesaikan penilaian untuk putaran review ini.');
            }

            $now = now();
            $statusBefore = $review->task_status;

            $review->update([
                'task_status' => FinalDraftReview::TASK_COMPLETED,
                'decision' => $decision,
                'catatan' => $catatan,
                'round' => $lockedDraft->current_round ?? 1,
                'document_version' => $lockedDraft->current_version ?? 1,
                'reviewed_at' => $now,
            ]);

            FinalDraftReviewHistory::create([
                'final_draft_id' => $lockedDraft->id,
                'final_draft_review_id' => $review->id,
                'reviewer_id' => $reviewer->id,
                'actor_id' => $reviewer->id,
                'round' => $lockedDraft->current_round ?? 1,
                'document_version' => $lockedDraft->current_version ?? 1,
                'action' => 'review_submitted',
                'status_before' => $statusBefore,
                'status_after' => FinalDraftReview::TASK_COMPLETED,
                'decision' => $decision,
                'catatan' => $catatan,
            ]);

            $allReviews = FinalDraftReview::where('final_draft_id', $lockedDraft->id)
                ->lockForUpdate()
                ->with('reviewer')
                ->get();

            $hasPending = $allReviews->contains(fn (FinalDraftReview $r) => $r->isPending());

            if ($hasPending) {
                // Wait-All: tetap menunggu reviewer lain menyelesaikan penilaian.
                return [
                    'finalDraft' => $lockedDraft,
                    'review' => $review,
                    'aggregated' => false,
                    'final_status' => 'pending_review',
                    'aggregated_note' => null,
                ];
            }

            // Semua reviewer selesai -> hitung hasil akhir sesuai prioritas:
            // 1. Minimal satu menolak -> rejected_by_reviewer
            // 2. Tidak ada penolakan & minimal satu revisi -> revision_by_reviewer
            // 3. Semua menyetujui -> approved_by_reviewer (diteruskan ke LPM)
            $hasRejected = $allReviews->contains(fn (FinalDraftReview $r) => $r->isRejected());
            $hasRevision = $allReviews->contains(fn (FinalDraftReview $r) => $r->isRevisionRequested());

            if ($hasRejected) {
                $newFinalStatus = 'rejected_by_reviewer';
            } elseif ($hasRevision) {
                $newFinalStatus = 'revision_by_reviewer';
            } else {
                $newFinalStatus = 'approved_by_reviewer';
            }

            $aggregatedNote = $this->buildOfficialSummaryNote($allReviews, $newFinalStatus);

            $lockedDraft->update([
                'status' => $newFinalStatus,
                'catatan_reviewer' => $aggregatedNote,
                'reviewer_validated_at' => $now,
                'reviewer_validated_by' => $reviewer->id,
            ]);

            FinalDraftReviewHistory::create([
                'final_draft_id' => $lockedDraft->id,
                'final_draft_review_id' => null,
                'reviewer_id' => null,
                'actor_id' => $reviewer->id,
                'round' => $lockedDraft->current_round ?? 1,
                'document_version' => $lockedDraft->current_version ?? 1,
                'action' => 'round_aggregated',
                'status_before' => 'pending_review',
                'status_after' => $newFinalStatus,
                'decision' => $newFinalStatus,
                'catatan' => $aggregatedNote,
            ]);

            return [
                'finalDraft' => $lockedDraft,
                'review' => $review,
                'aggregated' => true,
                'final_status' => $newFinalStatus,
                'aggregated_note' => $aggregatedNote,
            ];
        });

        if ($result['aggregated']) {
            /** @var FinalDraft $updatedDraft */
            $updatedDraft = $result['finalDraft'];
            $updatedDraft->loadMissing(['penyusunApplication', 'mataKuliah']);

            $reviewerNames = $updatedDraft->reviews()
                ->with('reviewer')
                ->get()
                ->map(fn (FinalDraftReview $r) => $r->reviewer?->name)
                ->filter()
                ->implode(', ');

            $this->notificationService->sendFinalDraftReviewerValidated(
                $updatedDraft,
                $result['final_status'],
                $result['aggregated_note'],
                $reviewerNames ?: $reviewer->name
            );
        }

        Log::info('Individual review submitted', [
            'final_draft_id' => $finalDraft->id,
            'reviewer_id' => $reviewer->id,
            'decision' => $decision,
            'aggregated' => $result['aggregated'],
            'final_status' => $result['final_status'],
        ]);

        return [
            'review' => $result['review'],
            'aggregated' => $result['aggregated'],
            'final_status' => $result['final_status'],
        ];
    }

    /**
     * Ambil daftar reviewer aktif yang ditugaskan pada MataKuliah (mendukung fallback kolom lama).
     *
     * @return Collection<int, User>
     */
    public function resolveAssignedReviewers(MataKuliah $mataKuliah): Collection
    {
        $reviewers = $mataKuliah->reviewers()
            ->where('users.is_reviewer', true)
            ->get();

        if ($reviewers->isEmpty() && $mataKuliah->reviewer_id) {
            $legacyReviewer = User::whereKey($mataKuliah->reviewer_id)
                ->where('is_reviewer', true)
                ->first();

            if ($legacyReviewer) {
                $reviewers = collect([$legacyReviewer]);
            }
        }

        return $reviewers->unique('id')->values();
    }

    /**
     * Susun ringkasan catatan resmi hasil putaran untuk Penyusun/LPM.
     */
    private function buildOfficialSummaryNote(Collection $allReviews, string $finalStatus): ?string
    {
        if ($finalStatus === 'approved_by_reviewer') {
            $notes = $allReviews
                ->filter(fn (FinalDraftReview $r) => trim((string) $r->catatan) !== '')
                ->values()
                ->map(fn (FinalDraftReview $r, int $idx) => 'Reviewer #' . ($idx + 1) . ': ' . trim((string) $r->catatan));

            return $notes->isNotEmpty()
                ? $notes->implode("\n")
                : 'Seluruh Reviewer menyetujui Final Draft.';
        }

        $relevantDecisions = $finalStatus === 'rejected_by_reviewer'
            ? [FinalDraftReview::DECISION_REJECTED, FinalDraftReview::DECISION_REVISION]
            : [FinalDraftReview::DECISION_REVISION];

        $notes = $allReviews
            ->filter(fn (FinalDraftReview $r) => in_array($r->decision, $relevantDecisions, true) && trim((string) $r->catatan) !== '')
            ->values()
            ->map(function (FinalDraftReview $r, int $idx) {
                $prefix = $r->decision === FinalDraftReview::DECISION_REJECTED ? 'Penolakan' : 'Revisi';
                return '[' . $prefix . ' - Reviewer #' . ($idx + 1) . '] ' . trim((string) $r->catatan);
            });

        return $notes->isNotEmpty() ? $notes->implode("\n") : null;
    }
}
