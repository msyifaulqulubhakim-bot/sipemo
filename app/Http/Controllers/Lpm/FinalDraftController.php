<?php

namespace App\Http\Controllers\Lpm;

use App\Http\Controllers\Controller;
use App\Models\FinalDraft;
use App\Services\ApprovedPenyusunFilterService;
use App\Services\NotificationService;
use App\Services\PeriodeArchivingService;
use App\Services\PeriodeContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class FinalDraftController extends Controller
{
    public function index(Request $request, PeriodeContextService $periodeContext)
    {
        $activePeriode = $periodeContext->getActivePeriode();
        $selectedPeriodeId = $request->filled('periode_id') ? (int) $request->periode_id : null;

        $baseQuery = \App\Models\PenyusunApplication::where('status', 'approved')
            ->with(['mataKuliah.jurusan', 'moduls.tahapPenyusunan', 'finalDrafts', 'publicationModuls']);
        $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($baseQuery, $selectedPeriodeId, $activePeriode);

        $totalPenyusun = (clone $baseQuery)->count();

        $filterService = app(ApprovedPenyusunFilterService::class);
        $filterService->applySearch($baseQuery, $request, ['finalDrafts']);
        $filterService->applyFinalDraftStatus($baseQuery, $request, [
            'approved_by_reviewer',
            'approved',
            'rejected',
            'pending_review',
            'rejected_by_reviewer',
        ]);

        $penyusunsPaginator = $baseQuery->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        $penyusunsByJurusanWithAll = $filterService->groupPaginatedByJurusan($penyusunsPaginator, $request);

        // Ambil final drafts untuk statistik (sesuai periode aktif atau periode yang dipilih)
        $finalDrafts = FinalDraft::whereIn('status', ['approved_by_reviewer', 'approved', 'rejected'])
            ->whereHas('penyusunApplication', fn ($q) => $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($q, $selectedPeriodeId, $activePeriode))
            ->with(['penyusunApplication', 'mataKuliah', 'lpmValidator'])
            ->orderBy('created_at', 'desc')
            ->get();

        return view('lpm.final-draft.index', compact('penyusunsByJurusanWithAll', 'finalDrafts', 'penyusunsPaginator', 'totalPenyusun', 'activePeriode'));
    }

    public function show(FinalDraft $finalDraft)
    {
        $finalDraft->load(['penyusunApplication.periode', 'mataKuliah', 'lpmValidator', 'reviews.reviewer', 'versions']);
        
        return view('lpm.final-draft.show', compact('finalDraft'));
    }

    public function download(FinalDraft $finalDraft)
    {
        if (!$finalDraft->file_path || !Storage::disk('public')->exists($finalDraft->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        return response()->download(Storage::disk('public')->path($finalDraft->file_path), $finalDraft->file_name);
    }

    public function validate(Request $request, FinalDraft $finalDraft)
    {
        if ($finalDraft->isArchivedPeriode()) {
            return redirect()->back()
                ->with('error', 'Final Draft pada periode yang telah diarsipkan bersifat read-only dan tidak dapat divalidasi.');
        }

        if (!$finalDraft->isReadyForLpm()) {
            return redirect()->back()
                ->with('error', 'Final Draft belum memenuhi syarat persetujuan seluruh Reviewer.');
        }

        $request->validate([
            'status' => 'required|in:approved,rejected',
            'catatan_lpm' => 'nullable|string|max:1000',
        ]);

        try {
            $oldStatus = $finalDraft->status;

            // LPM langsung menentukan status final (approved/rejected)
            $finalDraft->update([
                'status' => $request->status,
                'catatan_lpm' => $request->catatan_lpm,
                'lpm_validated_at' => now(),
                'lpm_validated_by' => Auth::id(),
            ]);

            Log::info('Final draft validated by LPM', [
                'final_draft_id' => $finalDraft->id,
                'lpm_decision' => $request->status,
                'final_status' => $request->status,
                'lpm_id' => Auth::id(),
                'lpm_name' => Auth::user()->name
            ]);

            // Kirim notifikasi email ke Penyusun hanya jika status berubah
            if ($oldStatus !== $request->status) {
                $finalDraft->loadMissing(['penyusunApplication.periode', 'mataKuliah']);
                app(NotificationService::class)->sendFinalDraftLpmValidated(
                    $finalDraft,
                    $request->status,
                    $request->catatan_lpm
                );
            } else {
                $finalDraft->loadMissing(['penyusunApplication.periode']);
            }

            if ($request->status === 'approved' && $finalDraft->penyusunApplication?->periode) {
                app(PeriodeArchivingService::class)->tryAutoArchive(
                    $finalDraft->penyusunApplication->periode,
                    'lpm_final_draft_approved'
                );
            }

            $message = $request->status === 'approved' 
                ? 'Final draft disetujui LPM.' 
                : 'Final draft ditolak LPM.';

            return redirect()->route('lpm.final-draft.index')
                ->with('success', $message);
                
        } catch (\Exception $e) {
            Log::error('Error validating final draft by LPM: ' . $e->getMessage());
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat memvalidasi final draft: ' . $e->getMessage());
        }
    }
}
