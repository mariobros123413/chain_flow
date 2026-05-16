<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_block_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_block_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payout_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('serial');
            $table->unsignedBigInteger('company_id');
            $table->decimal('amount', 14, 2);
            $table->unsignedInteger('financial_entity_id');
            $table->string('destination_account', 255);
            $table->unsignedTinyInteger('transfer_result')->default(3);
            $table->string('result_note', 255)->nullable();
            $table->string('email', 150)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_block_details');
    }
};
