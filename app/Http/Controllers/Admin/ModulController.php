<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Jurusan;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\TahapPenyusunan;
use App\Services\ApprovedPenyusunFilterService;
use App\Services\NotificationService;
use App\Services\PeriodeArchivingService;
use App\Services\PeriodeContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;

class ModulController extends Controller
{
    public function index(Request $request, PeriodeContextService $periodeContext)
    {
        $activePeriode = $periodeContext->getActivePeriode();
        $selectedPeriodeId = $request->filled('periode_id') ? (int) $request->periode_id : null;

        $summaryQuery = PenyusunApplication::where('status', 'approved')
            ->with(['moduls.tahapPenyusunan']);
        $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($summaryQuery, $selectedPeriodeId, $activePeriode);
        $allPenyusuns = $summaryQuery->get();

        // Hitung summary data
        $totalPenyusun = $allPenyusuns->count();

        // Hitung penyusun yang menunggu validasi (memiliki modul dengan status pending)
        $menungguValidasi = $allPenyusuns->filter(function ($penyusun) {
            return $penyusun->moduls->where('status', 'pending')->count() > 0;
        })->count();

        // Ambil semua tahap yang tersedia untuk periode aktif / terpilih
        $totalTahap = $activePeriode
            ? TahapPenyusunan::where('periode_id', $selectedPeriodeId ?? $activePeriode->id)->count()
            : TahapPenyusunan::global()->count();
        $expectedTahap = $totalTahap > 0 ? range(1, $totalTahap) : [];

        // Hitung penyusun yang selesai penyusunan (memiliki modul dengan status approved untuk seluruh tahap)
        $selesaiPenyusunan = $allPenyusuns->filter(function ($penyusun) use ($totalTahap, $expectedTahap) {
            if ($totalTahap == 0) {
                return false;
            }

            $approvedModuls = $penyusun->moduls->where('status', 'approved');
            if ($approvedModuls->count() == 0) {
                return false;
            }

            $tahapApproved = $approvedModuls->pluck('tahapPenyusunan.tahap')->filter()->unique()->sort()->values()->toArray();

            return count($tahapApproved) == $totalTahap && $tahapApproved == $expectedTahap;
        })->count();

        // Query pencarian, filter status, dan paginasi (periode aktif)
        $query = PenyusunApplication::where('status', 'approved')
            ->with(['mataKuliah.jurusan', 'moduls.tahapPenyusunan']);
        $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($query, $selectedPeriodeId, $activePeriode);

        $filterService = app(ApprovedPenyusunFilterService::class);
        $filterService->applySearch($query, $request, ['moduls']);
        $filterService->applyModulStatus($query, $request);

        $penyusunsPaginator = $query->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        $penyusunsByJurusanWithAll = $filterService->groupPaginatedByJurusan($penyusunsPaginator, $request);

        return view('admin.modul.index', compact('penyusunsByJurusanWithAll', 'penyusunsPaginator', 'totalPenyusun', 'menungguValidasi', 'selesaiPenyusunan'));
    }

    public function show($penyusunApplicationId)
    {
        $penyusunApplication = PenyusunApplication::with(['mataKuliah.jurusan', 'moduls.tahapPenyusunan', 'validator', 'periode.tahapPenyusunans'])
            ->findOrFail($penyusunApplicationId);

        $activePeriode = \App\Models\PeriodePenyusunan::query()
            ->where('status', 'active')
            ->with('tahapPenyusunans')
            ->first();
        $tahaps = $penyusunApplication->periode
            ? $penyusunApplication->periode->tahapPenyusunans
            : ($activePeriode
                ? $activePeriode->tahapPenyusunans
                : TahapPenyusunan::query()->whereNull('periode_id')->orderBy('tahap')->get());

        return view('admin.modul.show', compact('penyusunApplication', 'tahaps'));
    }

    public function approve(Request $request, Modul $modul)
    {
        $modul->loadMissing(['penyusunApplication.periode', 'tahapPenyusunan.periode']);
        if ($modul->penyusunApplication?->periode?->isArchived() || $modul->tahapPenyusunan?->periode?->isArchived()) {
            return redirect()->back()
                ->with('error', 'Modul pada periode yang telah diarsipkan bersifat read-only dan tidak dapat diubah.');
        }

        $request->validate([
            'catatan_admin' => 'nullable|string|max:1000',
        ]);

        $oldStatus = $modul->status;

        $modul->update([
            'status' => 'approved',
            'catatan_admin' => $request->catatan_admin,
            'validated_at' => now(),
            'validated_by' => Auth::id(),
        ]);

        if ($oldStatus !== 'approved') {
            $modul->loadMissing(['penyusunApplication.periode', 'tahapPenyusunan']);
            app(NotificationService::class)->sendModulValidated($modul, 'approved', $request->catatan_admin);
        } else {
            $modul->loadMissing(['penyusunApplication.periode']);
        }

        if ($modul->penyusunApplication?->periode) {
            app(PeriodeArchivingService::class)->tryAutoArchive(
                $modul->penyusunApplication->periode,
                'modul_approved'
            );
        }

        return redirect()->back()
            ->with('success', 'Modul berhasil disetujui.');
    }

    public function reject(Request $request, Modul $modul)
    {
        $modul->loadMissing(['penyusunApplication.periode', 'tahapPenyusunan.periode']);
        if ($modul->penyusunApplication?->periode?->isArchived() || $modul->tahapPenyusunan?->periode?->isArchived()) {
            return redirect()->back()
                ->with('error', 'Modul pada periode yang telah diarsipkan bersifat read-only dan tidak dapat diubah.');
        }

        $request->validate([
            'catatan_admin' => 'required|string|max:1000',
        ]);

        $oldStatus = $modul->status;

        $modul->update([
            'status' => 'rejected',
            'catatan_admin' => $request->catatan_admin,
            'validated_at' => now(),
            'validated_by' => Auth::id(),
        ]);

        if ($oldStatus !== 'rejected') {
            $modul->loadMissing(['penyusunApplication', 'tahapPenyusunan']);
            app(NotificationService::class)->sendModulValidated($modul, 'rejected', $request->catatan_admin);
        }

        return redirect()->back()
            ->with('success', 'Modul berhasil ditolak dengan catatan. Penyusun harus upload ulang.');
    }

    public function rejectWithoutNote(Modul $modul)
    {
        $modul->loadMissing(['penyusunApplication.periode', 'tahapPenyusunan.periode']);
        if ($modul->penyusunApplication?->periode?->isArchived() || $modul->tahapPenyusunan?->periode?->isArchived()) {
            return redirect()->back()
                ->with('error', 'Modul pada periode yang telah diarsipkan bersifat read-only dan tidak dapat diubah.');
        }

        $oldStatus = $modul->status;

        $modul->update([
            'status' => 'rejected',
            'catatan_admin' => null,
            'validated_at' => now(),
            'validated_by' => Auth::id(),
        ]);

        if ($oldStatus !== 'rejected') {
            $modul->loadMissing(['penyusunApplication', 'tahapPenyusunan']);
            app(NotificationService::class)->sendModulValidated($modul, 'rejected', null);
        }

        return redirect()->back()
            ->with('success', 'Modul berhasil ditolak. Penyusun harus upload ulang.');
    }

    public function revokeApproval(Modul $modul)
    {
        $modul->loadMissing(['penyusunApplication.periode', 'tahapPenyusunan.periode']);
        if ($modul->penyusunApplication?->periode?->isArchived() || $modul->tahapPenyusunan?->periode?->isArchived()) {
            return redirect()->back()
                ->with('error', 'Modul pada periode yang telah diarsipkan bersifat read-only dan tidak dapat diubah.');
        }

        // Hanya bisa membatalkan jika statusnya approved
        if ($modul->status !== 'approved') {
            return redirect()->back()
                ->with('error', 'Hanya modul yang sudah disetujui yang dapat dibatalkan persetujuannya.');
        }

        $modul->update([
            'status' => 'pending',
            'validated_at' => null,
            'validated_by' => null,
            // Catatan admin tetap dipertahankan untuk referensi
        ]);

        return redirect()->back()
            ->with('success', 'Persetujuan modul berhasil dibatalkan. Status kembali ke menunggu validasi.');
    }

    public function download(Modul $modul)
    {
        if (!$modul->file_path || !Storage::disk('public')->exists($modul->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        return response()->download(Storage::disk('public')->path($modul->file_path), $modul->file_name);
    }

    public function pending(PeriodeContextService $periodeContext)
    {
        $activePeriode = $periodeContext->getActivePeriode();
        $moduls = Modul::pending()
            ->whereHas('penyusunApplication', fn ($q) => $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($q, null, $activePeriode))
            ->with(['penyusunApplication', 'mataKuliah'])
            ->orderBy('uploaded_at', 'asc')
            ->paginate(20);

        return view('admin.modul.pending', compact('moduls'));
    }

    public function approved(PeriodeContextService $periodeContext)
    {
        $activePeriode = $periodeContext->getActivePeriode();
        $moduls = Modul::approved()
            ->whereHas('penyusunApplication', fn ($q) => $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($q, null, $activePeriode))
            ->with(['penyusunApplication', 'mataKuliah', 'validator'])
            ->orderBy('validated_at', 'desc')
            ->paginate(20);

        return view('admin.modul.approved', compact('moduls'));
    }

    public function rejected(PeriodeContextService $periodeContext)
    {
        $activePeriode = $periodeContext->getActivePeriode();
        $moduls = Modul::rejected()
            ->whereHas('penyusunApplication', fn ($q) => $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($q, null, $activePeriode))
            ->with(['penyusunApplication', 'mataKuliah', 'validator'])
            ->orderBy('validated_at', 'desc')
            ->paginate(20);

        return view('admin.modul.rejected', compact('moduls'));
    }
}
