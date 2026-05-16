<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Models\TransferBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StorePayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_payout_and_sends_it_to_the_provider(): void
    {
        $paymentMethod = PaymentMethod::query()->create([
            'name' => 'MetodoPago Demo',
            'base_url' => 'https://metodopago.test',
            'processor_id' => 3,
            'requires_prepare_step' => true,
            'fee_client_type' => 'percentage',
            'fee_client_value' => 1.5,
            'fee_company_type' => 'fixed',
            'fee_company_value' => 2,
            'fee_method_type' => 'fixed',
            'fee_method_value' => 0.5,
            'account_regex' => '/^[0-9]{10}$/',
            'account_min_length' => 10,
            'account_max_length' => 10,
        ]);

        Http::fake([
            'https://metodopago.test/api/prepararretiro' => Http::response([
                'values' => [
                    'taTransferenciaBloques' => ['MP-9001'],
                ],
            ], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer test-token',
        ])->postJson('/api/payouts', $this->payload($paymentMethod->id));

        $response->assertCreated()
            ->assertJsonPath('data.tnEstado', 1)
            ->assertJsonPath('data.idempotent', false)
            ->assertJsonPath('data.provider.success', true)
            ->assertJsonPath('data.taRetiros.0', 1);

        $this->assertDatabaseCount('payouts', 1);
        $this->assertDatabaseCount('transfer_blocks', 1);
        $this->assertDatabaseCount('transfer_block_details', 1);
        $this->assertDatabaseHas('transfer_blocks', [
            'id' => 1,
            'provider_reference' => 'MP-9001',
            'status' => TransferBlock::STATUS_PREPARED,
        ]);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://metodopago.test/api/prepararretiro'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request[0]['tnRetiroPago'] === 1
                && $request[0]['tnTransferenciaBloque'] === 1
                && $request[0]['tnProcesadorPagos'] === 3;
        });
    }

    public function test_it_returns_the_existing_block_when_the_request_is_repeated(): void
    {
        $paymentMethod = PaymentMethod::query()->create([
            'name' => 'MetodoPago Demo',
            'base_url' => 'https://metodopago.test',
            'processor_id' => 3,
            'requires_prepare_step' => true,
            'account_regex' => '/^[0-9]{10}$/',
            'account_min_length' => 10,
            'account_max_length' => 10,
        ]);

        Http::fake([
            'https://metodopago.test/api/prepararretiro' => Http::response([
                'values' => [
                    'taTransferenciaBloques' => ['MP-9001'],
                ],
            ], 200),
        ]);

        $payload = $this->payload($paymentMethod->id);

        $this->postJson('/api/payouts', $payload)->assertCreated();
        $duplicateResponse = $this->postJson('/api/payouts', $payload);

        $duplicateResponse->assertOk()
            ->assertJsonPath('data.idempotent', true)
            ->assertJsonPath('data.tnTransferenciaBloque', 1)
            ->assertJsonPath('data.taRetiros.0', 1);

        $this->assertDatabaseCount('payouts', 1);
        $this->assertDatabaseCount('transfer_blocks', 1);
        Http::assertSentCount(1);
    }

    public function test_it_marks_the_block_as_failed_when_the_provider_fails(): void
    {
        $paymentMethod = PaymentMethod::query()->create([
            'name' => 'MetodoPago Demo',
            'base_url' => 'https://metodopago.test',
            'processor_id' => 3,
            'requires_prepare_step' => true,
            'account_regex' => '/^[0-9]{10}$/',
            'account_min_length' => 10,
            'account_max_length' => 10,
        ]);

        Http::fake([
            'https://metodopago.test/api/prepararretiro' => Http::response([
                'message' => 'provider unavailable',
            ], 500),
        ]);

        $response = $this->postJson('/api/payouts', $this->payload($paymentMethod->id));

        $response->assertStatus(502)
            ->assertJsonPath('data.provider.success', false)
            ->assertJsonPath('data.tnEstado', TransferBlock::STATUS_FAILED);

        $this->assertDatabaseHas('transfer_blocks', [
            'id' => 1,
            'status' => TransferBlock::STATUS_FAILED,
            'provider_status_code' => 500,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $paymentMethodId): array
    {
        return [
            'tnEmpresa' => 47,
            'tcTransaccionExterna' => 'EXT-0001',
            'tnTipoDocumento' => 1,
            'tcNumeroDocumento' => '1234567',
            'tcNombreCompleto' => 'Juan',
            'tcApellidosBeneficiario' => 'Perez',
            'tnMonto' => 100,
            'tnPais' => 26,
            'tnMoneda' => 1,
            'tcEmail' => 'cliente@correo.com',
            'tnTelefono' => '77777777',
            'tcURLNotificacion' => 'https://cliente.test/callback',
            'tnEntidadFinanciera' => 12,
            'tnMetodoPago' => $paymentMethodId,
            'tnTipoCuentaBancaria' => 1,
            'tcCuentaDestino' => '1234567890',
            'tcSucursalEntidadFinanciera' => null,
            'tcDireccion' => 'Direccion ejemplo',
            'tcComentario' => 'EXT-0001',
        ];
    }
}
