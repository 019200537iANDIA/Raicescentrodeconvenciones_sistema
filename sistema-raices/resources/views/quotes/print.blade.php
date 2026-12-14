<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cotización {{ $quote->quote_number }} · Raíces</title>
    <style>
        :root { color-scheme: light; --gold: #b8860b; --ink: #222; --muted: #666; --line: #ddd; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f1ed; color: var(--ink); font: 14px Arial, sans-serif; }
        .toolbar { max-width: 850px; margin: 18px auto 0; display: flex; justify-content: flex-end; gap: 10px; }
        .toolbar a, .toolbar button { border: 0; border-radius: 6px; padding: 10px 16px; background: var(--gold); color: #fff; cursor: pointer; font-size: 14px; text-decoration: none; }
        .page { max-width: 850px; min-height: 1050px; margin: 16px auto; padding: 42px 48px; background: #fff; box-shadow: 0 2px 14px #0002; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid var(--gold); padding-bottom: 18px; }
        .brand { font: 700 20px Georgia, serif; letter-spacing: 1px; }
        .brand small { display: block; margin-top: 4px; color: var(--gold); font-size: 12px; }
        .document-title { color: var(--gold); font: 700 25px Georgia, serif; letter-spacing: 3px; text-align: right; }
        .document-number { margin-top: 8px; color: var(--muted); font-size: 12px; text-align: right; }
        .details { display: grid; grid-template-columns: 1fr 1fr; gap: 0; margin: 22px 0; border: 1px solid var(--line); border-radius: 7px; overflow: hidden; }
        .detail { padding: 10px 12px; border-bottom: 1px solid var(--line); }
        .detail:nth-child(odd) { border-right: 1px solid var(--line); }
        .detail:nth-last-child(-n+2) { border-bottom: 0; }
        .label { display: block; margin-bottom: 5px; color: var(--muted); font-size: 9px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
        .value { font-size: 13px; font-weight: 600; }
        .package { display: inline-block; border: 1px solid var(--ink); border-radius: 20px; margin: 0 0 20px; padding: 5px 12px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        h2 { margin: 24px 0 10px; font: 700 16px Georgia, serif; }
        .category { margin-top: 18px; color: var(--gold); font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 9px 8px; background: #222; color: white; font-size: 10px; text-align: left; }
        td { padding: 9px 8px; border-bottom: 1px solid #e7e5e1; font-size: 11px; }
        tbody tr:nth-child(even) { background: #f8f7f5; }
        .num { text-align: right; white-space: nowrap; }
        .totals { width: 340px; max-width: 100%; margin: 24px 0 0 auto; border: 1px solid var(--gold); border-radius: 8px; padding: 14px 16px; }
        .total-row { display: flex; justify-content: space-between; gap: 20px; margin: 6px 0; }
        .grand-total { border-top: 1px solid var(--gold); margin-top: 10px; padding-top: 12px; font-size: 18px; font-weight: 700; }
        .price-person { color: var(--muted); font-size: 12px; }
        .conditions { margin-top: 18px; padding: 14px; background: #f8f7f5; color: #555; font-size: 11px; line-height: 1.6; }
        footer { margin-top: 42px; border-top: 1px solid var(--line); padding-top: 12px; color: var(--muted); font-size: 10px; text-align: center; }
        @media print {
            @page { size: A4; margin: 12mm; }
            body { background: #fff; }
            .toolbar { display: none; }
            .page { width: auto; max-width: none; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            thead { display: table-header-group; }
            tr, .details, .totals { break-inside: avoid; }
        }
    </style>
</head>
<body>
<nav class="toolbar" aria-label="Acciones de impresión">
    <a href="{{ url()->previous() }}">Volver</a>
    <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
</nav>
<main class="page">
    <header>
        <div class="brand">CENTRO DE CONVENCIONES<small>“RAÍCES” · CUSCO</small></div>
        <div>
            <div class="document-title">COTIZACIÓN</div>
            <div class="document-number">{{ $quote->quote_number }} · Versión {{ $version->version_number }}</div>
        </div>
    </header>

    <section class="details" aria-label="Datos del evento">
        <div class="detail"><span class="label">Cliente</span><span class="value">{{ $quote->client?->full_name ?? $quote->inquiry?->client?->full_name ?? '—' }}</span></div>
        <div class="detail"><span class="label">Tipo de evento</span><span class="value">{{ $eventTypeName ?? '—' }}</span></div>
        <div class="detail"><span class="label">Personas</span><span class="value">{{ $attendeeDescription }}</span></div>
        <div class="detail"><span class="label">Fecha del evento</span><span class="value">{{ $eventDate?->format('d/m/Y') ?? '—' }}</span></div>
        @if ($version->venue_configuration_name_snapshot || $quote->venueConfiguration)
            <div class="detail"><span class="label">Configuración del local</span><span class="value">{{ $version->venue_configuration_name_snapshot ?? $quote->venueConfiguration?->name }}</span></div>
            <div class="detail"><span class="label">Emitida</span><span class="value">{{ $version->sent_at?->format('d/m/Y') ?? '—' }}</span></div>
        @else
            <div class="detail"><span class="label">Emitida</span><span class="value">{{ $version->sent_at?->format('d/m/Y') ?? '—' }}</span></div>
        @endif
        <div class="detail"><span class="label">Válida hasta</span><span class="value">{{ $version->valid_until?->format('d/m/Y') ?? '—' }}</span></div>
        <div class="detail"><span class="label">Vigencia de la cotización</span><span class="value">15 días calendario desde su emisión</span></div>
    </section>

    @if ($version->package)
        <div class="package">Paquete {{ ucfirst($version->package->name) }}</div>
    @endif

    <h2>Detalle de servicios</h2>
    @foreach ($linesByCategory as $category => $lines)
        <div class="category">{{ $category }}</div>
        <table>
            <thead>
            <tr>
                <th>Concepto</th>
                <th class="num">Cantidad</th>
                @if ($audience === 'internal')
                    <th class="num">Precio unitario</th>
                    <th class="num">Total</th>
                @endif
            </tr>
            </thead>
            <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line->description_snapshot }}</td>
                    <td class="num">{{ $audience === 'internal' ? rtrim(rtrim(number_format((float) $line->quantity, 2, '.', ''), '0'), '.') : ($line->display_quantity_to_customer ? rtrim(rtrim(number_format((float) $line->quantity, 2, '.', ''), '0'), '.') : 'Incluido') }}</td>
                    @if ($audience === 'internal')
                        <td class="num">{{ $version->currency_code }} {{ number_format((float) $line->internal_unit_price, 2) }}</td>
                        <td class="num">{{ $version->currency_code }} {{ number_format((float) $line->line_total, 2) }}</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    @endforeach

    <section class="totals" aria-label="Totales de la cotización">
        @if ($audience === 'internal')
            <div class="total-row"><span>Subtotal</span><strong>{{ $version->currency_code }} {{ number_format((float) $version->subtotal, 2) }}</strong></div>
            @php($lineDiscounts = $version->lines->sum('line_discount'))
            @if ($lineDiscounts > 0)
                <div class="total-row"><span>Descuentos en conceptos</span><strong>- {{ $version->currency_code }} {{ number_format((float) $lineDiscounts, 2) }}</strong></div>
            @endif
            @foreach ($version->adjustments as $adjustment)
                <div class="total-row">
                    <span>{{ ucfirst($adjustment->adjustment_type) }}: {{ $adjustment->reason }}<br><small>Autorizó: {{ $adjustment->authorizedBy?->name ?? 'Usuario del sistema' }}</small></span>
                    <strong>{{ ($adjustment->adjustment_type === 'descuento' || $adjustment->amount < 0) ? '- ' : '+ ' }}{{ $version->currency_code }} {{ number_format(abs((float) $adjustment->amount), 2) }}</strong>
                </div>
            @endforeach
        @endif
        <div class="total-row grand-total"><span>Total</span><strong>{{ $version->currency_code }} {{ number_format((float) $version->total, 2) }}</strong></div>
        @if ($version->price_per_adult !== null)
            <div class="total-row price-person"><span>{{ $usesAdultChildDistribution ? 'Precio por adulto' : 'Precio por persona' }}</span><span>{{ $version->currency_code }} {{ number_format((float) $version->price_per_adult, 2) }}</span></div>
        @endif
        @if ($usesAdultChildDistribution && $version->price_per_child !== null)
            <div class="total-row price-person"><span>Precio por niño</span><span>{{ $version->currency_code }} {{ number_format((float) $version->price_per_child, 2) }}</span></div>
        @endif
        <div class="total-row"><span>Adelanto ({{ number_format((float) $version->advance_percent, 0) }}%)</span><strong>{{ $version->currency_code }} {{ number_format((float) $version->advance_amount, 2) }}</strong></div>
    </section>

    <section class="conditions">
        <strong>Condiciones generales</strong><br>
        Esta cotización tiene una vigencia de 15 días calendario, hasta el {{ $version->valid_until?->format('d/m/Y') ?? 'la fecha indicada' }}. La reserva de fecha se confirma con el adelanto acordado.
    </section>

    <footer>Centro de Convenciones Raíces · Cusco</footer>
</main>
</body>
</html>
