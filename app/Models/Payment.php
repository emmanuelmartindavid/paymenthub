<?php

namespace App\Models;

use App\Domain\Payments\PaymentStatus;
use Illuminate\Database\Eloquent\Model;

final class Payment extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'merchant', 'idempotency_key', 'fingerprint', 'amount_minor',
        'currency', 'reference', 'status', 'version',
    ];

    protected $hidden = ['fingerprint', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'version' => 'integer',
            'status' => PaymentStatus::class,
        ];
    }
}
