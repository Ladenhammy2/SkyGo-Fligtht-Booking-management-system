<?php

declare(strict_types=1);

namespace App\Domain\Booking\Services;

use App\Models\Booking;
use Illuminate\Database\QueryException;
use RuntimeException;

/**
 * PNR allocation: 6 chars, crypto-random, unambiguous alphabet
 * (no I/L/O/0/1), unique per company, retry on collision.
 */
class PnrAllocator
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const LENGTH = 6;

    public const MAX_ATTEMPTS = 10;

    public function allocate(int $companyId): string
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $pnr = $this->draw();
            $exists = Booking::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('pnr', $pnr)
                ->exists();
            if (! $exists) {
                return $pnr;
            }
        }

        throw new RuntimeException('PNR allocation exhausted retries.');
    }

    /**
     * Insert path: the unique(company_id,pnr) index decides under
     * concurrency — callers catch 1062 and redraw via allocate().
     */
    public function draw(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $out = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return $out;
    }

    /** True when the QueryException is a PNR unique violation */
    public static function isPnrCollision(QueryException $e): bool
    {
        return str_contains($e->getMessage(), '1062')
            && str_contains($e->getMessage(), 'bookings_pnr_unique');
    }
}
