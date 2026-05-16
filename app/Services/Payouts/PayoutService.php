<?php

namespace App\Services\Payouts;

use App\Models\PaymentMethod;
use App\Models\Payout;
use App\Models\TransferBlock;
use App\Models\TransferBlockDetail;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PayoutService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function create(array $payload, ?string $authorizationHeader = null): array
    {
        $existingPayout = Payout::query()
            ->where('company_id', $payload['tnEmpresa'])
            ->where('external_transaction', $payload['tcTransaccionExterna'])
            ->whereIn('status', [
                Payout::STATUS_PREPARED,
                Payout::STATUS_PROCESSING,
                Payout::STATUS_COMPLETED,
            ])
            ->with('transferBlockDetail.transferBlock')
            ->first();

        if ($existingPayout !== null && $existingPayout->transferBlockDetail?->transferBlock !== null) {
            return $this->buildResponse(
                $existingPayout,
                $existingPayout->transferBlockDetail->transferBlock,
                true,
                [
                    'attempted' => false,
                    'success' => true,
                    'status_code' => null,
                    'response' => null,
                ],
                200
            );
        }

        $paymentMethod = PaymentMethod::query()
            ->whereKey($payload['tnMetodoPago'])
            ->where('active', true)
            ->first();

        if ($paymentMethod === null) {
            throw ValidationException::withMessages([
                'tnMetodoPago' => 'El metodo de pago no existe o no esta habilitado.',
            ]);
        }

        $this->validateDestinationAccount($payload['tcCuentaDestino'], $paymentMethod);

        $amounts = $this->calculateAmounts((float) $payload['tnMonto'], $paymentMethod);

        /** @var array{payout: \App\Models\Payout, transferBlock: \App\Models\TransferBlock} $entities */
        $entities = DB::transaction(function () use ($payload, $paymentMethod, $amounts): array {
            $payout = Payout::query()->create([
                'company_id' => $payload['tnEmpresa'],
                'payment_method_id' => $paymentMethod->id,
                'processor_id' => $paymentMethod->processor_id,
                'external_transaction' => $payload['tcTransaccionExterna'],
                'document_type' => $payload['tnTipoDocumento'],
                'document_number' => $payload['tcNumeroDocumento'],
                'beneficiary_name' => $payload['tcNombreCompleto'],
                'beneficiary_last_name' => $payload['tcApellidosBeneficiario'],
                'amount' => $payload['tnMonto'],
                'amount_client' => $amounts['amount_client'],
                'amount_company' => $amounts['amount_company'],
                'amount_method' => $amounts['amount_method'],
                'country_id' => $payload['tnPais'],
                'currency_id' => $payload['tnMoneda'],
                'email' => $payload['tcEmail'] ?? null,
                'phone' => $payload['tnTelefono'] ?? null,
                'notification_url' => $payload['tcURLNotificacion'] ?? null,
                'financial_entity_id' => $payload['tnEntidadFinanciera'],
                'bank_account_type_id' => $payload['tnTipoCuentaBancaria'],
                'destination_account' => $payload['tcCuentaDestino'],
                'financial_entity_branch' => $payload['tcSucursalEntidadFinanciera'] ?? null,
                'address' => $payload['tcDireccion'] ?? null,
                'comment' => $payload['tcComentario'] ?? null,
                'status' => Payout::STATUS_PREPARED,
            ]);

            $transferBlock = TransferBlock::query()->create([
                'company_id' => $payload['tnEmpresa'],
                'payment_method_id' => $paymentMethod->id,
                'financial_entity_id' => $payload['tnEntidadFinanciera'],
                'total_amount' => $payload['tnMonto'],
                'currency_id' => $payload['tnMoneda'],
                'status' => TransferBlock::STATUS_PREPARED,
            ]);

            TransferBlockDetail::query()->create([
                'transfer_block_id' => $transferBlock->id,
                'payout_id' => $payout->id,
                'serial' => 1,
                'company_id' => $payload['tnEmpresa'],
                'amount' => $payload['tnMonto'],
                'financial_entity_id' => $payload['tnEntidadFinanciera'],
                'destination_account' => $payload['tcCuentaDestino'],
                'transfer_result' => TransferBlockDetail::RESULT_PENDING,
                'result_note' => $payload['tcTransaccionExterna'],
                'email' => $payload['tcEmail'] ?? null,
            ]);

            return [
                'payout' => $payout,
                'transferBlock' => $transferBlock,
            ];
        });

        $payout = $entities['payout'];
        $transferBlock = $entities['transferBlock'];

        $providerPayload = [[
            ...Arr::only($payload, [
                'tcTransaccionExterna',
                'tnTipoDocumento',
                'tcNumeroDocumento',
                'tcNombreCompleto',
                'tcApellidosBeneficiario',
                'tnMonto',
                'tnPais',
                'tnMoneda',
                'tcEmail',
                'tnTelefono',
                'tcURLNotificacion',
                'tnEntidadFinanciera',
                'tnMetodoPago',
                'tnTipoCuentaBancaria',
                'tcCuentaDestino',
                'tcSucursalEntidadFinanciera',
                'tcDireccion',
                'tcComentario',
            ]),
            'tnRetiroPago' => $payout->id,
            'tnTransferenciaBloque' => $transferBlock->id,
            'tnProcesadorPagos' => $paymentMethod->processor_id,
        ]];

        $providerResult = $this->dispatchPrepareStep(
            $paymentMethod,
            $transferBlock,
            $providerPayload,
            $authorizationHeader
        );

        return $this->buildResponse(
            $payout->fresh('transferBlockDetail.transferBlock') ?? $payout,
            $transferBlock->fresh('details') ?? $transferBlock,
            false,
            $providerResult,
            $providerResult['success'] ? 201 : 502
        );
    }

    /**
     * @return array{amount_client: float, amount_company: float, amount_method: float}
     */
    private function calculateAmounts(float $baseAmount, PaymentMethod $paymentMethod): array
    {
        return [
            'amount_client' => $this->applyFee($baseAmount, $paymentMethod->fee_client_type, (float) $paymentMethod->fee_client_value),
            'amount_company' => $this->applyFee($baseAmount, $paymentMethod->fee_company_type, (float) $paymentMethod->fee_company_value),
            'amount_method' => $this->applyFee($baseAmount, $paymentMethod->fee_method_type, (float) $paymentMethod->fee_method_value),
        ];
    }

    private function applyFee(float $baseAmount, ?string $type, float $value): float
    {
        if ($type === 'percentage') {
            return round($baseAmount * ($value / 100), 2);
        }

        return round($value, 2);
    }

    private function validateDestinationAccount(string $account, PaymentMethod $paymentMethod): void
    {
        if (mb_strlen($account) > 64) {
            return;
        }

        if ($paymentMethod->account_min_length !== null && mb_strlen($account) < $paymentMethod->account_min_length) {
            throw ValidationException::withMessages([
                'tcCuentaDestino' => 'La cuenta destino es mas corta que lo permitido por el metodo de pago.',
            ]);
        }

        if ($paymentMethod->account_max_length !== null && mb_strlen($account) > $paymentMethod->account_max_length) {
            throw ValidationException::withMessages([
                'tcCuentaDestino' => 'La cuenta destino es mas larga que lo permitido por el metodo de pago.',
            ]);
        }

        if ($paymentMethod->account_regex !== null && preg_match($paymentMethod->account_regex, $account) !== 1) {
            throw ValidationException::withMessages([
                'tcCuentaDestino' => 'La cuenta destino no cumple el formato configurado.',
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $providerPayload
     * @return array{attempted: bool, success: bool, status_code: int|null, response: array<string, mixed>|null}
     */
    private function dispatchPrepareStep(
        PaymentMethod $paymentMethod,
        TransferBlock $transferBlock,
        array $providerPayload,
        ?string $authorizationHeader
    ): array {
        if (! $paymentMethod->requires_prepare_step) {
            $transferBlock->forceFill([
                'provider_reference' => (string) $transferBlock->id,
            ])->save();

            return [
                'attempted' => false,
                'success' => true,
                'status_code' => null,
                'response' => null,
            ];
        }

        $idempotencyKey = sprintf(
            'payout:%s:%s:%s',
            $transferBlock->company_id,
            $transferBlock->id,
            now()->timestamp
        );

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        if ($authorizationHeader !== null) {
            $headers['Authorization'] = $authorizationHeader;
        }

        $url = rtrim($paymentMethod->base_url, '/').'/'.ltrim($paymentMethod->prepare_endpoint, '/');

        $transferBlock->forceFill([
            'provider_idempotency_key' => $idempotencyKey,
            'provider_request_payload' => $providerPayload,
            'provider_sent_at' => now(),
        ])->save();

        try {
            $response = Http::withHeaders($headers)
                ->timeout(10)
                ->post($url, $providerPayload)
                ->throw();

            $responseData = $response->json();

            $transferBlock->forceFill([
                'provider_status_code' => $response->status(),
                'provider_response_payload' => $responseData,
                'provider_reference' => (string) Arr::first(
                    Arr::get($responseData, 'values.taTransferenciaBloques', Arr::get($responseData, 'taTransferenciaBloques', [$transferBlock->id]))
                ),
                'provider_error' => null,
            ])->save();

            return [
                'attempted' => true,
                'success' => true,
                'status_code' => $response->status(),
                'response' => $responseData,
            ];
        } catch (RequestException|ConnectionException $exception) {
            $response = $exception instanceof RequestException ? $exception->response : null;
            $responseData = $response?->json();

            $transferBlock->forceFill([
                'status' => TransferBlock::STATUS_FAILED,
                'provider_status_code' => $response?->status(),
                'provider_response_payload' => $responseData,
                'provider_error' => $exception->getMessage(),
            ])->save();

            return [
                'attempted' => true,
                'success' => false,
                'status_code' => $response?->status() ?? 500,
                'response' => $responseData,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponse(
        Payout $payout,
        TransferBlock $transferBlock,
        bool $idempotent,
        array $providerResult,
        int $httpStatus
    ): array {
        $transferBlockId = $transferBlock->id;
        $transferStatus = $transferBlock->status;

        return [
            'data' => [
                'tnTransferenciaBloque' => $transferBlockId,
                'tnEstado' => $transferStatus,
                'tcEstadoDetalle' => $transferStatus === TransferBlock::STATUS_FAILED ? 'Fallido' : 'Preparado',
                'taRetiros' => [$payout->id],
                'idempotent' => $idempotent,
                'provider' => $providerResult,
            ],
            'meta' => [
                'http_status' => $httpStatus,
            ],
        ];
    }
}
