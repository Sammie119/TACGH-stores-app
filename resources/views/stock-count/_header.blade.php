{{-- Shared header for the public stock count pages --}}
<header class="sc-header">
    <div class="sc-header-inner">
        <div class="sc-brand">
            <img src="{{ asset('images/tac-logo.png') }}" alt="The Apostolic Church – Ghana" class="sc-logo">
            <div>
                <p class="sc-brand-name">{{ setting('app_name', 'Stores Manager') }}</p>
                <p class="sc-brand-sub">Stock Count Portal</p>
            </div>
        </div>
        <a href="{{ route('login') }}" class="sc-header-link">&larr; Back to sign in</a>
    </div>
</header>
