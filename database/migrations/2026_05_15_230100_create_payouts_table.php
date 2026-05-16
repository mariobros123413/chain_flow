<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->foreignId('payment_method_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('processor_id');
            $table->string('external_transaction', 100);
            $table->unsignedInteger('document_type');
            $table->string('document_number', 50);
            $table->string('beneficiary_name', 150);
            $table->string('beneficiary_last_name', 150)->nullable();
            $table->decimal('amount', 14, 2);
            $table->decimal('amount_client', 14, 2)->default(0);
            $table->decimal('amount_company', 14, 2)->default(0);
            $table->decimal('amount_method', 14, 2)->default(0);
            $table->unsignedInteger('country_id');
            $table->unsignedInteger('currency_id');
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('notification_url')->nullable();
            $table->unsignedInteger('financial_entity_id');
            $table->unsignedInteger('bank_account_type_id');
            $table->string('destination_account', 255);
            $table->string('financial_entity_branch', 100)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('comment', 255)->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();

            $table->index(['company_id', 'external_transaction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
    }
};
