<?php

namespace App\Http\Controllers\Reviewer;

use App\Http\Controllers\Controller;
use App\Models\FinalDraft;
use App\Models\FinalDraftReview;
use App\Models\FinalDraftReviewHistory;
use App\Services\FinalDraftReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class FinalDraftController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        // Hanya tampilkan Final Draft yang memiliki snapshot tugas review milik reviewer ini (Blind Review)
        $query = FinalDraft::whereHas('reviews', fn ($q) => $q->where('reviewer_id', $user->id))
            ->with([
                'penyusunApplication.periode',
                'mataKuliah.jurusan',
                'reviews' => fn ($q) => $q->where('reviewer_id', $user->id),
            ]);

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('judul_modul', 'like', "%{$search}%")
                  ->orWhereHas('penyusunApplication', function ($qp) use ($search) {
                      $qp->where('nama_penyusun', 'like', "%{$search}%");
                  });
            });
        }

        // Filter berdasarkan status tugas milik reviewer ini sendiri
        if ($request->filled('status')) {
            $status = $request->status;
            if ($status === 'pending_review') {
                $query->whereHas('reviews', fn ($q) => $q->where('reviewer_id', $user->id)->where('task_status', FinalDraftReview::TASK_PENDING));
            } elseif ($status === 'approved') {
                $query->whereHas('reviews', fn ($q) => $q->where('reviewer_id', $user->id)->where('decision', FinalDraftReview::DECISION_APPROVED));
            } elseif ($status === 'revision') {
                $query->whereHas('reviews', fn ($q) => $q->where('reviewer_id', $user->id)->where('decision', FinalDraftReview::DECISION_REVISION));
            } elseif ($status === 'rejected') {
                $query->whereHas('reviews', fn ($q) => $q->where('reviewer_id', $user->id)->where('decision', FinalDraftReview::DECISION_REJECTED));
            } else {
                $query->where('status', $status);
            }
        }

        $finalDrafts = $query->orderBy('uploaded_at', 'desc')->paginate(15)->withQueryString();

        return view('reviewer.final-draft.index', compact('finalDrafts'));
    }

    public function show(FinalDraft $finalDraft)
    {
        $userId = Auth::id();

        // Otorisasi ketat berbasis snapshot: hanya reviewer yang ada pada snapshot Final Draft ini
        $myReview = FinalDraftReview::where('final_draft_id', $finalDraft->id)
            ->where('reviewer_id', $userId)
            ->first();

        if (!$myReview) {
            abort(403, 'Anda tidak memiliki hak akses untuk mereview final draft ini.');
        }

        $finalDraft->load([
            'penyusunApplication.user',
            'penyusunApplication.periode',
            'mataKuliah.jurusan',
            'versions',
        ]);

        // Blind Review: hanya muat riwayat penilaian milik reviewer ini sendiri
        $myHistories = FinalDraftReviewHistory::where('final_draft_id', $finalDraft->id)
            ->where('reviewer_id', $userId)
            ->where('action', 'review_submitted')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('reviewer.final-draft.show', compact('finalDraft', 'myReview', 'myHistories'));
    }

    public function download(FinalDraft $finalDraft)
    {
        $hasAccess = FinalDraftReview::where('final_draft_id', $finalDraft->id)
            ->where('reviewer_id', Auth::id())
            ->exists();

        if (!$hasAccess) {
            abort(403, 'Anda tidak memiliki hak akses untuk mendownload file ini.');
        }

        if (!$finalDraft->file_path || !Storage::disk('public')->exists($finalDraft->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        return response()->download(Storage::disk('public')->path($finalDraft->file_path), $finalDraft->file_name);
    }

    public function validateDraft(Request $request, FinalDraft $finalDraft)
    {
        $hasAccess = FinalDraftReview::where('final_draft_id', $finalDraft->id)
            ->where('reviewer_id', Auth::id())
            ->exists();

        if (!$hasAccess) {
            abort(403, 'Anda tidak memiliki hak akses untuk memvalidasi draft ini.');
        }

        if ($finalDraft->isArchivedPeriode()) {
            return redirect()->back()
                ->with('error', 'Final Draft pada periode yang telah diarsipkan bersifat read-only dan tidak dapat diubah.');
        }

        $request->validate([
            'status' => 'required|in:approved,revision,rejected',
            'catatan_reviewer' => 'required_if:status,revision,rejected|nullable|string|max:1000',
        ], [
            'catatan_reviewer.required_if' => 'Catatan reviewer wajib diisi jika Anda meminta revisi atau menolak final draft.',
        ]);

        try {
            $result = app(FinalDraftReviewService::class)->submitIndividualReview(
                $finalDraft,
                Auth::user(),
                $request->status,
                $request->catatan_reviewer
            );

            if (!$result['aggregated']) {
                $message = 'Penilaian Anda berhasil disimpan. Final Draft masih menunggu penilaian dari Reviewer lainnya (Wait-All).';
            } else {
                $message = match ($result['final_status']) {
                    'approved_by_reviewer' => 'Seluruh Reviewer telah menyetujui Final Draft. Dokumen diteruskan ke LPM.',
                    'revision_by_reviewer' => 'Seluruh Reviewer telah selesai meninjau. Final Draft dikembalikan ke penyusun untuk revisi.',
                    default => 'Seluruh Reviewer telah selesai meninjau. Final Draft ditolak.',
                };
            }

            return redirect()->route('reviewer.final-draft.show', $finalDraft)
                ->with('success', $message);
        } catch (\DomainException | \InvalidArgumentException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        } catch (\Exception $e) {
            Log::error('Error validating final draft by Reviewer: ' . $e->getMessage());

            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat memvalidasi final draft: ' . $e->getMessage());
        }
    }
}
