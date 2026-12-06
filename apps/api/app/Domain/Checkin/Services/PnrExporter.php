<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Services;

use App\Models\Flight;

/**
 * Post-departure PNL/ADL export hook — the interface only; a real feeder
 * (type-B messaging, API push) binds its own implementation.
 */
interface PnrExporter
{
    /** @param  array<string, int>  $recon  closure reconciliation counts */
    public function export(Flight $flight, array $recon): void;
}
