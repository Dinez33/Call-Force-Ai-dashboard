<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 180);
            $table->string('outbound_number', 32);
            $table->string('status', 24)->default('queued'); // queued, running, paused, completed, stopped
            $table->unsignedInteger('total_contacts')->default(0);
            $table->string('source_filename', 255)->nullable();
            $table->json('custom_columns')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['agent_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('campaign_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('phone_number', 32);
            $table->string('name', 160)->nullable();
            $table->text('context')->nullable();
            $table->json('custom_fields')->nullable();
            $table->string('status', 24)->default('pending'); // pending, dialing, in_progress, ended, declined, unanswered, failed, cancelled
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('outcome_reason', 191)->nullable();
            $table->timestamp('last_dialed_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'phone_number'], 'campaign_contact_unique_phone');
            $table->index(['campaign_id', 'status']);
            $table->index(['organization_id', 'phone_number', 'status'], 'org_phone_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_contacts');
        Schema::dropIfExists('campaigns');
    }
};

