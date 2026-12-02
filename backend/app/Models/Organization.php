<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'billing_email',
        'phone',
        'status',
        'has_sms',
        'has_call_transfer',
        'has_caller_memory',
        'wallet_balance_credits',
        'max_concurrent_calls',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'has_sms' => 'boolean',
            'has_call_transfer' => 'boolean',
            'has_caller_memory' => 'boolean',
            'wallet_balance_credits' => 'integer',
            'max_concurrent_calls' => 'integer',
        ];
    }

    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }

    public function callTransactions(): HasMany
    {
        return $this->hasMany(CallTransaction::class);
    }

    public function packagePurchases(): HasMany
    {
        return $this->hasMany(PackagePurchase::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function walletLedgerEntries(): HasMany
    {
        return $this->hasMany(WalletLedgerEntry::class);
    }
}

