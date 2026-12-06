<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; color: #1a2b4a; font-size: 11px; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    .muted { color: #6b7280; }
    .brand { font-size: 22px; font-weight: 700; color: #14264e; letter-spacing: 2px; }
    table { width: 100%; border-collapse: collapse; margin: 10px 0; }
    th { text-align: left; font-size: 9px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 5px 3px; }
    td { padding: 5px 3px; border-bottom: 1px solid #e5e7eb; }
    .summary { border: 1px solid #d1d5db; border-radius: 6px; padding: 8px 12px; margin: 10px 0; font-size: 11px; }
    .summary span { margin-right: 18px; }
    .ok { color: #047857; } .warn { color: #b45309; } .bad { color: #b91c1c; }
</style>
</head>
<body>
    <div class="brand">SKYGO AIRWAYS</div>
    <h1>Passenger manifest — {{ $flight->flight_number }}</h1>
    <p class="muted">
        {{ $flight->route->origin->iata_code ?? '' }} → {{ $flight->route->destination->iata_code ?? '' }}
        · Dep {{ $flight->dep_at_utc?->format('d M Y H:i') }} UTC
        · Generated {{ now('UTC')->format('d M Y H:i') }} UTC
    </p>

    <div class="summary">
        <span><strong>{{ $recon['booked'] }}</strong> booked</span>
        <span class="ok"><strong>{{ $recon['checked_in'] }}</strong> checked-in</span>
        <span class="ok"><strong>{{ $recon['boarded'] }}</strong> boarded</span>
        <span class="warn"><strong>{{ $recon['to_process'] }}</strong> to process</span>
        <span class="warn"><strong>{{ $recon['docs_incomplete'] }}</strong> docs incomplete</span>
        <span class="bad"><strong>{{ $recon['no_show'] }}</strong> no-show</span>
        <span class="bad"><strong>{{ $recon['offloaded'] }}</strong> offloaded</span>
    </div>

    <table>
        <tr><th>PNR</th><th>Name</th><th>Type</th><th>Cls</th><th>Seat</th><th>Status</th><th>Bags</th><th>Ticket</th><th>Pass</th><th>Brt</th></tr>
        @foreach($rows as $r)
        <tr>
            <td>{{ $r['pnr'] }}</td>
            <td>{{ $r['name'] }}</td>
            <td>{{ $r['type'] }}</td>
            <td>{{ $r['cabin'] }}</td>
            <td>{{ $r['seat'] ?? '—' }}</td>
            <td>{{ strtoupper(str_replace('_', ' ', $r['status'])) }}</td>
            <td>{{ $r['bags'] ?: '' }}</td>
            <td>{{ $r['ticket_no'] ?? '' }}</td>
            <td>{{ $r['pass_no'] ?? '' }}</td>
            <td>{{ $r['boarded_at'] ?? '' }}</td>
        </tr>
        @endforeach
    </table>

    <p class="muted">Boarded vs checked-in reconciliation shown above; differences are no-show/offloaded passengers.</p>
</body>
</html>
