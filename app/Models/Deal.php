<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Lead $lead
 * @property-read Unit $unit
 */
class Deal extends Model
{
    protected $fillable = [
        'lead_id',
        'project_id',
        'unit_id',
        'collector_id',
        'deal_amount',
        'down_payment',
        'payment_status',
        'payment_cycle',
        'number_of_installments',
        'installment_amount',
        'start_date',
        'commission_type',
        'commission_value',
        'beneficiary',
        'commission_trigger',
    ];

    protected $casts = [
        'start_date' => 'date',
    ];

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_id');
    }
}
