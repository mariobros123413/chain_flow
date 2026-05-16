<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payout extends Model
{
    public const STATUS_PREPARED = 1;
    public const STATUS_PROCESSING = 2;
    public const STATUS_COMPLETED = 3;
    public const STATUS_FAILED = 4;

    protected $fillable = [
        'company_id',
        'payment_method_id',
        'processor_id',
        'external_transaction',
        'document_type',
        'document_number',
        'beneficiary_name',
        'beneficiary_last_name',
        'amount',
        'amount_client',
        'amount_company',
        'amount_method',
        'country_id',
        'currency_id',
        'email',
        'phone',
        'notification_url',
        'financial_entity_id',
        'bank_account_type_id',
        'destination_account',
        'financial_entity_branch',
        'address',
        'comment',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'amount_client' => 'decimal:2',
            'amount_company' => 'decimal:2',
            'amount_method' => 'decimal:2',
        ];
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function transferBlockDetail(): HasOne
    {
        return $this->hasOne(TransferBlockDetail::class);
    }
}
