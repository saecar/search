<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $outreach_message_id
 * @property int $attempt
 * @property string $result
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property-read OutreachMessage|null $outreachMessage
 */
class SendLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'outreach_message_id',
        'attempt',
        'result',
        'error',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OutreachMessage, $this>
     */
    public function outreachMessage(): BelongsTo
    {
        return $this->belongsTo(OutreachMessage::class);
    }
}
