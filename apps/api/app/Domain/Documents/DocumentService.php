<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Jobs\GenerateDocumentsJob;
use App\Models\Booking;
use App\Models\Document;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Async PDF generation — itinerary / e-ticket / receipt per booking.
 * Idempotent: a `documents` row per (booking, kind) is upserted and the
 * file overwritten; re-running after a crash converges.
 */
class DocumentService
{
    public const KINDS = ['itinerary', 'eticket', 'receipt', 'emd'];

    public function generateAsync(Booking $booking): void
    {
        GenerateDocumentsJob::dispatch($booking->id);
    }

    public function generate(Booking $booking): void
    {
        $booking->loadMissing([
            'segments.flight.route.origin', 'segments.flight.route.destination',
            'segments.bookingClass', 'passengers', 'tickets.coupons', 'payments',
            'ancillaries.ancillary', 'ancillaries.passenger', 'ancillaries.segment',
        ]);

        foreach (self::KINDS as $kind) {
            // receipts only exist once money moved
            if ($kind === 'receipt' && $booking->payments->isEmpty()) {
                continue;
            }
            // EMDs only exist once an ancillary issued (or was refunded/voided)
            if ($kind === 'emd' && $booking->ancillaries->where('emd_number', '!=', null)->isEmpty()) {
                continue;
            }

            $pdf = Pdf::loadView('documents.'.$kind, ['booking' => $booking])->setPaper('a4');
            $path = "documents/{$booking->pnr}/{$kind}.pdf";
            Storage::disk('local')->put($path, $pdf->output());

            Document::query()->withoutGlobalScopes()->updateOrCreate(
                ['booking_id' => $booking->id, 'kind' => $kind],
                [
                    'company_id' => $booking->company_id,
                    'disk' => 'local',
                    'path' => $path,
                    'bytes' => Storage::disk('local')->size($path),
                    'generated_at' => now('UTC'),
                ],
            );
        }
    }

    /** token-gated download path — caller authorizes before this */
    public function stream(Document $doc): StreamedResponse
    {
        abort_unless(Storage::disk($doc->disk)->exists($doc->path), 404, 'Document not generated yet.');

        return Storage::disk($doc->disk)->download($doc->path, $doc->kind.'.pdf');
    }
}
