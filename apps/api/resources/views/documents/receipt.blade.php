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
</style>
</head>
<body>
    <div class="brand">SKYGO AIRWAYS</div>
    <h1>Payment receipt</h1>
    <p class="muted">PNR {{ $booking->pnr }}</p>

    <table>
        <tr><th>Reference</th><th>Method</th><th>Status</th><th>Amount</th><th>Paid at</th></tr>
        @foreach($booking->payments as $p)
        <tr>
            <td>{{ $p->reference }}</td>
            <td>{{ $p->method }} ({{ $p->provider }})</td>
            <td>{{ strtoupper($p->status->value) }}</td>
            <td>{{ number_format($p->amount_minor / 100, 2) }} {{ $p->currency_code }}</td>
            <td>{{ $p->paid_at?->format('d M Y H:i') }} UTC</td>
        </tr>
        @endforeach
    </table>

    <p class="total">Total: {{ number_format($booking->total_minor / 100, 2) }} {{ $booking->currency_code }}</p>
    <p class="muted">Billed to {{ $booking->contact_email }}</p>
</body>
</html>
