<?php

declare(strict_types=1);

namespace App\Domain\Payments\DTO;

/** Authoritative settlement state returned by a provider status-query. */
final readonly class ProviderStatus
{
    private function __construct(
        public string $state,          // succeeded|pending|failed
        public ?string $reason = null,
    ) {}

    public static function succeeded(): self
    {
        return new self('succeeded');
    }

    public static function pending(): self
    {
        return new self('pending');
    }

    public static function failed(?string $reason = null): self
    {
        return new self('failed', $reason);
    }
}
