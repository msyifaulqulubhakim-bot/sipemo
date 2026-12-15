<?php

namespace App\Http\Controllers\Lpm;

use App\Http\Controllers\Controller;
use App\Services\PeriodeContextService;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function index(Request $request, PeriodeContextService $periodeContext)
    {
        $activePeriode = $periodeContext->getActivePeriode();
        $selectedPeriodeId = $request->filled('periode_id') ? (int) $request->periode_id : null;

        // Ambil semua penyusun yang approved pada periode aktif (atau periode yang dipilih) dengan relasi yang diperlukan
        $query = \App\Models\PenyusunApplication::where('status', 'approved')
            ->with(['mataKuliah.jurusan', 'moduls.tahapPenyusunan', 'finalDrafts', 'publicationModuls']);
        $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($query, $selectedPeriodeId, $activePeriode);

        $penyusuns = $query->orderBy('created_at', 'desc')
            ->get();

        // Ambil jurusan yang aktif untuk penyusunan modul (S1 dan S2 PJJ PAI)
        $allJurusans = \App\Models\Jurusan::whereHas('mataKuliah')->orderBy('id', 'asc')->get();

        // Kelompokkan penyusun berdasarkan jurusan
        $penyusunsByJurusan = $penyusuns->groupBy(function($penyusun) {
            return $penyusun->mataKuliah->jurusan->nama_jurusan ?? 'Lainnya';
        });

        // Pastikan semua jurusan ada dalam array, meskipun kosong
        $penyusunsByJurusanWithAll = collect();
        foreach($allJurusans as $jurusan) {
            $penyusunsByJurusanWithAll->put($jurusan->nama_jurusan, $penyusunsByJurusan->get($jurusan->nama_jurusan, collect()));
        }

        // Tambahkan jurusan "Lainnya" jika ada penyusun tanpa jurusan
        if($penyusunsByJurusan->has('Lainnya')) {
            $penyusunsByJurusanWithAll->put('Lainnya', $penyusunsByJurusan->get('Lainnya'));
        }

        // Hitung statistik summary
        $totalPenyusun = $penyusuns->count();
        
        // Selesai Penyusunan: yang sudah validasi tahap 1 sampai 6
        $selesaiPenyusunan = $penyusuns->filter(function($penyusun) {
            return $penyusun->moduls->where('status', 'approved')->count() >= 6;
        })->count();
        
        // Final Draft Disetujui: final draft yang sudah disetujui LPM
        $finalDraftDisetujui = $penyusuns->filter(function($penyusun) {
            $finalDraft = $penyusun->finalDrafts->first();
            return $finalDraft && $finalDraft->isLpmValidated() && $finalDraft->status === 'approved';
        })->count();
        
        // Selesai Publikasi: publikasi yang sudah divalidasi admin
        $selesaiPublikasi = $penyusuns->filter(function($penyusun) {
            $publication = $penyusun->publicationModuls->first();
            return $publication && $publication->status === 'approved';
        })->count();
        
        return view('lpm.monitoring', compact('penyusunsByJurusanWithAll', 'totalPenyusun', 'selesaiPenyusunan', 'finalDraftDisetujui', 'selesaiPublikasi'));
    }
}
