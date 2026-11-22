<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $company_id
 * @property int $skor
 * @property string $label
 * @property string $alasan
 * @property string|null $label_override
 * @property string|null $ai_provider
 * @property string|null $ai_model
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CompanyMatch extends Model
{
    use HasFactory;

    public const LABEL_COCOK = 'cocok';

    public const LABEL_RAGU = 'ragu';

    public const LABEL_TIDAK_COCOK = 'tidak_cocok';

    protected $fillable = [
        'user_id',
        'company_id',
        'skor',
        'label',
        'alasan',
        'label_override',
        'ai_provider',
        'ai_model',
    ];

    protected function casts(): array
    {
        return [
            'skor' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function effectiveLabel(): string
    {
        return $this->label_override ?? $this->label;
    }
}
