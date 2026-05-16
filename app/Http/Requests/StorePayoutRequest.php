<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tnEmpresa' => ['required', 'integer', 'min:1'],
            'tcTransaccionExterna' => ['required', 'string', 'max:100'],
            'tnTipoDocumento' => ['required', 'integer', 'min:1'],
            'tcNumeroDocumento' => ['required', 'string', 'max:50'],
            'tcNombreCompleto' => ['required', 'string', 'max:150'],
            'tcApellidosBeneficiario' => ['nullable', 'string', 'max:150'],
            'tnMonto' => ['required', 'numeric', 'gt:0'],
            'tnPais' => ['required', 'integer', 'min:1'],
            'tnMoneda' => ['required', 'integer', 'min:1'],
            'tcEmail' => ['nullable', 'email', 'max:150'],
            'tnTelefono' => ['nullable', 'string', 'max:30'],
            'tcURLNotificacion' => ['nullable', 'url', 'max:255'],
            'tnEntidadFinanciera' => ['required', 'integer', 'min:1'],
            'tnMetodoPago' => ['required', 'integer', 'exists:payment_methods,id'],
            'tnTipoCuentaBancaria' => ['required', 'integer', 'min:1'],
            'tcCuentaDestino' => ['required', 'string', 'max:255'],
            'tcSucursalEntidadFinanciera' => ['nullable', 'string', 'max:100'],
            'tcDireccion' => ['nullable', 'string', 'max:255'],
            'tcComentario' => ['nullable', 'string', 'max:255'],
        ];
    }
}
