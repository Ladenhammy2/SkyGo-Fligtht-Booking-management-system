<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Contracts;

interface SmsGateway
{
    /** @throws \RuntimeException on send failure */
    public function send(string $to, string $body): void;
}
