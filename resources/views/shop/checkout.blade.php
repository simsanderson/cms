<x-templated type="checkout" :title="__('Check out')">
    <ul class="cart">
        @foreach ($lines as $line)
            <li><span class="cart-what">{{ $line->quantity }} × {{ $line->product->shown('title') }}@if ($line->choice) ({{ \App\Support\Own::t($line->choice->name) }})@endif</span> <span>{{ \App\Support\Money::show($line->price * $line->quantity) }}</span></li>
        @endforeach
        @if (array_sum($off))
            <li><span class="cart-what">{{ __('Discount code') }}</span> <span>-{{ \App\Support\Money::show(array_sum($off)) }}</span></li>
        @endif
    </ul>
    <div class="form">
        <form method="post" action="{{ url('/checkout') }}">
            @csrf
            @if ($errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
            <label for="name">{{ __('Name') }}</label>
            <input id="name" name="name" required maxlength="150" autocomplete="name" value="{{ old('name', auth()->user()?->name) }}">
            <label for="email">{{ __('Email') }}</label>
            <input id="email" type="email" name="email" required autocomplete="email" value="{{ old('email', auth()->user()?->email) }}">
            <label for="phone">{{ __('Phone (optional)') }}</label>
            <input id="phone" type="tel" name="phone" maxlength="50" autocomplete="tel" value="{{ old('phone') }}">
            @if ($where)
                @if ($physical)
                    <label for="line1">{{ __('Address') }}</label>
                    <input id="line1" name="address[line1]" required autocomplete="address-line1" value="{{ old('address.line1') }}">
                    <label for="line2">{{ __('Address, second line (optional)') }}</label>
                    <input id="line2" name="address[line2]" autocomplete="address-line2" value="{{ old('address.line2') }}">
                    <label for="city">{{ __('Town or city') }}</label>
                    <input id="city" name="address[city]" required autocomplete="address-level2" value="{{ old('address.city') }}">
                @endif
                <label for="region">{{ __('State or region') }}</label>
                <input id="region" name="address[region]" autocomplete="address-level1" value="{{ old('address.region') }}">
                <label for="postcode">{{ __('Postal code') }}</label>
                <input id="postcode" name="address[postcode]" autocomplete="postal-code" value="{{ old('address.postcode') }}">
                <label for="country">{{ __('Country') }}</label>
                <select id="country" name="address[country]" required autocomplete="country">
                    <option value="">{{ __('Choose a country') }}</option>
                    @foreach ($countries as $code => $name)<option value="{{ $code }}" @selected(old('address.country') === $code)>{{ $name }}</option>@endforeach
                </select>
            @endif
            <x-captcha />
            <button type="submit">{{ __('Continue') }}</button>
        </form>
    </div>
    <p><a href="{{ url('/cart') }}">{{ __('Back to the cart') }}</a></p>
</x-templated>
