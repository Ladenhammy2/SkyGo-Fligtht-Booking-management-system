<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; color: #1a2b4a; font-size: 12px; }
    .card { border: 2px solid #14264e; border-radius: 10px; padding: 16px 18px; width: 560px; }
    .brand { font-size: 20px; font-weight: 700; color: #14264e; letter-spacing: 2px; }
    .muted { color: #6b7280; font-size: 10px; }
    .route { font-size: 26px; font-weight: 700; margin: 10px 0 2px; }
    table.fields { width: 100%; border-collapse: collapse; margin-top: 10px; }
    table.fields td { padding: 4px 6px 4px 0; vertical-align: top; }
    .lbl { font-size: 9px; text-transform: uppercase; color: #6b7280; }
    .val { font-size: 15px; font-weight: 600; }
    .qr { text-align: center; margin-top: 6px; }
    .strip { border-top: 1px dashed #9ca3af; margin-top: 12px; padding-top: 8px; font-size: 9px; letter-spacing: 1px; }
</style>
</head>
<body>
<div class="card">
    <table style="width:100%"><tr>
        <td>
            <div class="brand">SKYGO AIRWAYS</div>
            <div class="muted">Boarding pass · {{ $pass->pass_no }}</div>
            <div class="route">{{ $flight->route->origin->iata_code ?? '' }} → {{ $flight->route->destination->iata_code ?? '' }}</div>
            <div class="muted">{{ $flight->route->origin->name ?? '' }} to {{ $flight->route->destination->name ?? '' }}</div>
        </td>
        <td style="text-align:right; vertical-align:top">
            <div class="qr">{!! $qr !!}</div>
            <div class="muted">Scan at gate</div>
        </td>
    </tr></table>

    <table class="fields">
        <tr>
            <td><div class="lbl">Passenger</div><div class="val">{{ strtoupper($pax->last_name.'/'.$pax->first_name) }}</div></td>
            <td><div class="lbl">Flight</div><div class="val">{{ $flight->flight_number }}</div></td>
            <td><div class="lbl">Date</div><div class="val">{{ $flight->dep_at_utc?->format('d M Y') }}</div></td>
        </tr>
        <tr>
            <td><div class="lbl">Departs (UTC)</div><div class="val">{{ $flight->dep_at_utc?->format('H:i') }}</div></td>
            <td><div class="lbl">Seat</div><div class="val">{{ $seat ?? 'INF' }}</div></td>
            <td><div class="lbl">Class</div><div class="val">{{ $cabin }}</div></td>
        </tr>
        <tr>
            <td><div class="lbl">PNR</div><div class="val">{{ $booking->pnr }}</div></td>
            <td><div class="lbl">Seq</div><div class="val">{{ $seq }}</div></td>
            <td><div class="lbl">Gate</div><div class="val">{{ $flight->gate ?? '—' }}</div></td>
        </tr>
    </table>

    <div class="strip">{{ $pass->bcbp }}</div>
    <p class="muted">Present this pass and a valid ID at the gate. Boarding closes {{ $flight->dep_at_utc?->subMinutes(30)->format('H:i') }} UTC.</p>
</div>
</body>
</html>
