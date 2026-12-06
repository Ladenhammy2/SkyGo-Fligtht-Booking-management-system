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
    .total { font-size: 16px; font-weight: 700; }
    .voided td { color: #9ca3af; text-decoration: line-through; }
</style>
</head>
<body>
    <div class="brand">SKYGO AIRWAYS</div>
    <h1>Electronic miscellaneous documents</h1>
    <p class="muted">PNR {{ $booking->pnr }} &mdash; ancillary services</p>

    <table>
        <tr><th>EMD</th><th>Service</th><th>Passenger</th><th>Flight</th><th>Qty</th><th>Amount</th><th>Status</th></tr>
        @foreach($booking->ancillaries->where('emd_number', '!=', null) as $line)
        <tr class="{{ $line->status->value !== 'issued' ? 'voided' : '' }}">
            <td>{{ $line->emd_number }}</td>
            <td>{{ $line->ancillary?->name ?? '—' }} <span class="muted">{{ $line->ancillary?->category?->value }}</span></td>
            <td>{{ $line->passenger ? trim($line->passenger->first_name.' '.$line->passenger->last_name) : 'All passengers' }}</td>
            <td>{{ $line->segment?->flight?->flight_number ?? '—' }}</td>
            <td>{{ $line->qty }}</td>
            <td>{{ number_format($line->total_minor / 100, 2) }} {{ $booking->currency_code }}</td>
            <td>{{ strtoupper($line->status->value) }}</td>
        </tr>
        @endforeach
    </table>

    <p class="muted">Voided or refunded EMDs carry no value at check-in. Refunds follow the product's rules and are processed to the original form of payment unless issued as a voucher.</p>
</body>
</html>
