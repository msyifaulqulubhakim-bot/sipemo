<?php

namespace App\Http\Controllers\Lpm;

use App\Http\Controllers\Controller;
use App\Models\FinalDraft;
use App\Models\User;
use App\Services\PeriodeContextService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(PeriodeContextService $periodeContext)
    {
        $activePeriode = $periodeContext->getActivePeriode();
        $scopeApp = fn ($q) => $periodeContext->scopeApplicationsToActiveOrSelectedPeriod($q, null, $activePeriode);

        $stats = [
            'total_pending' => FinalDraft::where('status', 'approved_by_reviewer')
                ->whereHas('penyusunApplication', $scopeApp)
                ->count(),
            'total_approved' => FinalDraft::where('status', 'approved')
                ->whereHas('penyusunApplication', $scopeApp)
                ->count(),
            'total_rejected' => FinalDraft::where('status', 'rejected')
                ->whereHas('penyusunApplication', $scopeApp)
                ->count(),
            'total_validated_by_lpm' => User::where('is_penyusun', true)->count(),
        ];

        return view('lpm.dashboard', compact('stats', 'activePeriode'));
    }
}
