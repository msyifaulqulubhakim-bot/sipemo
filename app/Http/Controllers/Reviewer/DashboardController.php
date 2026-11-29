<?php

namespace App\Http\Controllers\Reviewer;

use App\Http\Controllers\Controller;
use App\Models\FinalDraft;
use App\Models\FinalDraftReview;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        // Mata kuliah yang ditugaskan saat ini ke reviewer ini
        $totalCourses = $user->assignedMataKuliahs()->count();

        // Statistik berdasarkan snapshot tugas review milik reviewer ini sendiri (Blind Review)
        $pendingReviews = FinalDraftReview::where('reviewer_id', $user->id)
            ->where('task_status', FinalDraftReview::TASK_PENDING)
            ->whereHas('finalDraft', fn ($q) => $q->where('status', 'pending_review'))
            ->count();

        $approvedReviews = FinalDraftReview::where('reviewer_id', $user->id)
            ->where('task_status', FinalDraftReview::TASK_COMPLETED)
            ->where('decision', FinalDraftReview::DECISION_APPROVED)
            ->count();

        $rejectedReviews = FinalDraftReview::where('reviewer_id', $user->id)
            ->where('task_status', FinalDraftReview::TASK_COMPLETED)
            ->whereIn('decision', [FinalDraftReview::DECISION_REVISION, FinalDraftReview::DECISION_REJECTED])
            ->count();

        // Ambil final draft terbaru yang ditugaskan dalam snapshot reviewer ini
        $latestDrafts = FinalDraft::whereHas('reviews', fn ($q) => $q->where('reviewer_id', $user->id))
            ->with([
                'penyusunApplication',
                'mataKuliah',
                'reviews' => fn ($q) => $q->where('reviewer_id', $user->id),
            ])
            ->orderBy('uploaded_at', 'desc')
            ->take(5)
            ->get();

        return view('reviewer.dashboard', compact('totalCourses', 'pendingReviews', 'approvedReviews', 'rejectedReviews', 'latestDrafts'));
    }
}
