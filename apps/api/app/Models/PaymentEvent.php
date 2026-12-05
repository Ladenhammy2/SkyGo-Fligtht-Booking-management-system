<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Payments\Enums\PaymentEventStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'provider', 'event_id', 'payment_reference', 'event_type', 'signature_ok',
    'payload', 'status', 'process_error', 'received_at', 'processed_at',
])]
class PaymentEvent extends Model
{
    protected function casts(): array
    {
        return [
            'status' => PaymentEventStatus::class,
            'signature_ok' => 'boolean',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
