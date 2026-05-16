<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    protected $fillable = [
        'name',
        'base_url',
        'prepare_endpoint',
        'authorize_endpoint',
        'processor_id',
        'requires_prepare_step',
        'requires_authorize_step',
        'active',
        'fee_client_type',
        'fee_client_value',
        'fee_company_type',
        'fee_company_value',
        'fee_method_type',
        'fee_method_value',
        'account_regex',
        'account_min_length',
        'account_max_length',
    ];

    protected function casts(): array
    {
        return [
            'requires_prepare_step' => 'boolean',
            'requires_authorize_step' => 'boolean',
            'active' => 'boolean',
            'fee_client_value' => 'decimal:2',
            'fee_company_value' => 'decimal:2',
            'fee_method_value' => 'decimal:2',
        ];
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }
}
