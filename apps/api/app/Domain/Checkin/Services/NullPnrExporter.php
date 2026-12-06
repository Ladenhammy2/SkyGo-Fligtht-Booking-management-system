<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Services;

use App\Models\Flight;
use Illuminate\Support\Facades\Log;

final class NullPnrExporter implements PnrExporter
{
    public function export(Flight $flight, array $recon): void
    {
        Log::info('PNL export skipped (no feeder bound)', [
            'flight' => $flight->flight_number,
            'recon' => $recon,
        ]);
    }
}
