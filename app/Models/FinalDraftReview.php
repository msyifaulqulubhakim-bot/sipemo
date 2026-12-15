<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $final_draft_id
 * @property int $reviewer_id
 * @property string $task_status
 * @property string|null $decision
 * @property string|null $catatan
 * @property int $round
 * @property int $document_version
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property \Illuminate\Support\Carbon|null $snapshot_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FinalDraftReview extends Model
{
    public const TASK_PENDING = 'pending';
    public const TASK_COMPLETED = 'completed';

    public const DECISION_APPROVED = 'approved';
    public const DECISION_REVISION = 'revision';
    public const DECISION_REJECTED = 'rejected';

    protected $fillable = [
        'final_draft_id',
        'reviewer_id',
        'task_status',
        'decision',
        'catatan',
        'round',
        'document_version',
        'reviewed_at',
        'snapshot_at',
    ];

    protected $casts = [
        'round' => 'integer',
        'document_version' => 'integer',
        'reviewed_at' => 'datetime',
        'snapshot_at' => 'datetime',
    ];

    public function finalDraft(): BelongsTo
    {
        return $this->belongsTo(FinalDraft::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id')->withTrashed();
    }

    public function histories(): HasMany
    {
        return $this->hasMany(FinalDraftReviewHistory::class, 'final_draft_review_id');
    }

    public function isPending(): bool
    {
        return $this->task_status === self::TASK_PENDING;
    }

    public function isCompleted(): bool
    {
        return $this->task_status === self::TASK_COMPLETED;
    }

    public function isApproved(): bool
    {
        return $this->isCompleted() && $this->decision === self::DECISION_APPROVED;
    }

    public function isRevisionRequested(): bool
    {
        return $this->isCompleted() && $this->decision === self::DECISION_REVISION;
    }

    public function isRejected(): bool
    {
        return $this->isCompleted() && $this->decision === self::DECISION_REJECTED;
    }

    public function getDecisionLabelAttribute(): string
    {
        if ($this->isPending()) {
            return 'Menunggu Review';
        }

        return match ($this->decision) {
            self::DECISION_APPROVED => 'Disetujui',
            self::DECISION_REVISION => 'Perlu Revisi',
            self::DECISION_REJECTED => 'Ditolak',
            default => 'Menunggu Review',
        };
    }
}
