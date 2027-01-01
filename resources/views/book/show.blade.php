<x-site :title="\App\Support\Own::t($type->name)">
    <h1>{{ \App\Support\Own::t($type->name) }}</h1>
    <p class="note">{{ __(':count minutes', ['count' => $type->minutes]) }}@if ($type->place) · {{ $type->place }}@endif · {{ __('Times are in :zone', ['zone' => str_replace('_', ' ', $type->timezone)]) }}</p>
    @if ($type->description)<p>{{ \App\Support\Own::t($type->description) }}</p>@endif
    @if (session('booked'))<p class="sent" role="status">{{ __('Your time is booked. A confirmation has been sent to you.') }}</p>@endif
    @if (session('cancelled'))<p class="sent" role="status">{{ __('Your appointment is cancelled.') }}</p>@endif
    <div class="form">
        @if ($errors->any())<p class="errors" role="alert">{{ $errors->first() }}</p>@endif
        @if ($days->isEmpty())
            <p>{{ __('There are no open times just now.') }}</p>
        @else
            <form method="get" action="{{ url('/book/'.$type->slug) }}">
                <label>{{ __('Day') }}
                    <select name="day" onchange="this.form.submit()">
                        @foreach ($days as $date => $times)
                            <option value="{{ $date }}" @selected($date === $day)>{{ $times->first()->translatedFormat('l, j F') }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button type="submit">{{ __('Show') }}</button></noscript>
            </form>
            <form method="post" action="{{ url('/book/'.$type->slug) }}">
                @csrf
                <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
                <fieldset class="times">
                    <legend>{{ __('Time') }}</legend>
                    @foreach ($days[$day] as $start)
                        <label class="check"><input type="radio" name="at" value="{{ $start->getTimestamp() }}" required @checked((int) old('at') === $start->getTimestamp())> {{ $start->translatedFormat('g:i a') }}</label>
                    @endforeach
                </fieldset>
                @guest
                    <label>{{ __('Name') }} <input type="text" name="name" value="{{ old('name') }}" required maxlength="150" autocomplete="name"></label>
                    <label>{{ __('Email') }} <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"></label>
                @endguest
                <label>{{ __('Phone') }} <input type="tel" name="phone" value="{{ old('phone') }}" maxlength="50" autocomplete="tel"></label>
                <label>{{ __('Anything we should know') }} <textarea name="note" rows="2" maxlength="1000">{{ old('note') }}</textarea></label>
                <x-captcha />
                <button type="submit">{{ __('Book this time') }}</button>
            </form>
        @endif
    </div>
</x-site>
<style>
    .form fieldset.times { display: flex; flex-wrap: wrap; gap: var(--space-2); border: 0; padding: 0; }
    .form fieldset.times label { border: 1px solid var(--color-line); border-radius: var(--corner-small); padding: .4rem .8rem; margin: 0; width: auto; cursor: pointer; }
    .form fieldset.times label:has(:checked) { border-color: var(--color-accent); box-shadow: inset 0 0 0 1px var(--color-accent); }
</style>
