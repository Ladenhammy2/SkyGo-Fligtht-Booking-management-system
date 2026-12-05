<?php

declare(strict_types=1);

namespace App\Domain\Payments\DTO;

use App\Domain\Payments\Enums\PaymentRecordStatus;

final readonly class InitiationResult
{
    public function __construct(
        public PaymentRecordStatus $status,
        public ?string $redirectUrl = null,
        public ?string $instructions = null,
        public ?string $providerRef = null,
    ) {}
}
