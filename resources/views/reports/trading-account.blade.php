{{-- resources/views/reports/trading-account.blade.php --}}
@extends('layouts.app')
@section('title', 'Trading Account')
@section('header', 'Trading Account')
@section('subheader', \Carbon\Carbon::parse($dateFrom)->format('d M Y') . ' — ' . \Carbon\Carbon::parse($dateTo)->format('d M Y'))

@section('content')

    {{-- Filters --}}
    <div class="bg-white border border-gray-200 rounded-xl p-5 mb-6">
        <form method="GET" action="{{ route('reports.trading-account') }}"
              style="display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap">

            @if($isSuperAdmin)
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Branch</label>
                    <div class="relative">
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
                </div>
            @endif

            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">From</label>
                <input type="date" name="date_from" value="{{ $dateFrom }}"
                       class="h-9 px-3 rounded-lg border border-gray-300 bg-white
                          text-sm text-gray-700 focus:outline-none
                          focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">To</label>
                <input type="date" name="date_to" value="{{ $dateTo }}"
                       class="h-9 px-3 rounded-lg border border-gray-300 bg-white
                          text-sm text-gray-700 focus:outline-none
                          focus:ring-2 focus:ring-blue-500">
            </div>

            <button type="submit"
                    class="h-9 px-4 bg-blue-600 hover:bg-blue-700 text-white text-sm
                       font-medium rounded-lg transition-colors">
                Apply
            </button>

            <a href="{{ route('reports.export.trading-account') }}?{{ http_build_query(request()->query()) }}"
               class="h-9 px-4 bg-green-600 hover:bg-green-700 text-white text-sm
                  font-medium rounded-lg transition-colors"
               style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap">
                Export Excel
            </a>

            <a href="{{ route('pdf.trading-account-report') }}?{{ http_build_query(request()->query()) }}"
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
        Inventory is valued using the recorded cost at the time of each stock movement where
        available, falling back to today's cost price for movements recorded before
        cost-tracking was added. Figures for periods entirely before that point should still
        be read as approximate.
    </div>

    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden max-w-2xl">
        <table style="width:100%;border-collapse:collapse">
            <tbody>
            <tr>
                <td style="padding:10px 16px;color:#374151">SALES FOR THE PERIOD</td>
                <td></td>
                <td></td>
                <td style="padding:10px 16px;text-align:right;font-weight:bold">
                    GHS {{ number_format($sales, 2) }}
                </td>
            </tr>
            <tr style="border-top:1px solid #f3f4f6">
                <td style="padding:10px 16px;color:#374151">OPENING INVENTORY</td>
                <td style="padding:10px 16px;text-align:right">GHS {{ number_format($opening, 2) }}</td>
                <td></td>
                <td></td>
            </tr>
            <tr>
                <td style="padding:10px 16px;color:#374151">ADD: PURCHASES FOR THE PERIOD</td>
                <td style="padding:10px 16px;text-align:right">GHS {{ number_format($purchases, 2) }}</td>
                <td></td>
                <td></td>
            </tr>
            <tr style="border-top:1px solid #f3f4f6;background:#f9fafb">
                <td style="padding:10px 16px;font-weight:bold;color:#374151">COST OF GOODS AVAILABLE FOR SALES</td>
                <td></td>
                <td style="padding:10px 16px;text-align:right;font-weight:bold">GHS {{ number_format($cogas, 2) }}</td>
                <td></td>
            </tr>
            <tr>
                <td style="padding:10px 16px;color:#374151">LESS: CLOSING INVENTORY</td>
                <td></td>
                <td style="padding:10px 16px;text-align:right">GHS {{ number_format($closing, 2) }}</td>
                <td></td>
            </tr>
            <tr style="border-top:2px solid #e5e7eb;background:#fef2f2">
                <td style="padding:10px 16px;font-weight:bold;color:#991b1b">COST OF GOODS SOLD</td>
                <td></td>
                <td></td>
                <td style="padding:10px 16px;text-align:right;font-weight:bold;color:#991b1b">
                    GHS {{ number_format($cogs, 2) }}
                </td>
            </tr>
            <tr style="border-top:2px solid #bfdbfe;background:#eff6ff">
                <td style="padding:12px 16px;font-weight:bold;color:{{ $grossProfit >= 0 ? '#1e40af' : '#991b1b' }};font-size:13px">
                    GROSS PROFIT
                </td>
                <td></td>
                <td></td>
                <td style="padding:12px 16px;text-align:right;font-weight:bold;font-size:14px;
                        color:{{ $grossProfit >= 0 ? '#1e40af' : '#991b1b' }}">
                    GHS {{ number_format($grossProfit, 2) }}
                </td>
            </tr>
            </tbody>
        </table>
    </div>

@endsection
