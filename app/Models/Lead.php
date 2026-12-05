<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Services\LeadBlindIndex;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    protected $fillable = [
        'full_name',
        'email',
        'phone',
        'budget_range',
        'preferred_location',
        'lead_source',
        'lead_type',
        'current_stage',
        'agent_id',
    ];

    protected $hidden = [
        'full_name_hash',
        'email_hash',
        'phone_hash',
    ];

    protected $appends = [
        'is_inactive',
    ];

    protected function casts(): array
    {
        return [
            'full_name' => EncryptedString::class,
            'email' => EncryptedString::class,
            'phone' => EncryptedString::class,
            'budget_range' => EncryptedString::class,
            'preferred_location' => EncryptedString::class,
        ];
    }

    public function save(array $options = []): bool
    {
        $this->syncBlindIndexes();

        return parent::save($options);
    }

    public function isInactiveForOneYear(): bool
    {
        $lastActivityAt = $this->updated_at ?? $this->created_at;

        return $lastActivityAt !== null
            && CarbonImmutable::parse($lastActivityAt)->lte(now()->subYear());
    }

    /**
     * @return Attribute<bool, never>
     */
    protected function isInactive(): Attribute
    {
        return Attribute::get(fn (): bool => $this->isInactiveForOneYear());
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeByFullName(Builder $query, ?string $fullName): Builder
    {
        return $query->where('full_name_hash', app(LeadBlindIndex::class)->name($fullName));
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeByEmail(Builder $query, ?string $email): Builder
    {
        return $query->where('email_hash', app(LeadBlindIndex::class)->email($email));
    }

    /**
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeByPhone(Builder $query, ?string $phone): Builder
    {
        return $query->where('phone_hash', app(LeadBlindIndex::class)->phone($phone));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /**
     * @return HasMany<Deal, $this>
     */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /**
     * @return HasMany<Action, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(Action::class);
    }

    private function syncBlindIndexes(): void
    {
        $index = app(LeadBlindIndex::class);

        $this->setAttribute('full_name_hash', $index->name($this->full_name));
        $this->setAttribute('email_hash', $index->email($this->email));
        $this->setAttribute('phone_hash', $index->phone($this->phone));
    }
}
