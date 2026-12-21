{{-- resources/views/stock-count/unavailable.blade.php — shown when no stock period is active --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock Count — {{ setting('app_name', 'Stores Manager') }}</title>
    @include('stock-count._styles')
</head>
<body>
    @include('stock-count._header')

    <main class="sc-main">
        <div class="sc-card" style="text-align:center;padding:48px 24px">
            <div style="width:56px;height:56px;border-radius:50%;background:#fef2f2;
                        display:flex;align-items:center;justify-content:center;margin:0 auto 16px">
                <svg width="26" height="26" fill="none" stroke="#dc2626" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <h1 class="sc-title">Stock counting is currently unavailable</h1>
            <p class="sc-muted" style="margin-top:8px;max-width:440px;margin-left:auto;margin-right:auto">
                There is no active stock period. Stock counts can be entered once an
                administrator activates a stock period. Please contact the Stores office.
            </p>
            <a href="{{ route('login') }}" class="sc-btn sc-btn-primary" style="margin-top:24px">
                Back to sign in
            </a>
        </div>
    </main>
</body>
</html>
