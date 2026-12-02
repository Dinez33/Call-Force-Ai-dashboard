<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_configs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->unique(); // stripe
            $table->boolean('is_active')->default(true);
            $table->boolean('is_test_mode')->default(true);
            $table->text('publishable_key_encrypted')->nullable();
            $table->text('secret_key_encrypted')->nullable();
            $table->text('webhook_secret_encrypted')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('external_event_id', 191);
            $table->string('event_type', 120);
            $table->foreignId('package_purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload');
            $table->string('status', 32)->default('processing'); // processing, processed, ignored, failed
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_event_id'], 'webhook_provider_event_unique');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payment_gateway_configs');
    }
};

