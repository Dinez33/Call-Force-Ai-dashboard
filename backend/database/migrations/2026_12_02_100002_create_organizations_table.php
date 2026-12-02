<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 180)->unique();
            $table->string('billing_email', 191);
            $table->string('phone', 32)->nullable();
            $table->string('status', 24)->default('active');
            $table->boolean('has_sms')->default(false);
            $table->boolean('has_call_transfer')->default(false);
            $table->boolean('has_caller_memory')->default(false);
            $table->bigInteger('wallet_balance_credits')->default(0);
            $table->unsignedSmallInteger('max_concurrent_calls')->default(5);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['has_sms', 'has_call_transfer', 'has_caller_memory'], 'orgs_features_idx');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};

