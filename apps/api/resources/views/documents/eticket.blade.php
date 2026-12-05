<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; color: #1a2b4a; font-size: 12px; }
    h1 { font-size: 20px; margin: 0 0 4px; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin: 12px 0; }
    th { text-align: left; font-size: 10px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 6px 4px; }
    td { padding: 7px 4px; border-bottom: 1px solid #e5e7eb; }
    .brand { font-size: 26px; font-weight: 700; color: #14264e; letter-spacing: 2px; }
    .ticket { border: 2px solid #14264e; border-radius: 8px; padding: 14px; margin: 14px 0; }
</style>
</head>
<body>
    <div class="brand">SKYGO AIRWAYS</div>
    <h1>Electronic ticket</h1>
    <p class="muted">PNR {{ $booking->pnr }} · Issued {{ now('UTC')->format('d M Y H:i') }} UTC</p>

    @foreach($booking->tickets as $t)
    <div class="ticket">
        <strong>{{ $t->passenger->first_name ?? '' }} {{ $t->passenger->last_name ?? '' }}</strong>
        <br>Ticket number: <strong>{{ $t->ticket_number }}</strong>
        <table>
            <tr><th>Coupon</th><th>Flight</th><th>Route</th><th>Status</th></tr>
            @foreach($t->coupons as $c)
            @php $seg = $booking->segments->firstWhere('id', $c->booking_segment_id); @endphp
            <tr>
                <td>{{ $c->coupon_no }}</td>
                <td>{{ $seg?->flight->flight_number }}</td>
                <td>{{ $seg?->flight->route->origin->iata_code ?? '' }} → {{ $seg?->flight->route->destination->iata_code ?? '' }}</td>
                <td>{{ strtoupper($c->status->value) }}</td>
            </tr>
            @endforeach
        </table>
    </div>
    @endforeach

    <p class="muted">This document is an internal SkyGo e-ticket reference. Present with your PNR and ID at check-in.</p>
</body>
</html>
