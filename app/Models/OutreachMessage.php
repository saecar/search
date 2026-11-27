<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $subject
 * @property string $body
 * @property string $status
 * @property int $attempts
 * @property Carbon|null $queued_at
 * @property Carbon|null $sent_at
 * @property string|null $error
 * @property string|null $ai_provider
 * @property string|null $ai_model
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Company|null $company
 */
class OutreachMessage extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_SIMULATED = 'simulated';

    public const STATUS_FAILED = 'failed';

    public const STATUS_NEEDS_REVIEW = 'needs_review';

    public const STATUS_INVALID = 'invalid';

    /**
     * Statuses that permanently lock re-sending or editing without manual intervention.
     *
     * @var array<int, string>
     */
    public const LOCKED_STATUSES = [
        self::STATUS_SENT,
        self::STATUS_SENDING,
        self::STATUS_NEEDS_REVIEW,
    ];

    /**
     * All supported outreach message statuses.
     *
     * @var array<int, string>
     */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_QUEUED,
        self::STATUS_SENDING,
        self::STATUS_SENT,
        self::STATUS_SIMULATED,
        self::STATUS_FAILED,
        self::STATUS_NEEDS_REVIEW,
        self::STATUS_INVALID,
    ];

    protected $fillable = [
        'company_id',
        'user_id',
        'subject',
        'body',
        'status',
        'attempts',
        'queued_at',
        'dispatched_at',
        'sent_at',
        'error',
        'ai_provider',
        'ai_model',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'queued_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<SendLog, $this>
     */
    public function sendLogs(): HasMany
    {
        return $this->hasMany(SendLog::class);
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function isLockedFromResend(): bool
    {
        return in_array($this->status, self::LOCKED_STATUSES, true);
    }
}
