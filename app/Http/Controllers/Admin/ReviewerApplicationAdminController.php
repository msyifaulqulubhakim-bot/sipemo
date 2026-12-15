<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReviewerApplication;
use App\Models\MataKuliah;
use App\Models\Jurusan;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\UserIdentityService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ReviewerApplicationAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = ReviewerApplication::query();

        // Pencarian
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('nama_reviewer', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('nidn', 'like', "%{$search}%");
            });
        }

        // Filter status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $query->orderBy('created_at', 'desc');

        $perPage = (int) $request->get('per_page', 15);
        $allowedPerPage = [15, 30, 60, 100];
        if (!in_array($perPage, $allowedPerPage)) {
            $perPage = 15;
        }

        $applications = $query->paginate($perPage)->withQueryString();

        $stats = [
            'total' => ReviewerApplication::count(),
            'pending' => ReviewerApplication::where('status', 'pending')->count(),
            'approved' => ReviewerApplication::where('status', 'approved')->count(),
            'rejected' => ReviewerApplication::where('status', 'rejected')->count(),
        ];

        return view('admin.reviewer.index', compact('applications', 'stats'));
    }

    public function show(ReviewerApplication $application)
    {
        // Ambil jurusan aktif yang memiliki mata kuliah untuk di-assign (S1 dan S2 PJJ PAI)
        $jurusans = Jurusan::whereHas('mataKuliah')->with('mataKuliah.reviewers')->orderBy('id', 'asc')->get();
        
        // Ambil user reviewer jika statusnya approved
        $user = null;
        $assignedMkIds = [];
        if ($application->status === 'approved') {
            $user = User::where('email', $application->email)->first();
            if ($user) {
                $assignedMkIds = $user->assignedMataKuliahs()->pluck('mata_kuliahs.id')->toArray();
            }
        }

        return view('admin.reviewer.show', compact('application', 'jurusans', 'assignedMkIds', 'user'));
    }

    public function approve(Request $request, ReviewerApplication $application)
    {
        $request->validate([
            'mata_kuliah_ids' => 'nullable|array',
            'mata_kuliah_ids.*' => 'exists:mata_kuliahs,id',
        ]);

        $wasApproved = $application->status === 'approved';

        $assignedMkNames = [];
        if ($request->filled('mata_kuliah_ids')) {
            $assignedMkNames = MataKuliah::whereIn('id', $request->mata_kuliah_ids)
                ->pluck('nama_mata_kuliah')
                ->toArray();
        }

        try {
            DB::transaction(function () use ($application, $request) {
                $passwordPlain = $application->nidn ?: 'Password123!';

                // Cocokkan akun existing (mis. dosen Portal) atau buat akun Reviewer lokal baru.
                // Menjaga auth_source dan role Penyusun bila sudah ada pada akun yang sama.
                $user = app(UserIdentityService::class)->resolveOrCreateUserForApplication([
                    'email' => $application->email,
                    'name' => $application->nama_reviewer,
                    'nip' => $application->nip,
                    'nidn' => $application->nidn,
                    'default_password' => $passwordPlain,
                ], 'is_reviewer', User::AUTH_SOURCE_LOCAL);

            // Setujui pendaftaran dan hubungkan dengan akun User pemiliknya
            $application->user_id = $user->id;
            $application->status = 'approved';
            $application->approved_at = now();
            $application->validated_by = Auth::id();
            $application->save();

            // Set penugasan mata kuliah pada tabel pivot (tanpa menghapus reviewer lain & tanpa mengubah snapshot Final Draft berjalan)
            $selectedMkIds = collect($request->input('mata_kuliah_ids', []))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $user->assignedMataKuliahs()->syncWithPivotValues($selectedMkIds, [
                'assigned_by' => Auth::id(),
            ]);

            // Kompatibilitas kolom lama reviewer_id pada mata_kuliahs
            $removedMkIds = MataKuliah::where('reviewer_id', $user->id)
                ->when(!empty($selectedMkIds), fn ($q) => $q->whereNotIn('id', $selectedMkIds))
                ->pluck('id');

            foreach ($removedMkIds as $mkId) {
                $fallbackReviewerId = DB::table('mata_kuliah_reviewer')
                    ->where('mata_kuliah_id', $mkId)
                    ->value('reviewer_id');
                MataKuliah::whereKey($mkId)->update(['reviewer_id' => $fallbackReviewerId]);
            }

            if (!empty($selectedMkIds)) {
                MataKuliah::whereIn('id', $selectedMkIds)
                    ->whereNull('reviewer_id')
                    ->update(['reviewer_id' => $user->id]);
            }
        });
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Kirim notifikasi email hanya jika status berubah menjadi approved setelah transaksi DB berhasil di-commit
        if (!$wasApproved) {
            app(NotificationService::class)->sendReviewerApproved($application, $assignedMkNames);
        }

        return redirect()->route('admin.reviewer.show', $application)->with('status', 'Pendaftaran reviewer berhasil disetujui dan penugasan mata kuliah telah diperbarui.');
    }

    public function reject(Request $request, ReviewerApplication $application)
    {
        if ($application->status !== 'pending') {
            return back()->with('error', 'Pendaftaran sudah diproses.');
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        $application->update([
            'status' => 'rejected',
            'rejection_reason' => $request->rejection_reason,
            'validated_by' => Auth::id(),
        ]);

        // Kirim notifikasi email penolakan
        app(NotificationService::class)->sendReviewerRejected($application, $request->rejection_reason);

        return redirect()->route('admin.reviewer.index')->with('status', 'Pendaftaran reviewer berhasil ditolak.');
    }

    public function destroy(Request $request, ReviewerApplication $application)
    {
        if ($application->status === 'approved') {
            $confirmation = $request->input('confirmation');
            if (!$confirmation || strtoupper(trim($confirmation)) !== 'YA') {
                return back()->with('error', 'Konfirmasi penghapusan tidak valid. Silakan ketik "YA" untuk menghapus.');
            }

            DB::transaction(function () use ($application) {
                // Hapus sertifikasi
                if ($application->sertifikasi_path && Storage::disk('public')->exists($application->sertifikasi_path)) {
                    Storage::disk('public')->delete($application->sertifikasi_path);
                }

                // Ambil user pemilik aplikasi ini
                $user = $application->user_id
                    ? User::find($application->user_id)
                    : User::where('email', $application->email)->first();
                if ($user) {
                    // Lepas penugasan masa depan pada pivot & kolom lama (snapshot Final Draft tetap utuh)
                    $affectedMkIds = MataKuliah::where('reviewer_id', $user->id)->pluck('id');
                    $user->assignedMataKuliahs()->detach();

                    foreach ($affectedMkIds as $mkId) {
                        $fallbackReviewerId = DB::table('mata_kuliah_reviewer')
                            ->where('mata_kuliah_id', $mkId)
                            ->value('reviewer_id');
                        MataKuliah::whereKey($mkId)->update(['reviewer_id' => $fallbackReviewerId]);
                    }

                    $hasReviewHistory = \App\Models\FinalDraftReview::where('reviewer_id', $user->id)->exists();

                    // Hapus user hanya jika tidak punya role lain dan tidak punya riwayat snapshot review
                    if (!$hasReviewHistory && $user->is_reviewer && !$user->is_admin && !$user->is_lpm && !$user->is_penyusun) {
                        $user->delete();
                    } else {
                        $user->is_reviewer = false;
                        $user->save();
                    }
                }

                $application->delete();
            });

            return redirect()->route('admin.reviewer.index')->with('success', 'Data reviewer dan akun terkait berhasil dihapus.');
        }

        // Untuk rejected
        if ($application->status === 'rejected') {
            if ($application->sertifikasi_path && Storage::disk('public')->exists($application->sertifikasi_path)) {
                Storage::disk('public')->delete($application->sertifikasi_path);
            }
            $application->delete();
            return redirect()->route('admin.reviewer.index')->with('success', 'Data pendaftaran reviewer berhasil dihapus.');
        }

        return back()->with('error', 'Pendaftaran pending tidak dapat dihapus. Silakan tolak terlebih dahulu.');
    }

    public function downloadCertification(ReviewerApplication $application)
    {
        if (!$application->sertifikasi_path || !Storage::disk('public')->exists($application->sertifikasi_path)) {
            return back()->with('error', 'File sertifikasi tidak ditemukan.');
        }

        return response()->download(
            Storage::disk('public')->path($application->sertifikasi_path),
            $application->sertifikasi_name
        );
    }
}
