<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public const AUTH_SOURCE_PORTAL = 'portal';
    public const AUTH_SOURCE_LOCAL = 'local';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'username',
        'nip',
        'nidn',
        'auth_source',
        'password',
        'is_admin',
        'is_penyusun',
        'is_lpm',
        'is_reviewer',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_penyusun' => 'boolean',
            'is_lpm' => 'boolean',
            'is_reviewer' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function isPortalAuth(): bool
    {
        return $this->auth_source === self::AUTH_SOURCE_PORTAL;
    }

    public function isLocalAuth(): bool
    {
        return $this->auth_source === self::AUTH_SOURCE_LOCAL;
    }

    public function isActiveAccount(): bool
    {
        return (bool) ($this->is_active ?? true);
    }

    public function scopeFindByLoginIdentity($query, string $identity)
    {
        return $query->where(function ($q) use ($identity) {
            $q->where('username', $identity)
                ->orWhere('nip', $identity)
                ->orWhere('nidn', $identity);
        });
    }

    /**
     * Get the appropriate dashboard route based on user role
     */
    public function getDashboardRoute(): string
    {
        if ($this->is_admin) {
            return 'admin.dashboard';
        }
        
        if ($this->is_penyusun) {
            return 'penyusun.dashboard';
        }

        if ($this->is_lpm) {
            return 'lpm.dashboard';
        }

        if ($this->is_reviewer) {
            return 'reviewer.dashboard';
        }
        
        return 'dashboard';
    }

    public function reviewerMataKuliahs(): HasMany
    {
        return $this->hasMany(MataKuliah::class, 'reviewer_id');
    }

    public function assignedMataKuliahs(): BelongsToMany
    {
        return $this->belongsToMany(MataKuliah::class, 'mata_kuliah_reviewer', 'reviewer_id', 'mata_kuliah_id')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function finalDraftReviews(): HasMany
    {
        return $this->hasMany(FinalDraftReview::class, 'reviewer_id');
    }

    public function isActiveReviewer(): bool
    {
        return (bool) $this->is_reviewer && $this->isActiveAccount();
    }

    public function reviewerApplications(): HasMany
    {
        return $this->hasMany(ReviewerApplication::class, 'email', 'email');
    }

    public function reviewerApplicationsByUser(): HasMany
    {
        return $this->hasMany(ReviewerApplication::class, 'user_id');
    }

    public function hasApprovedReviewerApplication(): bool
    {
        return ReviewerApplication::forUser($this)
            ->where('status', 'approved')
            ->exists();
    }

    public function validatedFinalDrafts(): HasMany
    {
        return $this->hasMany(FinalDraft::class, 'validated_by');
    }

    public function lpmValidatedFinalDrafts(): HasMany
    {
        return $this->hasMany(FinalDraft::class, 'lpm_validated_by');
    }

    public function reviewerValidatedFinalDrafts(): HasMany
    {
        return $this->hasMany(FinalDraft::class, 'reviewer_validated_by');
    }

    public function periodeHistories(): HasMany
    {
        return $this->hasMany(PeriodeHistory::class, 'user_id');
    }
}
