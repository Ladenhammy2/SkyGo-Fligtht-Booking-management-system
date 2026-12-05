<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Notifications\Enums\OutboxStatus;
use App\Support\Tenancy\TracksCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Outbox row — durable send intent, claimed then delivered. */
#[Fillable([
    'company_id', 'booking_id', 'channel', 'recipient', 'template_key',
    'subject', 'body', 'payload', 'status', 'attempts', 'claimed_by',
    'last_error', 'sent_at',
])]
class NotificationLog extends Model
{
    use TracksCompany;

    protected $table = 'notifications';

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    protected function casts(): array
    {
        return [
            'status' => OutboxStatus::class,
            'payload' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
