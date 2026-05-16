<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferBlockDetail extends Model
{
    public const RESULT_PENDING = 3;

    protected $fillable = [
        'transfer_block_id',
        'payout_id',
        'serial',
        'company_id',
        'amount',
        'financial_entity_id',
        'destination_account',
        'transfer_result',
        'result_note',
        'email',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function transferBlock(): BelongsTo
    {
        return $this->belongsTo(TransferBlock::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }
}
