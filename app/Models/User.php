<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property string $role
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Profile|null $profile
 * @property-read Company|null $company
 * @property-read GoogleToken|null $googleToken
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_GUEST = 'guest';

    public const ROLE_PELAMAR = 'pelamar';

    public const ROLE_PERUSAHAAN = 'perusahaan';

    public const ROLE_ADMIN = 'admin';

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isPelamar(): bool
    {
        return $this->role === self::ROLE_PELAMAR;
    }

    public function isPerusahaan(): bool
    {
        return $this->role === self::ROLE_PERUSAHAAN;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isWhitelisted(): bool
    {
        $whitelist = array_map(
            fn (mixed $email): string => strtolower(trim((string) $email)),
            (array) config('automation.whitelist', [])
        );

        $userEmail = strtolower(trim((string) $this->email));

        return in_array($userEmail, $whitelist, true);
    }

    public function canAccessAutomation(): bool
    {
        return $this->isWhitelisted() && $this->email_verified_at !== null;
    }

    /**
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * @return HasOne<Company, $this>
     */
    public function company(): HasOne
    {
        return $this->hasOne(Company::class, 'owner_user_id');
    }

    /**
     * @return HasMany<JobApplication, $this>
     */
    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    /**
     * @return HasMany<CompanyMatch, $this>
     */
    public function companyMatches(): HasMany
    {
        return $this->hasMany(CompanyMatch::class);
    }

    /**
     * @return HasMany<OutreachMessage, $this>
     */
    public function outreachMessages(): HasMany
    {
        return $this->hasMany(OutreachMessage::class);
    }

    /**
     * @return HasOne<GoogleToken, $this>
     */
    public function googleToken(): HasOne
    {
        return $this->hasOne(GoogleToken::class);
    }

    /**
     * @return HasMany<ImportBatch, $this>
     */
    public function importBatches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }
}
