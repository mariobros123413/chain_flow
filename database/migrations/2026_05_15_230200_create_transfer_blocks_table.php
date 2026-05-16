<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_blocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->foreignId('payment_method_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('financial_entity_id');
            $table->decimal('total_amount', 14, 2);
            $table->unsignedInteger('currency_id');
            $table->unsignedTinyInteger('status')->default(1);
            $table->string('provider_reference')->nullable();
            $table->string('provider_idempotency_key')->nullable();
            $table->unsignedSmallInteger('provider_status_code')->nullable();
            $table->timestamp('provider_sent_at')->nullable();
            $table->json('provider_request_payload')->nullable();
            $table->json('provider_response_payload')->nullable();
            $table->text('provider_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_blocks');
    }
};
