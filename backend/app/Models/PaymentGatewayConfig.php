<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGatewayConfig extends Model
{
    protected $fillable = [
        'provider',
        'is_active',
        'is_test_mode',
        'publishable_key_encrypted',
        'secret_key_encrypted',
        'webhook_secret_encrypted',
        'updated_by',
    ];

    protected $hidden = [
        'publishable_key_encrypted',
        'secret_key_encrypted',
        'webhook_secret_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_test_mode' => 'boolean',
            'publishable_key_encrypted' => 'encrypted',
            'secret_key_encrypted' => 'encrypted',
            'webhook_secret_encrypted' => 'encrypted',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function maskSecret(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        $len = strlen($value);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }

        $prefix = substr($value, 0, min(7, $len - 4));
        $suffix = substr($value, -4);

        return $prefix . str_repeat('•', max(6, $len - strlen($prefix) - 4)) . $suffix;
    }

    /**
     * Safe API payload that never returns decrypted secret keys.
     *
     * @return array<string, mixed>
     */
    public function toMaskedArray(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'is_active' => $this->is_active,
            'is_test_mode' => $this->is_test_mode,
            'publishable_key_masked' => self::maskSecret($this->publishable_key_encrypted),
            'secret_key_masked' => self::maskSecret($this->secret_key_encrypted),
            'webhook_secret_masked' => self::maskSecret($this->webhook_secret_encrypted),
            'has_publishable_key' => ! empty($this->publishable_key_encrypted),
            'has_secret_key' => ! empty($this->secret_key_encrypted),
            'has_webhook_secret' => ! empty($this->webhook_secret_encrypted),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

