<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('phone_number', 32);
            $table->string('voice', 64)->default('nova');
            $table->json('languages');
            $table->string('direction', 24)->default('both'); // inbound, outbound, both
            $table->string('call_type', 24)->default('sip');  // sip, web
            $table->string('status', 24)->default('active');  // active, inactive
            $table->string('sip_uri', 255)->nullable();
            $table->text('system_prompt')->nullable();
            $table->boolean('transfer_enabled')->default(false);
            $table->string('transfer_number', 32)->nullable();
            $table->string('transfer_condition', 191)->nullable();
            $table->unsignedSmallInteger('transfer_timeout_seconds')->default(20);
            $table->boolean('warm_transfer')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status']);
            $table->index(['status', 'direction', 'call_type']);
            $table->index('phone_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};

