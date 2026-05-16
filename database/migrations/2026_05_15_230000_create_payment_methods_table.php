<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_url');
            $table->string('prepare_endpoint')->default('/api/prepararretiro');
            $table->string('authorize_endpoint')->default('/api/autorizarretiro');
            $table->unsignedInteger('processor_id');
            $table->boolean('requires_prepare_step')->default(true);
            $table->boolean('requires_authorize_step')->default(true);
            $table->boolean('active')->default(true);
            $table->string('fee_client_type')->default('fixed');
            $table->decimal('fee_client_value', 12, 2)->default(0);
            $table->string('fee_company_type')->default('fixed');
            $table->decimal('fee_company_value', 12, 2)->default(0);
            $table->string('fee_method_type')->default('fixed');
            $table->decimal('fee_method_value', 12, 2)->default(0);
            $table->string('account_regex')->nullable();
            $table->unsignedSmallInteger('account_min_length')->nullable();
            $table->unsignedSmallInteger('account_max_length')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
