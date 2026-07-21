<?php

namespace App\Models;

use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'method',
        'status',
        'amount',
        'currency',
        'original_amount',
        'original_currency',
        'exchange_rate',
        'exchange_rate_source',
        'exchange_rate_fetched_at',
        'provider_reference',
        'bank_transfer_slip_path',
        'bank_transfer_slip_original_name',
        'bank_transfer_slip_mime_type',
        'bank_transfer_slip_uploaded_at',
        'cod_collected_amount',
        'cod_remitted_amount',
        'cod_remittance_reference',
        'cod_settlement_note',
        'cod_settled_by',
        'cod_settled_at',
        'verified_by',
        'verified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'exchange_rate_fetched_at' => 'datetime',
            'bank_transfer_slip_uploaded_at' => 'datetime',
            'cod_settled_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function codSettledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cod_settled_by');
    }

    public function fulfillmentStatusHistories(): HasMany
    {
        return $this->hasMany(FulfillmentStatusHistory::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class);
    }
}
