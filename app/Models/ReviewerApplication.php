<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewerApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'nama_reviewer',
        'email',
        'no_wa',
        'nip',
        'nidn',
        'sertifikasi_path',
        'sertifikasi_name',
        'status',
        'rejection_reason',
        'approved_at',
        'validated_by',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'approved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function historicalUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by')->withTrashed();
    }

    public function scopeForUser($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where('user_id', $user->id)
                ->orWhere(function ($legacy) use ($user) {
                    $legacy->whereNull('user_id')
                        ->where('email', $user->email);
                });
        });
    }
}
