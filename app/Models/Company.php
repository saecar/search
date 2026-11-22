<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nama
 * @property string $email
 * @property string|null $bidang
 * @property string|null $deskripsi
 * @property string|null $alamat
 * @property string|null $website
 * @property string $source
 * @property string $status
 * @property int|null $owner_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read OutreachMessage|null $outreachMessage
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    public const SOURCE_PORTAL = 'portal';

    public const SOURCE_EXCEL = 'excel';

    public const SOURCE_IMPORT = 'excel';

    protected $fillable = [
        'nama',
        'email',
        'bidang',
        'deskripsi',
        'alamat',
        'website',
        'source',
        'status',
        'owner_user_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * @return HasMany<JobOpening, $this>
     */
    public function jobOpenings(): HasMany
    {
        return $this->hasMany(JobOpening::class);
    }

    /**
     * @return HasMany<CompanyMatch, $this>
     */
    public function companyMatches(): HasMany
    {
        return $this->hasMany(CompanyMatch::class);
    }

    /**
     * @return HasMany<CompanyMatch, $this>
     */
    public function matches(): HasMany
    {
        return $this->hasMany(CompanyMatch::class);
    }

    /**
     * @return HasOne<OutreachMessage, $this>
     */
    public function outreachMessage(): HasOne
    {
        return $this->hasOne(OutreachMessage::class);
    }

    /**
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_VERIFIED);
    }
}
