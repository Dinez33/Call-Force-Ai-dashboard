<?php

namespace App\Models;

use App\Enums\CampaignContactStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignContact extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'organization_id',
        'phone_number',
        'name',
        'context',
        'custom_fields',
        'status',
        'attempts',
        'duration_seconds',
        'outcome_reason',
        'last_dialed_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignContactStatus::class,
            'custom_fields' => 'array',
            'attempts' => 'integer',
            'duration_seconds' => 'integer',
            'last_dialed_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

