{{-- resources/views/reports/stock-counts.blade.php --}}
@extends('layouts.app')
@section('title', 'Stock Count Report')
@section('header', 'Stock Count Report')
@section('subheader', 'Quantities counted through the Stock Count Portal')

@php
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $selectClass = 'h-9 px-3 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500';
    $exportQuery = request()->except('generate');
@endphp

@section('content')

    @if($periods->isEmpty())
        <div class="bg-white border border-gray-200 rounded-xl p-10 text-center text-gray-500">
            No stock periods have been created yet.
        </div>
    @else

    {{-- Filters --}}
    <div class="bg-white border border-gray-200 rounded-xl p-5 mb-6"
         x-data="stockCountReportFilters(@js([
             'officersUrl' => route('reports.stock-counts.officers'),
             'officer'     => request('officer', ''),
             'officers'    => $officerNames->values(),
         ]))">
        <form method="GET" action="{{ route('reports.stock-counts') }}" x-ref="form"
              style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;align-items:end">
            <input type="hidden" name="generate" value="1">

            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Stock period</label>
                <select name="stock_period_id" class="{{ $selectClass }} w-full" @change="refreshOfficers()">
                    @foreach($periods as $period)
                        <option value="{{ $period->id }}" @selected($report && $report->period->id === $period->id)>
                            {{ $period->name }}{{ $period->is_active ? ' (active)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Location</label>
                <select name="branch_id" class="{{ $selectClass }} w-full" @change="refreshOfficers()">
                    <option value="">All locations</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) request('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Department</label>
                <select name="department" class="{{ $selectClass }} w-full" @change="refreshOfficers()">
                    @foreach($departments as $key => $label)
                        <option value="{{ $key }}" @selected($report && $report->department === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Stock category</label>
                <select name="stock_category" class="{{ $selectClass }} w-full" @change="refreshOfficers()">
                    <option value="">All categories</option>
                    @foreach($categories as $key => $label)
                        <option value="{{ $key }}" @selected(request('stock_category') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Officer</label>
                <select name="officer" class="{{ $selectClass }} w-full" x-model="officer">
                    <option value="">All officers</option>
                    <template x-for="name in officers" :key="name">
                        <option :value="name" x-text="name" :selected="name === officer"></option>
                    </template>
                </select>
            </div>

            <div>
                <button type="submit"
                        class="h-9 w-full px-4 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition-colors">
                    Generate
                </button>
            </div>
        </form>
        @if(count($departments) < 3)
            <p class="text-xs text-gray-400 mt-3">
                You can view: {{ implode(', ', $departments) }} department counts.
            </p>
        @endif
    </div>

    @if($data)
        {{-- Heading + actions --}}
        <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100"
                 style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">
                <div>
                    <p class="font-semibold text-gray-800">
                        {{ $data['filters']['department'] }} stock count · {{ $data['filters']['period'] }}
                    </p>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ $data['filters']['location'] }} · {{ $data['filters']['category'] }} · {{ $data['filters']['officer'] }}
                        @if($data['otherDepartments'])
                            · Departments: {{ implode(', ', $data['otherDepartments']) }}
                        @endif
                    </p>
                </div>
                @if($data['rows'])
                    <div style="display:flex;gap:8px;flex-wrap:wrap" x-data>
                        <button type="button"
                                @click="printStockCountReport('{{ route('reports.stock-counts.print', $exportQuery) }}')"
                                class="h-9 px-4 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-lg"
                                style="display:inline-flex;align-items:center;gap:6px">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            Print
                        </button>
                        <a href="{{ route('reports.stock-counts.excel', $exportQuery) }}"
                           class="h-9 px-4 bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-lg"
                           style="display:inline-flex;align-items:center;gap:6px;text-decoration:none">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            Export to Excel
                        </a>
                        <a href="{{ route('reports.stock-counts.pdf', $exportQuery) }}" target="_blank"
                           class="h-9 px-4 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg"
                           style="display:inline-flex;align-items:center;gap:6px;text-decoration:none">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                            Export to PDF
                        </a>
                    </div>
                @endif
            </div>

            {{-- Summary --}}
            <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr))" class="border-b border-gray-100">
                @foreach([
                    ['Submissions', $data['summary']['submissions']],
                    ['Officers', $data['summary']['officers']],
                    ['Products', $data['summary']['products']],
                    ['Total quantity', $fmt($data['grandTotal'])],
                ] as [$label, $value])
                    <div class="px-5 py-3 {{ !$loop->last ? 'border-r border-gray-100' : '' }}">
                        <p class="text-xs text-gray-400 uppercase tracking-wide">{{ $label }}</p>
                        <p class="text-lg font-semibold text-gray-800">{{ $value }}</p>
                    </div>
                @endforeach
            </div>

            @if(!$data['rows'])
                <div class="px-5 py-12 text-center text-gray-400">
                    No stock counts match these filters.
                </div>
            @else
                <div style="overflow-x:auto">
                    <table class="w-full text-sm" style="border-collapse:collapse">
                        <thead>
                        <tr class="bg-gray-50 border-b border-gray-100">
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide" style="width:40px">#</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Product</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Unit</th>
                            @if($data['allOfficers'])
                                @foreach($data['officers'] as $officer)
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wide" style="white-space:nowrap">{{ $officer }}</th>
                                @endforeach
                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-700 uppercase tracking-wide bg-blue-50">Total</th>
                            @else
                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-700 uppercase tracking-wide bg-blue-50">Quantity</th>
                            @endif
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($data['rows'] as $row)
                            <tr class="border-b border-gray-50 hover:bg-gray-50">
                                <td class="px-4 py-2.5 text-gray-400">{{ $loop->iteration }}</td>
                                <td class="px-4 py-2.5">
                                    <p class="font-medium text-gray-800">{{ $row['name'] }}</p>
                                    @if($row['sku'])<p class="text-xs text-gray-400">{{ $row['sku'] }}</p>@endif
                                </td>
                                <td class="px-4 py-2.5 text-gray-500">{{ $row['unit'] }}</td>
                                @if($data['allOfficers'])
                                    @foreach($row['quantities'] as $qty)
                                        <td class="px-4 py-2.5 text-right tabular-nums {{ $qty == 0 ? 'text-gray-300' : 'text-gray-700' }}">{{ $fmt($qty) }}</td>
                                    @endforeach
                                @endif
                                <td class="px-4 py-2.5 text-right font-semibold text-gray-900 tabular-nums bg-blue-50">{{ $fmt($row['total']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                        <tr class="bg-gray-50 border-t-2 border-gray-200">
                            <td></td>
                            <td class="px-4 py-3 font-semibold text-gray-700" colspan="2">Total</td>
                            @if($data['allOfficers'])
                                @foreach($data['columnTotals'] as $total)
                                    <td class="px-4 py-3 text-right font-semibold text-gray-700 tabular-nums">{{ $fmt($total) }}</td>
                                @endforeach
                            @endif
                            <td class="px-4 py-3 text-right font-bold text-gray-900 tabular-nums bg-blue-100">{{ $fmt($data['grandTotal']) }}</td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    @else
        <div class="bg-white border border-gray-200 rounded-xl px-5 py-12 text-center text-gray-400">
            Choose the filters above and click <strong class="text-gray-600">Generate</strong>.
        </div>
    @endif

    @endif

@endsection

@push('scripts')
<script>
    function stockCountReportFilters(config) {
        return {
            officers: config.officers,
            officer: config.officer,
            async refreshOfficers() {
                const params = new URLSearchParams(new FormData(this.$refs.form));
                params.delete('officer');
                params.delete('generate');
                try {
                    const res = await fetch(config.officersUrl + '?' + params, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    this.officers = await res.json();
                    if (!this.officers.includes(this.officer)) this.officer = '';
                } catch (e) {}
            },
        };
    }

    // Print without leaving the page: load the print view in a hidden frame and print it.
    function printStockCountReport(url) {
        document.getElementById('stock-count-print-frame')?.remove();
        const frame = document.createElement('iframe');
        frame.id = 'stock-count-print-frame';
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
        frame.src = url;
        frame.onload = () => { frame.contentWindow.focus(); frame.contentWindow.print(); };
        document.body.appendChild(frame);
    }
</script>
@endpush
