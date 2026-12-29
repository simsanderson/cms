@php($mine = old('_form') === $form->slug)
<div class="form" id="form-{{ $form->slug }}">
    @if (session('form_sent') === $form->slug)
        <p class="sent" role="status">{{ \App\Support\Own::t($form->thanks) ?: __('Thank you. Your message has been sent.') }}</p>
    @else
        <form method="post" action="{{ url('/form/' . $form->slug) }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="_form" value="{{ $form->slug }}">
            <input type="hidden" name="hp_at" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) now()->timestamp) }}">
            <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
            @if ($mine && $errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @include('partials.questions', ['fields' => $form->fields, 'prefix' => $form->slug, 'priced' => ($form->payment['type'] ?? null) === 'count' ? $form->payment['currency'] : null])
            @if ($form->payment)
                @php($money = $form->payment)
                @if ($money['type'] === 'choose')
                    <label for="{{ $form->slug }}-amount">{{ __('Amount') }} ({{ $money['currency'] }})</label>
                    <input id="{{ $form->slug }}-amount" type="number" name="amount" required inputmode="decimal" min="{{ $money['amount'] }}" max="100000"
                        step="{{ \App\Services\PayPal::decimals($money['currency']) ? '0.01' : '1' }}" value="{{ $mine ? old('amount') : (is_numeric(request()->query('amount')) ? request()->query('amount') : '') }}">
                @elseif ($money['type'] === 'count')
                    <p><strong>{{ __('Total') }}: <output data-total>0.00</output> {{ $money['currency'] }}</strong></p>
                @else
                    <p><strong>{{ __('Amount') }}: {{ $money['amount'] }} {{ $money['currency'] }}</strong></p>
                @endif
                @php($online = app(\App\Services\PayPal::class)->configured())
                @if (! empty($money['later']) && $online)
                    <label class="check"><input type="radio" name="when" value="now" @checked(! $mine || old('when') !== 'later')> {{ __('Pay now with PayPal') }}</label>
                    <label class="check"><input type="radio" name="when" value="later" @checked($mine && old('when') === 'later')> {{ __('Pay later') }}</label>
                @elseif (! empty($money['later']))
                    <p class="note">{{ __('Payment is made later.') }}</p>
                @else
                    <p class="note">{{ __('You will pay on PayPal and then come back here.') }}</p>
                @endif
            @endif
            <button type="submit">{{ \App\Support\Own::t($form->button) ?: ($form->payment && empty($form->payment['later']) ? __('Pay with PayPal') : __('Send')) }}</button>
        </form>
        @if (($form->payment['type'] ?? null) === 'count')
            <script>
            (() => {
                const form = document.querySelector('#form-{{ $form->slug }} form');
                const add = () => { form.querySelector('[data-total]').textContent = [...form.querySelectorAll('[data-price]')].reduce((sum, input) => sum + input.dataset.price * (parseInt(input.value, 10) || 0), 0).toFixed(2); };
                form.addEventListener('input', add);
                add();
            })();
            </script>
        @endif
    @endif
</div>
