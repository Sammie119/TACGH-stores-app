{{-- resources/views/pdf/consignment-invoice.blade.php --}}
@extends('pdf.layouts.base')

@section('title', 'Invoice ' . $consignment->reference_no)
@section('doc-title', 'CONSIGNMENT INVOICE')

@php $branch = $consignment->branch; @endphp

@section('styles')
    <style>
        /* Invoice-only sizes, in pt: the PDF renders at dpi 150, where px
           come out ~half size on paper (1px = 0.48pt). */
        body           { font-size: 11pt; }
        .company-name  { font-size: 18pt; }
        .doc-title     { font-size: 16pt; }
        .doc-meta      { font-size: 9.5pt; }
        .info-label    { font-size: 8.5pt; }
        .info-value    { font-size: 11.5pt; }
        thead th       { font-size: 10pt; }
        tbody td       { font-size: 11pt; }
        tfoot td       { font-size: 11.5pt; }
        .text-sm       { font-size: 10pt; }
        .page-footer   { font-size: 8pt; }
        .branch-line   { font-size: 10pt !important; }
        .inv-no        { font-size: 13pt !important; }
        .inv-small     { font-size: 10pt !important; }
    </style>
@endsection

@section('content')

    {{-- Consignment info --}}
    <div class="info-grid">
        <div class="info-box">
            <div class="info-label">Invoice No.</div>
            <div class="info-value font-bold monospace inv-no">
                {{ $consignment->reference_no }}
            </div>
            <div class="text-gray text-sm" style="margin-top:4px">
                Status: <strong>{{ ucfirst($consignment->status) }}</strong>
            </div>
        </div>
        <div class="info-box">
            <div class="info-label">Recipient</div>
            <div class="info-value font-bold">{{ $consignment->recipient_name }}</div>
            @if($consignment->customer?->phone)
                <div class="text-gray text-sm">{{ $consignment->customer->phone }}</div>
            @endif
        </div>
        <div class="info-box">
            <div class="info-label">Dispatched from</div>
            <div class="info-value font-bold">{{ $consignment->branch?->name }}</div>
            <div class="text-gray text-sm">{{ $consignment->branch?->address }}</div>
        </div>
        <div class="info-box">
            <div class="info-label">Date</div>
            <div class="text-sm">
                <span class="text-gray">Created:</span>
                {{ $consignment->created_at->format('d M Y') }}
            </div>
        </div>
    </div>

    {{-- Items --}}
    <table>
        <thead>
        <tr>
            <th style="text-align:left">#</th>
            <th style="text-align:left">Product</th>
            <th style="text-align:left">SKU</th>
            <th style="text-align:right">Qty</th>
            <th style="text-align:right">Unit price</th>
            <th style="text-align:right">Subtotal</th>
        </tr>
        </thead>
        <tbody>
        @foreach($consignment->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td class="font-bold">{{ $item->product?->name }}</td>
                <td class="monospace text-sm">{{ $item->product?->sku }}</td>
                <td class="text-right">{{ number_format($item->quantity, 0) }}</td>
                <td class="text-right">GHS {{ number_format($item->unit_price, 2) }}</td>
                <td class="text-right font-bold">GHS {{ number_format($item->subtotal, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
        <tr>
            <td colspan="5" class="text-right">Total value</td>
            <td class="text-right text-blue">
                GHS {{ number_format($consignment->total_value, 2) }}
            </td>
        </tr>
        <tr>
            <td colspan="5" class="text-right">Amount paid</td>
            <td class="text-right text-green">
                GHS {{ number_format($consignment->amount_paid, 2) }}
            </td>
        </tr>
        <tr>
            <td colspan="5" class="text-right">Balance due</td>
            <td class="text-right {{ $consignment->balance_due > 0 ? 'text-red' : 'text-green' }}">
                GHS {{ number_format($consignment->balance_due, 2) }}
            </td>
        </tr>
        </tfoot>
    </table>

    {{-- Notes --}}
    @if($consignment->notes)
        <div style="margin-bottom:20px">
            <div class="inv-small" style="font-weight:bold;color:#374151;margin-bottom:4px">
                Notes
            </div>
            <div class="inv-small" style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;
                padding:10px 12px;color:#6b7280">
                {{ $consignment->notes }}
            </div>
        </div>
    @endif

    {{-- Signature lines --}}
    <div style="display:flex;gap:40px;margin-top:30px">
        <div class="inv-small" style="flex:1;border-top:1px solid #9ca3af;padding-top:8px;color:#6b7280">
            Dispatched by: {{ $consignment->user?->name }}<br>
            Date: {{ $consignment->created_at->format('d M Y') }}
        </div>
{{--        <div class="inv-small" style="flex:1;border-top:1px solid #9ca3af;padding-top:8px;color:#6b7280">--}}
{{--            Received by: ____________________<br>--}}
{{--            Date: ____________________--}}
{{--        </div>--}}
    </div>

@endsection
