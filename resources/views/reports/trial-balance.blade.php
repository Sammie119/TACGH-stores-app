{{-- resources/views/reports/trial-balance.blade.php --}}
@extends('layouts.app')
@section('title', 'Trial Balance')
@section('header', 'Trial Balance')
@section('subheader', 'As of ' . \Carbon\Carbon::parse($asOf)->format('d M Y'))

@section('content')

    {{-- Filters --}}
    <div class="bg-white border border-gray-200 rounded-xl p-5 mb-6">
        <form method="GET" action="{{ route('reports.trial-balance') }}"
              style="display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap">

            @if($isSuperAdmin)
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Branch</label>
                    <select name="branch_id"
                            class="h-9 px-3 pr-8 rounded-lg border border-gray-300
                           bg-white text-sm text-gray-700 focus:outline-none
                           focus:ring-2 focus:ring-blue-500 appearance-none">
                        <option value="">All branches</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}"
                                {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                                {{ $branch->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">As of</label>
                <input type="date" name="as_of" value="{{ $asOf }}"
                       class="h-9 px-3 rounded-lg border border-gray-300 bg-white
                          text-sm text-gray-700 focus:outline-none
                          focus:ring-2 focus:ring-blue-500">
            </div>

            <button type="submit"
                    class="h-9 px-4 bg-blue-600 hover:bg-blue-700 text-white text-sm
                       font-medium rounded-lg transition-colors">
                Apply
            </button>

            <a href="{{ route('reports.export.trial-balance') }}?{{ http_build_query(request()->query()) }}"
               class="h-9 px-4 bg-green-600 hover:bg-green-700 text-white text-sm
                  font-medium rounded-lg transition-colors"
               style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap">
                Export Excel
            </a>

            <a href="{{ route('pdf.trial-balance-report') }}?{{ http_build_query(request()->query()) }}"
               target="_blank"
               class="h-9 px-4 bg-red-600 hover:bg-red-700 text-white text-sm
                  font-medium rounded-lg transition-colors"
               style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap">
                Export PDF
            </a>
        </form>
    </div>

    {{-- Caveat --}}
    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;
            padding:10px 14px;margin-bottom:16px;font-size:12px;color:#92400e">
        Derived from operational data — this system has no chart of accounts or general ledger.
        "Owner's Equity / Retained Earnings" below is a computed balancing figure, not a tracked
        capital account.
    </div>

    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden max-w-3xl">
        <table style="width:100%;border-collapse:collapse">
            <thead>
            <tr style="background:#1e3a5f;color:#fff">
                <th style="padding:10px 16px;text-align:left;font-size:12px">Account</th>
                <th style="padding:10px 16px;text-align:right;font-size:12px">Debit (GHS)</th>
                <th style="padding:10px 16px;text-align:right;font-size:12px">Credit (GHS)</th>
            </tr>
            </thead>
            <tbody>
            @foreach($lines['debits'] as $line)
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="padding:8px 16px;color:#374151">{{ $line['label'] }}</td>
                    <td style="padding:8px 16px;text-align:right">{{ number_format($line['amount'], 2) }}</td>
                    <td></td>
                </tr>
            @endforeach
            @foreach($lines['credits'] as $line)
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="padding:8px 16px;color:#374151">{{ $line['label'] }}</td>
                    <td></td>
                    <td style="padding:8px 16px;text-align:right">{{ number_format($line['amount'], 2) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
            <tr style="background:#f3f4f6;border-top:2px solid #e5e7eb">
                <td style="padding:10px 16px;font-weight:bold">TOTAL</td>
                <td style="padding:10px 16px;text-align:right;font-weight:bold">
                    {{ number_format($lines['totalDebits'], 2) }}
                </td>
                <td style="padding:10px 16px;text-align:right;font-weight:bold">
                    {{ number_format($lines['totalCredits'], 2) }}
                </td>
            </tr>
            </tfoot>
        </table>
    </div>

@endsection
