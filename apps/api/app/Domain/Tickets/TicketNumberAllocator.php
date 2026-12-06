<?php

declare(strict_types=1);

namespace App\Domain\Tickets;

use Illuminate\Support\Facades\DB;

/**
 * Ticket number allocation: per-company atomic counter via
 * `last_insert_id` upsert — no gaps under concurrency, no locks held.
 * Internal reference format (real IATA 13-digit numbers deferred to
 * the ticketing arrangement, per PLAN §9).
 */
class TicketNumberAllocator
{
    public function next(int $companyId): string
    {
        return $this->allocate($companyId, 'SKG');
    }

    /** EMD document numbers share the sequence — globally unique across kinds. */
    public function nextEmd(int $companyId): string
    {
        return $this->allocate($companyId, 'EMD');
    }

    private function allocate(int $companyId, string $prefix): string
    {
        // Atomic upsert: first row seeds next_value=2 and yields 1.
        DB::statement(
            'INSERT INTO ticket_sequences (company_id, next_value, created_at, updated_at)
             VALUES (?, LAST_INSERT_ID(2), UTC_TIMESTAMP(), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE next_value = LAST_INSERT_ID(next_value + 1), updated_at = UTC_TIMESTAMP()',
            [$companyId],
        );

        $seq = (int) DB::scalar('SELECT LAST_INSERT_ID()') - 1;

        return sprintf('%s-%s-%010d', $prefix, $companyId, $seq);
    }
}
