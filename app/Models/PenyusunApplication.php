<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PenyusunApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'periode_id',
        'nama_penyusun',
        'email',
        'no_wa',
        'nip',
        'nidn',
        'judul_bahan_ajar',
        'jurusan',
        'semester',
        'mata_kuliah',
        'mata_kuliah_id',
        'draft_path',
        'setuju_informasi',
        'setuju_pelaksanaan',
        'setuju_jml_modul',
        'setuju_pembiayaan',
        'status',
        'approved_at',
        'validated_by',
        'rejection_reason',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'periode_id' => 'integer',
        'approved_at' => 'datetime',
        'setuju_informasi' => 'boolean',
        'setuju_pelaksanaan' => 'boolean',
        'setuju_jml_modul' => 'boolean',
        'setuju_pembiayaan' => 'boolean',
    ];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePenyusunan::class, 'periode_id');
    }

    public function scopeInActivePeriod($query)
    {
        return $query->whereHas('periode', fn($q) => $q->where('status', 'active'));
    }

    public function scopeInPeriod($query, $periodeId)
    {
        return $query->where('periode_id', $periodeId);
    }

    public function moduls(): HasMany
    {
        return $this->hasMany(Modul::class);
    }

    public function publicationModuls(): HasMany
    {
        return $this->hasMany(PublicationModul::class);
    }

    // public function tahapPenyusunans(): HasMany
    // {
    //     return $this->hasMany(TahapPenyusunan::class);
    // }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by')->withTrashed();
    }

    public function mataKuliah(): BelongsTo
    {
        return $this->belongsTo(MataKuliah::class, 'mata_kuliah_id');
    }

    public function finalDrafts(): HasMany
    {
        return $this->hasMany(FinalDraft::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function historicalOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'email', 'email');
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

    public function belongsToAuthUser(User $user): bool
    {
        if ($this->user_id !== null) {
            return (int) $this->user_id === (int) $user->id;
        }

        return strcasecmp(trim((string) $this->email), trim((string) $user->email)) === 0;
    }

    // Accessor untuk mendapatkan nama user
    public function getUserNameAttribute()
    {
        if ($this->user_id) {
            return $this->historicalOwner?->name ?? $this->nama_penyusun;
        }

        return $this->user ? $this->user->name : $this->nama_penyusun;
    }

    // Accessor untuk mendapatkan email user
    public function getUserEmailAttribute()
    {
        if ($this->user_id) {
            return $this->historicalOwner?->email ?? $this->email;
        }

        return $this->user ? $this->user->email : $this->email;
    }

    /**
     * Cek apakah email sudah digunakan oleh penyusun yang sudah divalidasi admin
     * pada akun aktif dan periode non-arsip.
     */
    public static function isEmailValidatedByAdmin(string $email): bool
    {
        return self::where('email', trim($email))
            ->where('status', 'approved')
            ->where(function ($q) {
                $q->whereHas('owner')
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('user_id')
                            ->whereExists(function ($uq) {
                                $uq->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('users')
                                    ->whereColumn('users.email', 'penyusun_applications.email')
                                    ->whereNull('users.deleted_at');
                            });
                    });
            })
            ->where(function ($q) {
                $q->whereNull('periode_id')
                    ->orWhereHas('periode', fn ($pq) => $pq->where('status', '!=', 'archived'));
            })
            ->exists();
    }

    /**
     * Cek apakah email sudah pernah digunakan untuk pendaftaran (baik pending maupun approved)
     */
    public static function isEmailUsed(string $email): bool
    {
        return self::where('email', $email)->exists();
    }
}
