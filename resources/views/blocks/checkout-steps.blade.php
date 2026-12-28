<ol class="checkout-steps">
    @foreach ([__('Cart'), __('Your details'), __('Done')] as $i => $name)
        <li @if ($i + 1 === $step) aria-current="step" @endif><span>{{ $i + 1 }}</span> {{ $name }}</li>
    @endforeach
</ol>
