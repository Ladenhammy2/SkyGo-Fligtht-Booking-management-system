<?php

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * Money = integer minor units + ISO 4217 currency. No floats, ever.
 * Display is the frontend's job (MoneyText); this stays pure.
 */
final readonly class Money
{
    private function __construct(
        public int $minor,
        public string $currency,
    ) {
        if (strlen($currency) !== 3) {
            throw new InvalidArgumentException("Invalid ISO currency: {$currency}");
        }
    }

    public static function of(int $minor, string $currency): self
    {
        return new self($minor, strtoupper($currency));
    }

    public static function zero(string $currency): self
    {
        return new self(0, strtoupper($currency));
    }

    public function add(Money $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function subtract(Money $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency);
    }

    /** Multiply by an integer quantity (passengers, seats, segments…). */
    public function times(int $quantity): self
    {
        return new self($this->minor * $quantity, $this->currency);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isPositive(): bool
    {
        return $this->minor > 0;
    }

    public function equals(Money $other): bool
    {
        return $this->minor === $other->minor && $this->currency === $other->currency;
    }

    /** @return array{minor: int, currency: string} */
    public function toArray(): array
    {
        return ['minor' => $this->minor, 'currency' => $this->currency];
    }

    private function assertSameCurrency(Money $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Currency mismatch: {$this->currency} vs {$other->currency}",
            );
        }
    }
}
