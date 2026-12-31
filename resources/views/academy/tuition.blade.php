<x-templated type="account" :title="__('My tuition')">
    @include('courses.styles')
    <div class="academy tuition">
        @if (session('academy'))<p class="sent" role="status">{{ session('academy') }}</p>@endif
        @error('amount')<p class="errors" role="alert">{{ $message }}</p>@enderror
        <section class="card-box">
            <h2>{{ __('You owe :amount.', ['amount' => \App\Support\Money::show(max(0, $balance))]) }}</h2>
            @if ($balance < 0)<p class="note">{{ __('You have :amount in credit.', ['amount' => \App\Support\Money::show(-$balance)]) }}</p>@endif
            @if ($scheduled)<p class="note">{{ __(':amount of it is to come by set payments', ['amount' => \App\Support\Money::show($scheduled)]) }}</p>@endif
            @if ($waiting)<p><a href="{{ url('/order/'.$waiting->token) }}">{{ __('See the payment you started') }}</a></p>@endif
            @if ($due > 0)
                @if ($pays)
                    <form method="post" action="{{ url('/academy/account/pay') }}" class="form">
                        @csrf
                        <label for="amount">{{ __('Amount to pay') }}</label>
                        <input id="amount" name="amount" type="number" min="0" step="any" required value="{{ old('amount', \App\Support\Money::typed($due)) }}">
                        <button type="submit">{{ __('Continue to payment') }}</button>
                    </form>
                @else
                    <p class="note">{{ __('Please pay at the office.') }}</p>
                @endif
            @endif
        </section>
        @if ($codes)
            <section class="card-box">
                <form method="post" action="{{ url('/academy/account/code') }}" class="form">
                    @csrf
                    <label for="code">{{ __('Discount code') }}</label>
                    <input id="code" name="code" maxlength="40" autocomplete="off" required value="{{ old('code') }}">
                    @error('code')<p class="errors" role="alert">{{ $message }}</p>@enderror
                    <button type="submit">{{ __('Use code') }}</button>
                </form>
            </section>
        @endif
        <section class="card-box">
            <h2>{{ __('Your account') }}</h2>
            @forelse ($lines as $line)
                <p class="line">
                    <span>{{ $line->description }}<br><span class="note">{{ implode(' · ', array_filter([$line->created_at->translatedFormat('j F Y'), $line->term?->name])) }}</span></span>
                    <span>{{ \App\Support\Money::show($line->amount) }}</span>
                </p>
            @empty
                <p>{{ __('Nothing has been charged yet.') }}</p>
            @endforelse
        </section>
        <p><a href="{{ url('/academy') }}">{{ __('Register for classes') }}</a></p>
    </div>
    <style>.tuition .card-box { margin-bottom: 1.5rem; padding: 1.25rem; } .tuition .card-box h2 { margin-top: 0; } .tuition .line { display: flex; justify-content: space-between; gap: 1rem; }</style>
</x-templated>
