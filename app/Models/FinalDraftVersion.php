<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $final_draft_id
 * @property int $version_number
 * @property string $judul_modul
 * @property string|null $deskripsi_modul
 * @property string $file_path
 * @property string $file_name
 * @property int|null $uploaded_by
 * @property \Illuminate\Support\Carbon|null $uploaded_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class FinalDraftVersion extends Model
{
    protected $fillable = [
        'final_draft_id',
        'version_number',
        'judul_modul',
        'deskripsi_modul',
        'file_path',
        'file_name',
        'uploaded_by',
        'uploaded_at',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'uploaded_at' => 'datetime',
    ];

    public function finalDraft(): BelongsTo
    {
        return $this->belongsTo(FinalDraft::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }
}
