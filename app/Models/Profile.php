<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $jurusan
 * @property array<string> $skills
 * @property string|null $ringkasan
 * @property string|null $cv_path
 * @property string $cv_scan_status
 * @property array<string, mixed>|null $cv_scan_result
 * @property string|null $ai_provider
 * @property string|null $ai_model
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Profile extends Model
{
    protected $fillable = [
        'user_id',
        'jurusan',
        'skills',
        'ringkasan',
        'cv_path',
        'cv_scan_status',
        'cv_scan_result',
        'ai_provider',
        'ai_model',
    ];

    protected function casts(): array
    {
        return [
            'skills' => 'array',
            'cv_scan_result' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
