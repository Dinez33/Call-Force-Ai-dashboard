<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agent extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'name',
        'phone_number',
        'voice',
        'languages',
        'direction',
        'call_type',
        'status',
        'sip_uri',
        'system_prompt',
        'transfer_enabled',
        'transfer_number',
        'transfer_condition',
        'transfer_timeout_seconds',
        'warm_transfer',
    ];

    protected function casts(): array
    {
        return [
            'languages' => 'array',
            'transfer_enabled' => 'boolean',
            'transfer_timeout_seconds' => 'integer',
            'warm_transfer' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function callTransactions(): HasMany
    {
        return $this->hasMany(CallTransaction::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }
}

