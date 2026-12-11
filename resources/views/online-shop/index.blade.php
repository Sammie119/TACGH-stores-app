{{-- resources/views/online-shop/index.blade.php --}}
@extends('layouts.app')
@section('title', 'Online Shop')
@section('header', 'Online Shop')
@section('subheader', 'Products, prices and stock sent to the website, and orders received from it')

@section('content')

    @if(!$configured || !$enabled)
        <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-4 mb-6 text-sm">
            @if(!$configured)
                The online shop is not fully configured. Run <code>php artisan online-shop:setup</code>
                and set <code>WOO_URL</code>, <code>WOO_CONSUMER_KEY</code>, <code>WOO_CONSUMER_SECRET</code>
                and <code>WOO_WEBHOOK_SECRET</code> in <code>.env</code>.
            @else
                Sync is turned off. Turn it on in
                <a href="{{ route('settings.index') }}" class="underline">Settings → Online shop</a>.
            @endif
        </div>
    @endif

    {{-- Summary --}}
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px">
        <div class="bg-white border border-gray-200 rounded-xl p-5">
            <p class="text-xs text-gray-500 uppercase tracking-wide font-medium">Products to list</p>
            <p class="text-2xl font-semibold text-gray-800 mt-1">{{ $listedCount }}</p>
            <p class="text-xs text-gray-400 mt-1">Active, in {{ $category?->name ?? 'Saleables' }} and its sub-categories</p>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-5">
            <p class="text-xs text-gray-500 uppercase tracking-wide font-medium">In the online shop</p>
            <p class="text-2xl font-semibold text-gray-800 mt-1">{{ $linkedCount }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $waitingCount }} waiting to sync</p>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-5">
            <p class="text-xs text-gray-500 uppercase tracking-wide font-medium">Orders needing attention</p>
            <p class="text-2xl font-semibold mt-1 {{ $problemCount ? 'text-red-600' : 'text-gray-800' }}">{{ $problemCount }}</p>
            <p class="text-xs text-gray-400 mt-1">
                <a href="{{ route('online-shop.index', ['problems' => 1]) }}" class="hover:underline">Show only these</a>
            </p>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-5">
            <p class="text-xs text-gray-500 uppercase tracking-wide font-medium">Stock comes from</p>
            <p class="text-base font-semibold text-gray-800 mt-1">{{ $branch?->name ?? 'Not set up' }}</p>
            <p class="text-xs text-gray-400 mt-1 truncate">{{ $shopUrl ?: 'Shop URL not set' }}</p>
        </div>
    </div>

    {{-- Toolbar --}}
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;flex-wrap:wrap">
        <div class="text-xs text-gray-500" style="line-height:1.7">
            Last product sync: <strong>{{ $lastSync ?: 'never' }}</strong>
            &nbsp;·&nbsp; Last full sync: <strong>{{ $lastFullSync ?: 'never' }}</strong>
            &nbsp;·&nbsp; Last order check: <strong>{{ $lastPull ?: 'never' }}</strong>
        </div>
        <div style="display:flex;gap:8px">
            <form method="POST" action="{{ route('online-shop.pull') }}">
                @csrf
                <button type="submit" @disabled(!$configured)
                        class="h-9 px-4 bg-white border border-gray-300 text-gray-600 text-sm font-medium
                               rounded-lg hover:bg-gray-50 transition-colors disabled:opacity-50">
                    Pull orders now
                </button>
            </form>
            <form method="POST" action="{{ route('online-shop.sync') }}">
                @csrf
                <button type="submit" @disabled(!$configured)
                        class="h-9 px-4 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium
                               rounded-lg transition-colors disabled:opacity-50">
                    Sync all now
                </button>
            </form>
        </div>
    </div>

    {{-- Orders --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <table class="w-full text-sm" style="border-collapse:collapse;min-width:700px">
            <thead>
            <tr class="border-b border-gray-100 bg-gray-50">
                @foreach(['Order', 'Customer', 'Status', 'Goods', 'Delivery', 'Fee', 'Paid', 'Sale', 'Problem', ''] as $h)
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">{{ $h }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @forelse($orders as $order)
                <tr class="border-b border-gray-50">
                    <td class="px-5 py-3 font-medium text-gray-800">
                        #{{ $order->woo_order_number }}
                        <div class="text-xs text-gray-400">{{ $order->paid_at?->format('d M Y H:i') }}</div>
                    </td>
                    <td class="px-5 py-3 text-gray-600">{{ $order->customer_name ?? '—' }}</td>
                    <td class="px-5 py-3 text-gray-600">{{ ucfirst(str_replace('-', ' ', $order->status ?? '')) }}</td>
                    <td class="px-5 py-3 text-gray-600">{{ number_format($order->goods_total, 2) }}</td>
                    <td class="px-5 py-3 text-gray-600">{{ number_format($order->delivery_total, 2) }}</td>
                    <td class="px-5 py-3 text-gray-600">{{ number_format($order->fee_total, 2) }}</td>
                    <td class="px-5 py-3 text-gray-800 font-medium">{{ number_format($order->order_total, 2) }}</td>
                    <td class="px-5 py-3">
                        @if($order->sale)
                            <a href="{{ route('sales.show', $order->sale) }}" class="text-blue-600 hover:underline">
                                {{ $order->sale->invoice_no }}
                            </a>
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-xs {{ $order->sale_id ? 'text-amber-700' : 'text-red-600' }}" style="max-width:280px">
                        {{ $order->error }}
                    </td>
                    <td class="px-5 py-3">
                        @if($order->error)
                            <form method="POST" action="{{ route('online-shop.retry', $order) }}">
                                @csrf
                                <button type="submit" class="text-xs text-blue-600 hover:underline">Retry</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="px-5 py-10 text-center text-gray-400">No online orders yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>

@endsection
