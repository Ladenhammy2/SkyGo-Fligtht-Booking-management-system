<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Services;

use App\Domain\Booking\Enums\BookingStatus;
use App\Models\BookingSegment;
use App\Models\Flight;
use App\Models\PaxCheckin;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/**
 * Flight manifest + closure reconciliation source. Rows mirror the desk:
 * every pax on confirmed segments, checked state joined in.
 */
final class ManifestService
{
    /** @return Collection<int, array<string, mixed>> */
    public function rows(Flight $flight): Collection
    {
        $segments = BookingSegment::query()
            ->where('flight_id', $flight->id)
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Confirmed->value))
            ->with(['booking.passengers' => fn ($q) => $q->orderBy('seq'), 'booking.tickets.coupons', 'bookingClass'])
            ->get();

        $checkins = PaxCheckin::query()
            ->whereIn('booking_segment_id', $segments->pluck('id'))
            ->with(['pass', 'seat'])
            ->get()
            ->keyBy(fn (PaxCheckin $pc) => $pc->booking_segment_id.'-'.$pc->booking_passenger_id);

        $rows = collect();
        foreach ($segments as $segment) {
            $booking = $segment->booking;
            if ($booking === null) {
                continue;
            }
            foreach ($booking->passengers as $pax) {
                /** @var PaxCheckin|null $pc */
                $pc = $checkins->get($segment->id.'-'.$pax->id);
                $ticket = $booking->tickets->firstWhere('booking_passenger_id', $pax->id);

                $rows->push([
                    'pnr' => $booking->pnr,
                    'name' => strtoupper($pax->last_name.'/'.$pax->first_name),
                    'type' => $pax->type->value,
                    'cabin' => $segment->bookingClass?->cabin?->value,
                    'seat' => $pc?->seat?->seatNumber(),
                    'status' => $pc === null ? 'to_process' : $pc->status->value,
                    'bags' => $pc === null ? 0 : $pc->baggage_count,
                    'ticket_no' => $ticket?->ticket_number,
                    'pass_no' => $pc?->pass?->pass_no,
                    'boarded_at' => $pc?->boarded_at?->format('H:i'),
                ]);
            }
        }

        return $rows->sortBy([['seat', 'asc'], ['name', 'asc']])->values();
    }

    /** @param  array<string, int>  $recon */
    public function pdf(Flight $flight, array $recon): string
    {
        $flight->loadMissing('route.origin', 'route.destination');

        return Pdf::loadView('documents.manifest', [
            'flight' => $flight,
            'rows' => $this->rows($flight),
            'recon' => $recon,
        ])->setPaper('a4', 'landscape')->output();
    }

    public function csv(Flight $flight): string
    {
        $out = fopen('php://temp', 'r+');
        abort_if($out === false, 500, 'Could not open CSV buffer.');
        fputcsv($out, ['PNR', 'Name', 'Type', 'Cabin', 'Seat', 'Status', 'Bags', 'Ticket', 'Pass', 'Boarded']);

        foreach ($this->rows($flight) as $r) {
            fputcsv($out, [
                $r['pnr'], $r['name'], $r['type'], $r['cabin'], $r['seat'], $r['status'],
                $r['bags'], $r['ticket_no'], $r['pass_no'], $r['boarded_at'],
            ]);
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv === false ? '' : $csv;
    }
}
