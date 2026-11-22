<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $judul
 * @property string|null $deskripsi
 * @property int $kuota
 * @property array $skills_dicari
 * @property bool $aktif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class JobOpening extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'judul',
        'deskripsi',
        'kuota',
        'skills_dicari',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'kuota' => 'integer',
            'skills_dicari' => 'array',
            'aktif' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }
}
