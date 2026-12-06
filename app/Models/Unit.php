<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $status
 */
class Unit extends Model
{
    protected $fillable = [
        'project_id',
        'unit_number',
        'floor',
        'unit_type',
        'size',
        'price',
        'status',
    ];

    /**
     * Unit belongs to a project
     */
    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasOne<Deal, $this>
     */
    public function deal(): HasOne
    {
        return $this->hasOne(Deal::class);
    }
}
