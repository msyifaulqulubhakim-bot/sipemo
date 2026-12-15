<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Jurusan;
use App\Models\MataKuliah;
use App\Models\ReviewerApplication;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MataKuliahController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = MataKuliah::with(['jurusan', 'reviewers'])
            ->withCount('reviewers');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('nama_mata_kuliah', 'like', "%{$search}%")
                        ->orWhere('kode_mata_kuliah', 'like', "%{$search}%");
                });
            }
        }

        $mataKuliah = $query->orderBy('semester', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('admin.mata-kuliah.index', compact('mataKuliah'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $jurusan = Jurusan::all();
        return view('admin.mata-kuliah.create', compact('jurusan'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'jurusan_id' => 'required|exists:jurusans,id',
            'nama_mata_kuliah' => 'required|string|max:255',
            'kode_mata_kuliah' => 'required|string|max:10|unique:mata_kuliahs',
            'semester' => 'required|integer|min:1|max:8',
            'sks' => 'required|integer|in:2,3',
            'deskripsi' => 'nullable|string',
        ]);

        MataKuliah::create($request->all());

        return redirect()->route('admin.mata-kuliah.index')
            ->with('success', 'Mata kuliah berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(MataKuliah $mataKuliah)
    {
        $mataKuliah->load(['jurusan', 'reviewers']);

        $eligibleReviewers = User::where('is_reviewer', true)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('reviewer_applications')
                    ->whereColumn('reviewer_applications.email', 'users.email')
                    ->where('reviewer_applications.status', 'approved');
            })
            ->orderBy('name')
            ->get();

        return view('admin.mata-kuliah.show', compact('mataKuliah', 'eligibleReviewers'));
    }

    /**
     * Kelola penugasan banyak reviewer pada mata kuliah (hanya berlaku untuk Final Draft baru).
     */
    public function assignReviewers(Request $request, MataKuliah $mataKuliah)
    {
        $request->validate([
            'reviewer_ids' => 'required|array|min:1',
            'reviewer_ids.*' => 'integer|exists:users,id',
        ], [
            'reviewer_ids.required' => 'Minimal satu Reviewer harus dipilih untuk mata kuliah ini.',
            'reviewer_ids.min' => 'Minimal satu Reviewer harus ditugaskan pada mata kuliah ini.',
        ]);

        $reviewerIds = collect($request->input('reviewer_ids', []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $validReviewers = User::whereIn('id', $reviewerIds)
            ->where('is_reviewer', true)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('reviewer_applications')
                    ->whereColumn('reviewer_applications.email', 'users.email')
                    ->where('reviewer_applications.status', 'approved');
            })
            ->pluck('id');

        if ($validReviewers->count() !== $reviewerIds->count()) {
            return redirect()->back()
                ->with('error', 'Hanya akun Reviewer aktif yang telah disetujui Admin yang dapat ditugaskan.')
                ->withInput();
        }

        DB::transaction(function () use ($mataKuliah, $reviewerIds) {
            $mataKuliah->reviewers()->syncWithPivotValues($reviewerIds->all(), [
                'assigned_by' => Auth::id(),
            ]);

            // Kompatibilitas kolom lama
            $mataKuliah->update([
                'reviewer_id' => $reviewerIds->first(),
            ]);
        });

        return redirect()->route('admin.mata-kuliah.show', $mataKuliah)
            ->with('success', 'Penugasan Reviewer berhasil diperbarui untuk pengajuan Final Draft berikutnya.');
    }

    /**
     * Hapus satu reviewer dari penugasan mata kuliah (minimal 1 reviewer harus tersisa).
     */
    public function removeReviewer(MataKuliah $mataKuliah, User $reviewer)
    {
        $currentCount = $mataKuliah->reviewers()->count();
        if ($currentCount <= 1 && $mataKuliah->reviewers()->where('users.id', $reviewer->id)->exists()) {
            return redirect()->back()
                ->with('error', 'Mata kuliah harus memiliki minimal satu Reviewer yang ditugaskan.');
        }

        DB::transaction(function () use ($mataKuliah, $reviewer) {
            $mataKuliah->reviewers()->detach($reviewer->id);

            if ((int) $mataKuliah->reviewer_id === (int) $reviewer->id) {
                $nextId = $mataKuliah->reviewers()->value('users.id');
                $mataKuliah->update(['reviewer_id' => $nextId]);
            }
        });

        return redirect()->route('admin.mata-kuliah.show', $mataKuliah)
            ->with('success', 'Reviewer berhasil dihapus dari penugasan mata kuliah (berlaku untuk Final Draft berikutnya).');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(MataKuliah $mataKuliah)
    {
        $jurusan = Jurusan::all();
        return view('admin.mata-kuliah.edit', compact('mataKuliah', 'jurusan'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, MataKuliah $mataKuliah)
    {
        $request->validate([
            'jurusan_id' => 'required|exists:jurusans,id',
            'nama_mata_kuliah' => 'required|string|max:255',
            'kode_mata_kuliah' => 'required|string|max:10|unique:mata_kuliahs,kode_mata_kuliah,' . $mataKuliah->id,
            'semester' => 'required|integer|min:1|max:8',
            'sks' => 'required|integer|in:2,3',
            'deskripsi' => 'nullable|string',
        ]);

        $mataKuliah->update($request->all());

        return redirect()->route('admin.mata-kuliah.index')
            ->with('success', 'Mata kuliah berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(MataKuliah $mataKuliah)
    {
        // Dapatkan semua PenyusunApplication yang mata_kuliah_id-nya sama dengan $mataKuliah->id
        $applications = \App\Models\PenyusunApplication::where('mata_kuliah_id', $mataKuliah->id)->get();

        foreach ($applications as $application) {
            // Hapus akun penyusun jika ada (berdasarkan email)
            if ($application->email) {
                $user = \App\Models\User::where('email', $application->email)->first();
                if ($user) {
                    $user->delete();
                }
            }
            
            // Hapus application (cascade deletes associated moduls, final_drafts, dll)
            $application->delete();
        }

        // Hapus mata kuliah
        $mataKuliah->delete();

        return redirect()->route('admin.mata-kuliah.index')
            ->with('success', 'Mata kuliah beserta proses penyusunan dan akun penyusunnya berhasil dihapus.');
    }
}
