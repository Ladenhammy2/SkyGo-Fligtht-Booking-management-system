<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Exceptions;

use RuntimeException;

/**
 * Thrown inside the late-payment fulfilment transaction when the atomic
 * status claim finds the hold already resolved by a racing fulfiller.
 * Rolls back cleanly — the caller re-reads the final status.
 */
final class ConcurrentFulfilmentWon extends RuntimeException {}
