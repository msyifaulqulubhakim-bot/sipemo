<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MataKuliah extends Model
{
    protected $table = 'mata_kuliahs';
    
    protected $fillable = [
        'jurusan_id',
        'nama_mata_kuliah',
        'kode_mata_kuliah',
        'semester',
        'sks',
        'deskripsi',
        'reviewer_id',
    ];

    protected $casts = [
        'semester' => 'integer',
        'sks' => 'integer',
    ];

    public function jurusan(): BelongsTo
    {
        return $this->belongsTo(Jurusan::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function reviewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'mata_kuliah_reviewer', 'mata_kuliah_id', 'reviewer_id')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function moduls(): HasMany
    {
        return $this->hasMany(Modul::class);
    }

    public function finalDrafts(): HasMany
    {
        return $this->hasMany(FinalDraft::class);
    }

    public function penyusunApplications(): HasMany
    {
        return $this->hasMany(PenyusunApplication::class, 'mata_kuliah_id');
    }
}
