<?php

namespace App\Services;

use App\Models\Jurusan;
use App\Models\PenyusunApplication;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ApprovedPenyusunFilterService
{
    /**
     * Terapkan pencarian berdasarkan nama penyusun, judul modul aplikasi, atau judul modul/final draft.
     *
     * @param  array<int, string>  $searchableRelations
     */
    public function applySearch(Builder $query, Request $request, array $searchableRelations = ['finalDrafts']): Builder
    {
        if (!$request->filled('search')) {
            return $query;
        }

        $search = trim((string) $request->input('search'));
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search, $searchableRelations) {
            $q->where('nama_penyusun', 'like', "%{$search}%")
                ->orWhere('judul_bahan_ajar', 'like', "%{$search}%");

            if (in_array('finalDrafts', $searchableRelations, true)) {
                $q->orWhereHas('finalDrafts', function (Builder $qf) use ($search) {
                    $qf->where('judul_modul', 'like', "%{$search}%");
                });
            }

            if (in_array('moduls', $searchableRelations, true)) {
                $q->orWhereHas('moduls', function (Builder $qm) use ($search) {
                    $qm->where('judul_modul', 'like', "%{$search}%");
                });
            }

            if (in_array('publicationModuls', $searchableRelations, true)) {
                $q->orWhereHas('publicationModuls', function (Builder $qp) use ($search) {
                    $qp->where('judul_modul', 'like', "%{$search}%");
                });
            }
        });
    }

    /**
     * Terapkan filter status untuk halaman pengelolaan/monitoring Final Draft.
     *
     * @param  array<int, string>  $allowedStatuses
     */
    public function applyFinalDraftStatus(Builder $query, Request $request, array $allowedStatuses): Builder
    {
        if (!$request->filled('status')) {
            return $query;
        }

        $status = (string) $request->input('status');

        if ($status === 'belum_upload') {
            return $query->whereDoesntHave('finalDrafts');
        }

        if (in_array($status, $allowedStatuses, true)) {
            return $query->whereHas('finalDrafts', function (Builder $q) use ($status) {
                $q->where('status', $status);
            });
        }

        return $query;
    }

    /**
     * Terapkan filter status untuk halaman Admin Penyusunan Modul (Tahap 1-4).
     */
    public function applyModulStatus(Builder $query, Request $request): Builder
    {
        if (!$request->filled('status')) {
            return $query;
        }

        $status = (string) $request->input('status');

        if ($status === 'pending') {
            return $query->whereHas('moduls', fn (Builder $q) => $q->where('status', 'pending'));
        }

        if ($status === 'rejected') {
            return $query->whereHas('moduls', fn (Builder $q) => $q->where('status', 'rejected'));
        }

        if ($status === 'selesai') {
            for ($tahap = 1; $tahap <= 4; $tahap++) {
                $query->whereHas('moduls', function (Builder $q) use ($tahap) {
                    $q->where('status', 'approved')
                        ->whereHas('tahapPenyusunan', fn (Builder $qt) => $qt->where('tahap', $tahap));
                });
            }

            return $query;
        }

        if ($status === 'belum_diunggah') {
            return $query
                ->whereDoesntHave('moduls', fn (Builder $q) => $q->whereIn('status', ['pending', 'rejected']))
                ->where(function (Builder $q) {
                    for ($tahap = 1; $tahap <= 4; $tahap++) {
                        $q->orWhereDoesntHave('moduls', function (Builder $qm) use ($tahap) {
                            $qm->where('status', 'approved')
                                ->whereHas('tahapPenyusunan', fn (Builder $qt) => $qt->where('tahap', $tahap));
                        });
                    }
                });
        }

        return $query;
    }

    /**
     * Terapkan filter status untuk halaman Admin Kelola Publikasi Modul.
     */
    public function applyPublicationStatus(Builder $query, Request $request): Builder
    {
        if (!$request->filled('status')) {
            return $query;
        }

        $status = (string) $request->input('status');

        if (in_array($status, ['approved', 'rejected', 'pending'], true)) {
            return $query->whereHas('publicationModuls', function (Builder $q) use ($status) {
                $q->where('status', $status);
            });
        }

        if ($status === 'siap_upload') {
            return $query->whereDoesntHave('publicationModuls')
                ->whereHas('finalDrafts', function (Builder $q) {
                    $q->where('status', 'approved')
                        ->whereNotNull('lpm_validated_at')
                        ->whereNotNull('lpm_validated_by');
                });
        }

        if ($status === 'belum_tersedia') {
            return $query->whereDoesntHave('publicationModuls')
                ->whereDoesntHave('finalDrafts', function (Builder $q) {
                    $q->where('status', 'approved')
                        ->whereNotNull('lpm_validated_at')
                        ->whereNotNull('lpm_validated_by');
                });
        }

        return $query;
    }

    /**
     * Kelompokkan hasil paginasi berdasarkan jurusan untuk mempertahankan tata letak per-jurusan.
     */
    public function groupPaginatedByJurusan(LengthAwarePaginator $paginatedPenyusuns, Request $request): Collection
    {
        $items = collect($paginatedPenyusuns->items());
        $hasFilter = $this->hasActiveFilter($request);

        $penyusunsByJurusan = $items->groupBy(function (PenyusunApplication $penyusun) {
            return $penyusun->mataKuliah->jurusan->nama_jurusan ?? 'Lainnya';
        });

        $allJurusans = Jurusan::whereHas('mataKuliah')->orderBy('id', 'asc')->get();
        $result = collect();

        $includeEmptyJurusans = !$hasFilter && $paginatedPenyusuns->currentPage() === 1;

        foreach ($allJurusans as $jurusan) {
            $group = $penyusunsByJurusan->get($jurusan->nama_jurusan);
            if ($group && $group->isNotEmpty()) {
                $result->put($jurusan->nama_jurusan, $group);
            } elseif ($includeEmptyJurusans) {
                $result->put($jurusan->nama_jurusan, collect());
            }
        }

        if ($penyusunsByJurusan->has('Lainnya')) {
            $result->put('Lainnya', $penyusunsByJurusan->get('Lainnya'));
        }

        return $result;
    }

    public function hasActiveFilter(Request $request): bool
    {
        return trim((string) $request->input('search', '')) !== ''
            || trim((string) $request->input('status', '')) !== '';
    }
}
