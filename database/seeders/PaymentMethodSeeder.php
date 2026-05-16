<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        PaymentMethod::query()->updateOrCreate(
            ['id' => 1],
            [
                'name' => 'MetodoPago Demo',
                'base_url' => 'https://metodopago.test',
                'prepare_endpoint' => '/api/prepararretiro',
                'authorize_endpoint' => '/api/autorizarretiro',
                'processor_id' => 3,
                'requires_prepare_step' => true,
                'requires_authorize_step' => true,
                'active' => true,
                'fee_client_type' => 'percentage',
                'fee_client_value' => 1.50,
                'fee_company_type' => 'fixed',
                'fee_company_value' => 2.00,
                'fee_method_type' => 'fixed',
                'fee_method_value' => 0.50,
                'account_regex' => '/^[0-9]{10}$/',
                'account_min_length' => 10,
                'account_max_length' => 10,
            ]
        );
    }
}
