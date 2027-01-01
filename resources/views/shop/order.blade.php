<x-templated type="order" :title="__('Order :number', ['number' => $order->number()])">
    <div class="form">
        @error('order')<p class="errors" role="alert">{{ $message }}</p>@enderror
        <p class="{{ $order->status === 'waiting' ? 'note' : 'sent' }}" role="status">{{ $order->statusLabel() }}@if ($order->tracking) · {{ __('Tracking: :tracking', ['tracking' => $order->tracking]) }}@endif</p>
        @if ($order->plan?->subscription)
            <p class="note">{{ $order->plan->statusLabel() }} · {{ $order->plan->progress() }}@if ($order->plan->next_at) · {{ __('Next on :date', ['date' => $order->plan->next_at->translatedFormat('j F Y')]) }}@endif</p>
            @if ($order->plan->missed_at)<p class="errors" role="alert">{{ __('PayPal could not take a payment. Please check the card or account you pay with in PayPal.') }}</p>@endif
        @endif
        <ul class="cart">
            @foreach ($order->items as $item)
                <li>
                    <span class="cart-what">{{ $item->quantity }} × {{ $item->label() }}
                        @if ($order->open() && $item->course_id && ($course = \App\Models\Course::find($item->course_id))) <a href="{{ url('/courses/'.$course->slug) }}">{{ __('Go to the course') }}</a>@endif
                        @if ($order->open() && $item->program_id && ($program = \App\Models\Program::find($item->program_id))) <a href="{{ url('/programs/'.$program->slug) }}">{{ __('Go to the program') }}</a>@endif
                        @if ($item->kind === 'tuition') <a href="{{ url('/academy/account') }}">{{ __('My tuition') }}</a>@endif
                        @if ($order->open() && $item->member_level_id) <a href="{{ url('/account') }}">{{ __('See your membership') }}</a>@endif
                        @if ($order->open() && $item->file) <a href="{{ url('/order/'.$order->token.'/file/'.$item->id) }}">{{ __('Download') }}</a>@endif
                    </span>
                    <span>{{ $order->money($item->price * $item->quantity) }}</span>
                </li>
            @endforeach
            @if ($order->discount)
                <li><span class="cart-what">{{ __('Code :code', ['code' => $order->code]) }}</span> <span>-{{ $order->money($order->discount) }}</span></li>
            @endif
            @if ($order->status !== 'waiting' && $order->shipping_name)
                <li><span class="cart-what">{{ \App\Support\Own::t($order->shipping_name) }}</span> <span>{{ $order->money($order->shipping) }}</span></li>
            @endif
            @if ($order->status !== 'waiting' && $order->tax)
                <li><span class="cart-what">{{ \App\Support\Own::t($order->tax_name) }}</span> <span>{{ $order->money($order->tax) }}</span></li>
            @endif
            @if ($order->status !== 'waiting' && $order->gift_amount)
                <li><span class="cart-what">{{ __('Gift card') }}</span> <span>-{{ $order->money($order->gift_amount) }}</span></li>
            @endif
        </ul>
        @if ($order->open())
            @foreach (\App\Models\GiftCard::where('order_id', $order->id)->where('void', false)->get() as $made)
                <p class="sent">{{ __('Gift card code: :code (:amount)', ['code' => $made->code, 'amount' => $order->money($made->amount)]) }}</p>
            @endforeach
        @endif
        @if (\App\Services\Payments::unconfirmed($order))
            <p class="note">{{ __('We are still checking your last payment. Please do not pay again.') }}</p>
            <form method="post" action="{{ url('/order/'.$order->token.'/pay') }}">
                @csrf
                <button type="submit">{{ __('Check my payment') }}</button>
            </form>
        @elseif ($order->status === 'waiting')
            @php($left = fn (int $due) => $due - ($card ? min($card->balance, $due) : 0))
            @php($free = $left($order->subtotal - $order->discount) === 0)
            @if ($gifts)
                <form method="post" action="{{ url('/order/'.$order->token.'/gift') }}">
                    @csrf
                    <label for="gift">{{ __('Gift card code') }}</label>
                    <input id="gift" name="gift" maxlength="40" autocomplete="off" value="{{ $order->gift_code }}">
                    @error('gift')<p class="errors" role="alert">{{ $message }}</p>@enderror
                    @if ($card)<p class="sent" role="status">{{ __('This card has :amount on it. It is taken off what you pay.', ['amount' => $order->money($card->balance)]) }}</p>@endif
                    <button type="submit">{{ __('Use gift card') }}</button>
                </form>
            @endif
            @if ($order->enrolls() && auth()->id() === $order->user_id)
                <form method="post" action="{{ url('/order/'.$order->token.'/code') }}">
                    @csrf
                    <label for="code">{{ __('Discount code') }}</label>
                    <input id="code" name="code" maxlength="40" autocomplete="off" value="{{ old('code', $order->code) }}">
                    @error('code')<p class="errors" role="alert">{{ $message }}</p>@enderror
                    <button type="submit">{{ __('Use code') }}</button>
                </form>
            @endif
            <form method="post" action="{{ url('/order/'.$order->token.'/pay') }}">
                @csrf
                @if ($methods)
                    <fieldset>
                        <legend>{{ __('How should we send it?') }}</legend>
                        @foreach ($methods as $i => $method)
                            <label class="check"><input type="radio" name="method" value="{{ $method['name'] }}" @checked($i === 0)>
                                {{ \App\Support\Own::t($method['name']) }} — {{ $order->money($method['price']) }} · @if ($tax = $order->taxWith($method['price'])){{ \App\Support\Own::t(\App\Support\Tax::name()) }} {{ $order->money($tax) }} · @endif{{ __('Total: :total', ['total' => $order->money($left($order->subtotal - $order->discount + $method['price'] + $tax))]) }}</label>
                        @endforeach
                    </fieldset>
                @else
                    @php($tax = $order->taxWith(0))
                    @if ($tax)<p>{{ \App\Support\Own::t(\App\Support\Tax::name()) }}: {{ $order->money($tax) }}</p>@endif
                    <p class="price">{{ __('Total: :total', ['total' => $order->money($left($order->subtotal - $order->discount + $tax))]) }}</p>
                @endif
                @if ($free && ! $methods)
                    <button type="submit">{{ __('Finish, nothing to pay') }}</button>
                @else
                    <p class="note">{{ __('You will pay on PayPal and then come back here.') }}</p>
                    <button type="submit">{{ $offer ? __('Pay it all with PayPal') : __('Pay with PayPal') }}</button>
                    @if ($offer)
                        <button type="submit" name="how" value="parts">{{ __('Pay in :count monthly payments of :amount', ['count' => $offer['count'], 'amount' => $order->money($offer['amount'])]) }}</button>
                        <p class="note">{{ __('PayPal takes the first payment now and one each month after it, until all are paid.') }}</p>
                    @endif
                @endif
            </form>
            @unless ($order->enrolls() || $order->tuition())<p><a href="{{ url('/cart') }}">{{ __('Back to the cart') }}</a></p>@endunless
        @else
            <p class="price">{{ __('Total: :total', ['total' => $order->money($order->total)]) }}</p>
        @endif
    </div>
</x-templated>
