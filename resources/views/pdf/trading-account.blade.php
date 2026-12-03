{{-- resources/views/pdf/trading-account.blade.php --}}
@extends('pdf.layouts.base')

@section('title', 'Trading Account')
@section('doc-title', 'TRADING ACCOUNT')

@section('content')

    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;
            padding:8px 14px;margin-bottom:16px;font-size:10px;color:#6b7280">
        Period:
        <strong>{{ \Carbon\Carbon::parse($dateFrom)->format('d M Y') }}</strong>
        —
        <strong>{{ \Carbon\Carbon::parse($dateTo)->format('d M Y') }}</strong>
        @if($branchId)
            &nbsp;&middot;&nbsp; Branch filtered
        @else
            &nbsp;&middot;&nbsp; All branches
        @endif
    </div>

    <table style="max-width:480px">
        <tbody>
        <tr>
            <td style="padding:8px 12px;color:#374151">SALES FOR THE PERIOD</td>
            <td></td>
            <td class="text-right font-bold" style="padding:8px 12px">GHS {{ number_format($sales, 2) }}</td>
        </tr>
        <tr>
            <td style="padding:8px 12px;color:#374151">OPENING INVENTORY</td>
            <td class="text-right" style="padding:8px 12px">GHS {{ number_format($opening, 2) }}</td>
            <td></td>
        </tr>
        <tr>
            <td style="padding:8px 12px;color:#374151">ADD: PURCHASES FOR THE PERIOD</td>
            <td class="text-right" style="padding:8px 12px">GHS {{ number_format($purchases, 2) }}</td>
            <td></td>
        </tr>
        <tr style="background:#f9fafb">
            <td style="padding:8px 12px;font-weight:bold;color:#374151">COST OF GOODS AVAILABLE FOR SALES</td>
            <td class="text-right font-bold" style="padding:8px 12px">GHS {{ number_format($cogas, 2) }}</td>
            <td></td>
        </tr>
        <tr>
            <td style="padding:8px 12px;color:#374151">LESS: CLOSING INVENTORY</td>
            <td class="text-right" style="padding:8px 12px">GHS {{ number_format($closing, 2) }}</td>
            <td></td>
        </tr>
        <tr style="background:#fef2f2">
            <td style="padding:8px 12px;font-weight:bold;color:#991b1b">COST OF GOODS SOLD</td>
            <td></td>
            <td class="text-right font-bold" style="padding:8px 12px;color:#991b1b">
                GHS {{ number_format($cogs, 2) }}
            </td>
        </tr>
        <tr style="background:#eff6ff;border-top:2px solid #bfdbfe">
            <td style="padding:10px 12px;font-weight:bold;font-size:12px;
                    color:{{ $grossProfit >= 0 ? '#1e40af' : '#991b1b' }}">
                GROSS PROFIT
            </td>
            <td></td>
            <td class="text-right" style="padding:10px 12px;font-weight:bold;font-size:13px;
                    color:{{ $grossProfit >= 0 ? '#1e40af' : '#991b1b' }}">
                GHS {{ number_format($grossProfit, 2) }}
            </td>
        </tr>
        </tbody>
    </table>

    <div style="margin-top:16px;font-size:9px;color:#9ca3af">
        Inventory is valued using the recorded cost at the time of each stock movement where
        available, falling back to today's cost price for movements recorded before
        cost-tracking was added. Figures for periods entirely before that point should still
        be read as approximate.
    </div>

@endsection
