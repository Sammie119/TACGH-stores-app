{{-- resources/views/pdf/trial-balance.blade.php --}}
@extends('pdf.layouts.base')

@section('title', 'Trial Balance')
@section('doc-title', 'TRIAL BALANCE')

@section('content')

    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;
            padding:8px 14px;margin-bottom:16px;font-size:10px;color:#6b7280">
        As of: <strong>{{ \Carbon\Carbon::parse($asOf)->format('d M Y') }}</strong>
        @if($branchId)
            &nbsp;&middot;&nbsp; Branch filtered
        @else
            &nbsp;&middot;&nbsp; All branches
        @endif
    </div>

    <table>
        <thead>
        <tr>
            <th style="text-align:left">Account</th>
            <th style="text-align:right">Debit (GHS)</th>
            <th style="text-align:right">Credit (GHS)</th>
        </tr>
        </thead>
        <tbody>
        @foreach($lines['debits'] as $line)
            <tr>
                <td>{{ $line['label'] }}</td>
                <td class="text-right">{{ number_format($line['amount'], 2) }}</td>
                <td></td>
            </tr>
        @endforeach
        @foreach($lines['credits'] as $line)
            <tr>
                <td>{{ $line['label'] }}</td>
                <td></td>
                <td class="text-right">{{ number_format($line['amount'], 2) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
        <tr>
            <td class="font-bold">TOTAL</td>
            <td class="text-right font-bold">{{ number_format($lines['totalDebits'], 2) }}</td>
            <td class="text-right font-bold">{{ number_format($lines['totalCredits'], 2) }}</td>
        </tr>
        </tfoot>
    </table>

    <div style="margin-top:12px;font-size:9px;color:#9ca3af">
        Derived from operational data — this system has no chart of accounts or general ledger.
        "Owner's Equity / Retained Earnings" above is a computed balancing figure, not a tracked
        capital account.
    </div>

@endsection
