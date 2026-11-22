<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $filename
 * @property int $total
 * @property int $valid
 * @property int $duplicate
 * @property int $invalid
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ImportBatch extends Model
{
    use HasFactory;

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'filename',
        'total',
        'valid',
        'duplicate',
        'invalid',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'valid' => 'integer',
            'duplicate' => 'integer',
            'invalid' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
