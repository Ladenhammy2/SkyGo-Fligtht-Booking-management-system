<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; color: #1a2b4a; font-size: 12px; }
    h1 { font-size: 22px; margin: 0 0 4px; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin: 14px 0; }
    th { text-align: left; font-size: 10px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 6px 4px; }
    td { padding: 8px 4px; border-bottom: 1px solid #e5e7eb; }
    .brand { font-size: 26px; font-weight: 700; color: #14264e; letter-spacing: 2px; }
    .pnr { font-size: 18px; font-weight: 700; letter-spacing: 1px; }
    .box { border: 1px solid #d1d5db; border-radius: 6px; padding: 12px; margin: 12px 0; }
</style>
</head>
<body>
    <div class="brand">SKYGO AIRWAYS</div>
    <h1>Passenger itinerary</h1>
    <p class="muted">Booking reference (PNR)</p>
    <p class="pnr">{{ $booking->pnr }}</p>

    @foreach($booking->segments as $seg)
    <div class="box">
        <strong>{{ $seg->flight->route->origin->iata_code ?? '' }} → {{ $seg->flight->route->destination->iata_code ?? '' }}</strong>
        <span class="muted"> · Flight {{ $seg->flight->flight_number ?? '' }} · {{ $seg->flight->flight_date?->format('D d M Y') }} · Class {{ $seg->bookingClass->name ?? '' }}</span>
        <br>Departs {{ $seg->flight->dep_time ?? '' }} — Arrives {{ $seg->flight->arr_time ?? '' }}
    </div>
    @endforeach

    <h2>Passengers</h2>
    <table>
        <tr><th>Name</th><th>Type</th><th>Ticket</th></tr>
        @foreach($booking->passengers as $p)
        <tr>
            <td>{{ $p->first_name }} {{ $p->last_name }}</td>
            <td>{{ $p->type }}</td>
            <td>{{ $booking->tickets->firstWhere('booking_passenger_id', $p->id)?->ticket_number ?? '—' }}</td>
        </tr>
        @endforeach
    </table>

    <p class="muted">Contact: {{ $booking->contact_email }} {{ $booking->contact_phone }}</p>
    <p class="muted">Total: {{ number_format($booking->total_minor / 100, 2) }} {{ $booking->currency_code }}</p>
</body>
</html>
