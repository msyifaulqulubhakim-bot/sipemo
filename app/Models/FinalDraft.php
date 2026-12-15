<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinalDraft extends Model
{
    protected $fillable = [
        'penyusun_application_id',
        'mata_kuliah_id',
        'judul_modul',
        'deskripsi_modul',
        'file_path',
        'file_name',
        'status',
        'current_version',
        'current_round',
        'catatan_lpm',
        'uploaded_at',
        'lpm_validated_at',
        'lpm_validated_by',
        'reviewer_validated_at',
        'reviewer_validated_by',
        'catatan_reviewer',
    ];

    protected $casts = [
        'current_version' => 'integer',
        'current_round' => 'integer',
        'uploaded_at' => 'datetime',
        'lpm_validated_at' => 'datetime',
        'reviewer_validated_at' => 'datetime',
    ];

    public function penyusunApplication(): BelongsTo
    {
        return $this->belongsTo(PenyusunApplication::class);
    }

    public function mataKuliah(): BelongsTo
    {
        return $this->belongsTo(MataKuliah::class);
    }

    public function lpmValidator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lpm_validated_by')->withTrashed();
    }

    public function reviewerValidator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_validated_by')->withTrashed();
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function isLpmValidated(): bool
    {
        return !is_null($this->lpm_validated_at) && !is_null($this->lpm_validated_by);
    }

    public function publicationModuls(): HasMany
    {
        return $this->hasMany(PublicationModul::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(FinalDraftReview::class, 'final_draft_id')->orderBy('id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FinalDraftVersion::class, 'final_draft_id')->orderBy('version_number');
    }

    public function reviewHistories(): HasMany
    {
        return $this->hasMany(FinalDraftReviewHistory::class, 'final_draft_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function reviewForUser(int $userId): ?FinalDraftReview
    {
        if ($this->relationLoaded('reviews')) {
            return $this->reviews->firstWhere('reviewer_id', $userId);
        }

        return $this->reviews()->where('reviewer_id', $userId)->first();
    }

    public function isArchivedPeriode(): bool
    {
        $periode = $this->penyusunApplication?->periode;
        return $periode ? $periode->isArchived() : false;
    }

    public function hasAllReviewersApproved(): bool
    {
        $reviews = $this->relationLoaded('reviews') ? $this->reviews : $this->reviews()->get();
        if ($reviews->isEmpty()) {
            return $this->status === 'approved_by_reviewer';
        }

        return $reviews->every(fn (FinalDraftReview $review) => $review->isApproved());
    }

    public function isReadyForLpm(): bool
    {
        return $this->status === 'approved_by_reviewer' && $this->hasAllReviewersApproved();
    }

    public function reviewProgressSummary(): array
    {
        $reviews = $this->relationLoaded('reviews') ? $this->reviews : $this->reviews()->get();
        $total = $reviews->count();
        $pending = $reviews->where('task_status', FinalDraftReview::TASK_PENDING)->count();
        $approved = $reviews->filter(fn (FinalDraftReview $r) => $r->isApproved())->count();
        $revision = $reviews->filter(fn (FinalDraftReview $r) => $r->isRevisionRequested())->count();
        $rejected = $reviews->filter(fn (FinalDraftReview $r) => $r->isRejected())->count();

        return [
            'total' => $total,
            'pending' => $pending,
            'completed' => $total - $pending,
            'approved' => $approved,
            'revision' => $revision,
            'rejected' => $rejected,
        ];
    }
}
