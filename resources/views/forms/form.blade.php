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
            @include('partials.questions', ['fields' => $form->fields, 'prefix' => $form->slug])
            @if ($form->payment)
                @php($money = $form->payment)
                @if ($money['type'] === 'choose')
                    <label for="{{ $form->slug }}-amount">{{ __('Amount') }} ({{ $money['currency'] }})</label>
                    <input id="{{ $form->slug }}-amount" type="number" name="amount" required inputmode="decimal" min="{{ $money['amount'] }}" max="100000"
                        step="{{ \App\Services\PayPal::decimals($money['currency']) ? '0.01' : '1' }}" value="{{ $mine ? old('amount') : (is_numeric(request()->query('amount')) ? request()->query('amount') : '') }}">
                @else
                    <p><strong>{{ __('Amount') }}: {{ $money['amount'] }} {{ $money['currency'] }}</strong></p>
                @endif
                <p class="note">{{ __('You will pay on PayPal and then come back here.') }}</p>
            @endif
            <button type="submit">{{ \App\Support\Own::t($form->button) ?: ($form->payment ? __('Pay with PayPal') : __('Send')) }}</button>
        </form>
    @endif
</div>
