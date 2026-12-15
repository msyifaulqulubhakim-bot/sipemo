<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $final_draft_id
 * @property int|null $final_draft_review_id
 * @property int|null $reviewer_id
 * @property int|null $actor_id
 * @property int $round
 * @property int $document_version
 * @property string $action
 * @property string|null $status_before
 * @property string|null $status_after
 * @property string|null $decision
 * @property string|null $catatan
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FinalDraftReviewHistory extends Model
{
    protected $fillable = [
        'final_draft_id',
        'final_draft_review_id',
        'reviewer_id',
        'actor_id',
        'round',
        'document_version',
        'action',
        'status_before',
        'status_after',
        'decision',
        'catatan',
    ];

    protected $casts = [
        'round' => 'integer',
        'document_version' => 'integer',
    ];

    public function finalDraft(): BelongsTo
    {
        return $this->belongsTo(FinalDraft::class);
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(FinalDraftReview::class, 'final_draft_review_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id')->withTrashed();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
