<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $total_floors
 * @property int $completed_floors
 * @property string $project_name
 */
class Project extends Model
{
    protected $fillable = [
        'project_name',
        'project_manager',
        'location_address',
        'total_floors',
        'completed_floors',
        'total_units',
        'due_date',
    ];

    /**
     * @return HasMany<Deal, $this>
     */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }
}
