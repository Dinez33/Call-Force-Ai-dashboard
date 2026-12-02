<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('campaign_contact_id')->nullable();
            $table->string('call_sid', 64)->unique();
            $table->string('direction', 16)->default('inbound'); // inbound, outbound
            $table->string('call_type', 16)->default('sip'); // sip, web
            $table->string('from_number', 32);
            $table->string('to_number', 32);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->integer('cost_cents');
            $table->integer('revenue_cents');
            $table->integer('profit_cents');
            $table->unsignedInteger('credits_deducted')->default(0);
            $table->string('status', 24)->default('completed'); // completed, failed, no_answer, declined
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['occurred_at', 'organization_id'], 'tx_occurred_org_idx');
            $table->index(['organization_id', 'occurred_at'], 'tx_org_occurred_idx');
            $table->index(['agent_id', 'occurred_at'], 'tx_agent_occurred_idx');
            $table->index(['profit_cents', 'occurred_at'], 'tx_profit_occurred_idx');
            $table->index('campaign_id');
        });

        Schema::create('wallet_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32); // package_purchase, call_usage, manual_adjustment, refund
            $table->bigInteger('credits_delta');
            $table->bigInteger('balance_after');
            $table->string('reference_type', 120)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_ledger_entries');
        Schema::dropIfExists('call_transactions');
    }
};

