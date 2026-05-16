<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransferBlock extends Model
{
    public const STATUS_PREPARED = 1;
    public const STATUS_PROCESSING = 2;
    public const STATUS_COMPLETED = 3;
    public const STATUS_FAILED = 4;

    protected $fillable = [
        'company_id',
        'payment_method_id',
        'financial_entity_id',
        'total_amount',
        'currency_id',
        'status',
        'provider_reference',
        'provider_idempotency_key',
        'provider_status_code',
        'provider_sent_at',
        'provider_request_payload',
        'provider_response_payload',
        'provider_error',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'provider_sent_at' => 'datetime',
            'provider_request_payload' => 'array',
            'provider_response_payload' => 'array',
        ];
    }

    public function details(): HasMany
    {
        return $this->hasMany(TransferBlockDetail::class);
    }
}
