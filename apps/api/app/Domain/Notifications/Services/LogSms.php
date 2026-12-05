<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Services;

use App\Domain\Notifications\Contracts\SmsGateway;
use Illuminate\Support\Facades\Log;

/** Dev default — "sends" by writing to the log channel. */
class LogSms implements SmsGateway
{
    public function send(string $to, string $body): void
    {
        Log::info('sms.send', ['to' => $to, 'len' => strlen($body)]);
    }
}
