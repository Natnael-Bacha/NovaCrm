<?php

namespace App\Models;

use App\Notifications\AccountRecoveryCode;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;

#[Fillable([
    'full_name',
    'email',
    'password',
    'role',
    'supervisor_id',
    'monthly_target',
    'must_change_password',
])]

#[Hidden([
    'password',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'remember_token',
])]

class User extends Authenticatable implements HasPasskeys, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithPasskeys, Notifiable, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
        ];
    }

    public function sendPasswordResetNotification($token): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        AccountRecoveryVerification::query()
            ->where('user_id', $this->id)
            ->delete();

        AccountRecoveryVerification::query()->create([
            'user_id' => $this->id,
            'code_hash' => hash('sha256', $code),
            'expires_at' => now()->addMinutes(10),
            'attempts' => 0,
        ]);

        $this->notify(new AccountRecoveryCode($code, $token));
    }

    public function getPasskeyDisplayName(): string
    {
        return $this->full_name;
    }

    public function isInactiveForThreeMonths(): bool
    {
        $lastActivityAt = $this->last_login_at ?? $this->created_at;

        return $lastActivityAt !== null
            && CarbonImmutable::parse($lastActivityAt)->lte(now()->subMonths(3));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function agents(): HasMany
    {
        return $this->hasMany(User::class, 'supervisor_id');
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('role', 'admin');
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeSupervisorsUsers(Builder $query): Builder
    {
        return $query->where('role', 'supervisor');
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeAgentsUsers(Builder $query): Builder
    {
        return $query->where('role', 'agent');
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'agent_id');
    }

    /**
     * @return HasMany<Action, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(Action::class, 'assigned_to');
    }
}
