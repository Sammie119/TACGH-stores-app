{{-- resources/views/pdf/stock-count-report.blade.php — used for both the PDF (dompdf) and the Print view --}}
@php
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $f   = $data['filters'];
    $wide = $data['allOfficers'] && count($data['officers']) > 6;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Stock Count Report — {{ $f['department'] }} — {{ $f['period'] }}</title>
    <style>
        @page { margin: 14mm 10mm 16mm 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: {{ $wide ? '9px' : '11px' }}; color: #1f2937; margin: 0; }
        .header { width: 100%; border-bottom: 2px solid #2563eb; padding-bottom: 10px; margin-bottom: 14px; }
        .header td { vertical-align: middle; border: none; padding: 0; }
        .logo { width: 46px; height: 46px; }
        .company { font-size: 16px; font-weight: bold; color: #1e3a5f; }
        .company-sub { font-size: 10px; color: #6b7280; margin-top: 2px; }
        .doc-title { font-size: 15px; font-weight: bold; color: #2563eb; text-align: right; }
        .doc-meta { font-size: 9px; color: #6b7280; text-align: right; margin-top: 3px; }
        .filters { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .filters td { border: 1px solid #e5e7eb; background: #f9fafb; padding: 6px 8px; font-size: 10px; }
        .filters .label { display: block; font-size: 8px; font-weight: bold; text-transform: uppercase; letter-spacing: .05em; color: #9ca3af; margin-bottom: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #1e3a5f; color: #fff; font-size: {{ $wide ? '8px' : '9px' }}; text-transform: uppercase; letter-spacing: .03em; padding: 6px; text-align: left; }
        table.data td { border-bottom: 1px solid #e5e7eb; padding: 5px 6px; }
        table.data tr:nth-child(even) td { background: #f9fafb; }
        table.data .num { text-align: right; white-space: nowrap; }
        table.data .total { background: #eff6ff !important; font-weight: bold; }
        table.data tfoot td { border-top: 2px solid #1e3a5f; font-weight: bold; background: #f3f4f6; }
        .muted { color: #9ca3af; }
        .sku { font-size: 8px; color: #9ca3af; }
        .footer { margin-top: 18px; font-size: 9px; color: #9ca3af; }
        .signatures { width: 100%; margin-top: 36px; }
        .signatures td { width: 50%; padding: 0 20px 0 0; font-size: 10px; color: #374151; border: none; }
        .sigline { border-top: 1px solid #9ca3af; padding-top: 4px; margin-top: 30px; }
        @media print {
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>

<table class="header">
    <tr>
        @if($logo)
            <td style="width:56px"><img src="{{ $logo }}" class="logo" alt=""></td>
        @endif
        <td>
            <div class="company">{{ setting('app_name', 'Stores Manager') }}</div>
            <div class="company-sub">The Apostolic Church – Ghana</div>
        </td>
        <td>
            <div class="doc-title">STOCK COUNT REPORT</div>
            <div class="doc-meta">
                Generated {{ now()->format('d M Y, H:i') }} by {{ auth()->user()->name }}
            </div>
        </td>
    </tr>
</table>

<table class="filters">
    <tr>
        <td><span class="label">Stock period</span>{{ $f['period'] }}</td>
        <td><span class="label">Department</span>{{ $f['department'] }}@if($data['otherDepartments']) ({{ implode(', ', $data['otherDepartments']) }})@endif</td>
        <td><span class="label">Location</span>{{ $f['location'] }}</td>
        <td><span class="label">Stock category</span>{{ $f['category'] }}</td>
        <td><span class="label">Officer</span>{{ $f['officer'] }}</td>
    </tr>
    <tr>
        <td><span class="label">Submissions</span>{{ $data['summary']['submissions'] }}</td>
        <td><span class="label">Officers</span>{{ $data['summary']['officers'] }}</td>
        <td><span class="label">Products</span>{{ $data['summary']['products'] }}</td>
        <td colspan="2"><span class="label">Total quantity</span>{{ $fmt($data['grandTotal']) }}</td>
    </tr>
</table>

@if(!$data['rows'])
    <p class="muted" style="text-align:center;padding:30px 0">No stock counts match these filters.</p>
@else
    <table class="data">
        <thead>
        <tr>
            <th style="width:24px">#</th>
            <th>Product</th>
            <th>Unit</th>
            @if($data['allOfficers'])
                @foreach($data['officers'] as $officer)
                    <th class="num">{{ $officer }}</th>
                @endforeach
                <th class="num">Total</th>
            @else
                <th class="num">Quantity</th>
            @endif
        </tr>
        </thead>
        <tbody>
        @foreach($data['rows'] as $row)
            <tr>
                <td class="muted">{{ $loop->iteration }}</td>
                <td>{{ $row['name'] }}@if($row['sku'])<br><span class="sku">{{ $row['sku'] }}</span>@endif</td>
                <td>{{ $row['unit'] }}</td>
                @if($data['allOfficers'])
                    @foreach($row['quantities'] as $qty)
                        <td class="num {{ $qty == 0 ? 'muted' : '' }}">{{ $fmt($qty) }}</td>
                    @endforeach
                @endif
                <td class="num total">{{ $fmt($row['total']) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
        <tr>
            <td></td>
            <td colspan="2">Total</td>
            @if($data['allOfficers'])
                @foreach($data['columnTotals'] as $total)
                    <td class="num">{{ $fmt($total) }}</td>
                @endforeach
            @endif
            <td class="num total">{{ $fmt($data['grandTotal']) }}</td>
        </tr>
        </tfoot>
    </table>

    <table class="signatures">
        <tr>
            <td><div class="sigline">Prepared by</div></td>
            <td><div class="sigline">Approved by ({{ $f['department'] }} Officer in Charge)</div></td>
        </tr>
    </table>
@endif

<p class="footer">{{ setting('app_name', 'Stores Manager') }} — Confidential</p>

@if($forPrint)
    {{-- Opened directly (not through the report page's hidden frame): print straight away. --}}
    <script>if (window.self === window.top) window.addEventListener('load', () => window.print());</script>
@endif
</body>
</html>
