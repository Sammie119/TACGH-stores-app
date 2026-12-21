{{-- resources/views/exports/stock-count-report.blade.php — Excel sheet (numbers stay numeric) --}}
@php $f = $data['filters']; $cols = 3 + ($data['allOfficers'] ? count($data['officers']) + 1 : 1); @endphp
<table>
    <tr><td colspan="{{ $cols }}" style="font-weight:bold;font-size:14px">Stock Count Report — {{ setting('app_name', 'Stores Manager') }}</td></tr>
    <tr><td style="font-weight:bold">Stock period</td><td colspan="{{ $cols - 1 }}">{{ $f['period'] }}</td></tr>
    <tr><td style="font-weight:bold">Department</td><td colspan="{{ $cols - 1 }}">{{ $f['department'] }}@if($data['otherDepartments']) ({{ implode(', ', $data['otherDepartments']) }})@endif</td></tr>
    <tr><td style="font-weight:bold">Location</td><td colspan="{{ $cols - 1 }}">{{ $f['location'] }}</td></tr>
    <tr><td style="font-weight:bold">Stock category</td><td colspan="{{ $cols - 1 }}">{{ $f['category'] }}</td></tr>
    <tr><td style="font-weight:bold">Officer</td><td colspan="{{ $cols - 1 }}">{{ $f['officer'] }}</td></tr>
    <tr><td style="font-weight:bold">Generated</td><td colspan="{{ $cols - 1 }}">{{ now()->format('d M Y H:i') }} by {{ auth()->user()?->name }}</td></tr>
    <tr><td colspan="{{ $cols }}"></td></tr>
    <tr>
        <th style="font-weight:bold;background-color:#1e3a5f;color:#ffffff">Product</th>
        <th style="font-weight:bold;background-color:#1e3a5f;color:#ffffff">SKU</th>
        <th style="font-weight:bold;background-color:#1e3a5f;color:#ffffff">Unit</th>
        @if($data['allOfficers'])
            @foreach($data['officers'] as $officer)
                <th style="font-weight:bold;background-color:#1e3a5f;color:#ffffff">{{ $officer }}</th>
            @endforeach
            <th style="font-weight:bold;background-color:#1e3a5f;color:#ffffff">Total</th>
        @else
            <th style="font-weight:bold;background-color:#1e3a5f;color:#ffffff">Quantity</th>
        @endif
    </tr>
    @foreach($data['rows'] as $row)
        <tr>
            <td>{{ $row['name'] }}</td>
            <td>{{ $row['sku'] }}</td>
            <td>{{ $row['unit'] }}</td>
            @if($data['allOfficers'])
                @foreach($row['quantities'] as $qty)
                    <td>{{ $qty }}</td>
                @endforeach
            @endif
            <td style="font-weight:bold">{{ $row['total'] }}</td>
        </tr>
    @endforeach
    <tr>
        <td style="font-weight:bold">Total</td>
        <td></td>
        <td></td>
        @if($data['allOfficers'])
            @foreach($data['columnTotals'] as $total)
                <td style="font-weight:bold">{{ $total }}</td>
            @endforeach
        @endif
        <td style="font-weight:bold">{{ $data['grandTotal'] }}</td>
    </tr>
</table>
