<?php

namespace App\Services;

use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PeriodeContextService
{
    public function getActivePeriode(): ?PeriodePenyusunan
    {
        return PeriodePenyusunan::active()
            ->with('tahapPenyusunans')
            ->first();
    }

    /**
     * Ambil aplikasi Penyusun yang disetujui pada periode aktif berjalan.
     * Tidak pernah mengambil fallback dari periode yang sudah diarsipkan
     * maupun data legacy dengan periode_id NULL agar progres tidak tercampur.
     */
    public function getActiveApplicationForPenyusun(User $user, ?PeriodePenyusunan $activePeriode = null): ?PenyusunApplication
    {
        $activePeriode ??= $this->getActivePeriode();
        if (!$activePeriode) {
            return null;
        }

        $relations = [
            'mataKuliah.jurusan',
            'periode.tahapPenyusunans',
            'moduls.tahapPenyusunan',
            'finalDrafts',
            'publicationModuls',
        ];

        return PenyusunApplication::forUser($user)
            ->where('status', 'approved')
            ->where('periode_id', $activePeriode->id)
            ->with($relations)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Ambil pengajuan pending / rejected milik Penyusun untuk siklus aktif (belum approved).
     */
    public function getLatestPendingOrRejectedForCurrentCycle(User $user, ?PeriodePenyusunan $activePeriode = null): ?PenyusunApplication
    {
        $activePeriode ??= $this->getActivePeriode();
        if (!$activePeriode) {
            return null;
        }

        return PenyusunApplication::forUser($user)
            ->whereIn('status', ['pending', 'rejected'])
            ->where('periode_id', $activePeriode->id)
            ->with(['mataKuliah.jurusan', 'moduls.tahapPenyusunan', 'finalDrafts', 'publicationModuls'])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Ambil seluruh aplikasi Penyusun pada periode yang sudah diarsipkan (read-only).
     */
    public function getArchivedApplicationsForPenyusun(User $user): Collection
    {
        return PenyusunApplication::forUser($user)
            ->where('status', 'approved')
            ->whereHas('periode', fn (Builder $q) => $q->where('status', 'archived'))
            ->with([
                'periode',
                'mataKuliah.jurusan',
                'moduls.tahapPenyusunan',
                'finalDrafts.lpmValidator',
                'publicationModuls',
            ])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Batasi query PenyusunApplication agar hanya menampilkan periode aktif (atau periode yang dipilih eksplisit).
     * Bila tidak ada periode aktif dan tidak ada filter periode eksplisit, kembalikan query kosong.
     */
    public function scopeApplicationsToActiveOrSelectedPeriod(
        Builder $query,
        ?int $selectedPeriodeId = null,
        ?PeriodePenyusunan $activePeriode = null
    ): Builder {
        if ($selectedPeriodeId !== null) {
            return $query->where('periode_id', $selectedPeriodeId);
        }

        $activePeriode ??= $this->getActivePeriode();
        if (!$activePeriode) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('periode_id', $activePeriode->id);
    }

    /**
     * Scope query PenyusunApplication pada periode yang tidak diarsipkan (aktif / menunggu).
     */
    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('periode_id')
                ->orWhereHas('periode', fn (Builder $pq) => $pq->where('status', '!=', 'archived'));
        });
    }
}
