<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'agent_id',
        'campaign_id',
        'campaign_contact_id',
        'call_sid',
        'direction',
        'call_type',
        'from_number',
        'to_number',
        'duration_seconds',
        'cost_cents',
        'revenue_cents',
        'profit_cents',
        'credits_deducted',
        'status',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'cost_cents' => 'integer',
            'revenue_cents' => 'integer',
            'profit_cents' => 'integer',
            'credits_deducted' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}

