@php($schema = $chosen && $event->published ? ['@type' => 'Event', 'name' => $event->shown('title'), 'startDate' => $event->all_day ? $chosen->date : $chosen->start->toIso8601String(), 'endDate' => $chosen->end ? ($event->all_day ? $chosen->end->toDateString() : $chosen->end->toIso8601String()) : null,
    'location' => $event->place || $event->address ? ['@type' => 'Place', 'name' => $event->place ?: $event->address, 'address' => $event->address ?: $event->place] : ($event->online_url ? ['@type' => 'VirtualLocation', 'url' => $event->online_url] : null),
    'image' => $event->image && $event->image->disk !== 'local' ? url($event->image->url) : null] : null)
<x-templated :schema="$schema" :edit="'/admin/events/'.$event->id.'/edit'" type="event" :title="$event->shown('title')">
    <div class="event-page">
    <p class="all-events"><a href="{{ url('/events') }}">&#171; {{ __('All events') }}</a></p>
    @if (session('left'))<p class="sent" role="status">{{ __('Your sign-up is cancelled.') }}</p>@endif
    @php($registration = $chosen && $event->published && $event->form_id ? \App\Models\Form::where('open', true)->find($event->form_id) : null)
    @if ($chosen)
        <p><span class="event-when">{{ $event->when($chosen) }}</span> <a href="{{ url('/events/'.$event->slug.'/calendar?date='.$chosen->date) }}">{{ __('Add to my calendar') }}</a></p>
    @else
        <p class="note">{{ __('This event is over.') }}</p>
    @endif
    @if ($event->image)<p class="event-flyer"><img src="{{ $event->image->url }}" alt="{{ $event->image->alt }}"></p>@endif
    @if ($registration || ($event->signup && $event->published && $open))
        <p class="event-jump"><a href="#{{ $registration ? 'register' : 'signup' }}">↓ {{ __('Register below') }} ↓</a></p>
    @endif
    @if ($event->place || $event->address)
        <p>{{ $event->place }}@if ($event->place && $event->address)<br>@endif{{ $event->address }}
            @if ($event->address) · <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($event->address) }}" target="_blank" rel="noopener noreferrer">{{ __('Map') }}</a>@endif</p>
    @endif
    @if ($event->online_url)<p><a href="{{ $event->online_url }}" target="_blank" rel="noopener noreferrer">{{ __('Join online') }}</a></p>@endif
    {!! \App\Support\Html::clean($event->shown('body')) !!}
    @if ($event->repeats && count($dates) > 1)
        <h2>{{ __('Coming dates') }}</h2>
        <ul>
            @foreach ($dates as $one)
                <li><a href="{{ url('/events/'.$event->slug.'?date='.$one->date) }}" @if ($chosen && $one->date === $chosen->date) aria-current="date" @endif>{{ $event->when($one) }}</a></li>
            @endforeach
        </ul>
    @endif
    @if ($registration)
        <section class="event-register" id="register">
            <h2>{{ \App\Support\Own::t($registration->name) }}</h2>
            @include('forms.form', ['form' => $registration])
        </section>
    @endif
    @if ($event->signup && $event->published && $open)
        <div class="form event-register" id="signup">
            <h2>{{ __('Sign up') }}</h2>
            @if (session('signed'))<p class="sent" role="status">{{ session('signed') === 'waiting' ? __('That date is full. You are on the waiting list, and we will tell you if a place opens.') : __('You are signed up. A confirmation has been sent to you.') }}</p>@endif
            @if ($errors->any())<p class="errors" role="alert">{{ $errors->first() }}</p>@endif
            @foreach ($mine as $one)
                <p>{{ $one->waiting ? __('You are on the waiting list for :date.', ['date' => $one->starts_at->copy()->setTimezone($event->timezone)->translatedFormat('l, j F')]) : __('You are down for :date.', ['date' => $one->starts_at->copy()->setTimezone($event->timezone)->translatedFormat('l, j F')]) }} <a href="{{ url('/events/signup/'.$one->token) }}">{{ __('Cancel your sign-up') }}</a></p>
            @endforeach
            <form method="post" action="{{ url('/events/'.$event->slug.'/signup') }}">
                @csrf
                <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
                @if (count($open) > 1)
                    <label>{{ __('Date') }}
                        <select name="date">
                            @foreach ($open as $one)
                                <option value="{{ $one->date }}" @selected(old('date', $chosen?->date) === $one->date)>{{ $one->start->translatedFormat('l, j F') }}@if ($left($one) !== null) · {{ $left($one) ? __('Places left: :count', ['count' => $left($one)]) : __('Full: join the waiting list') }}@endif</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <input type="hidden" name="date" value="{{ $open[0]->date }}">
                    @if ($left($open[0]) !== null)<p class="note">{{ $left($open[0]) ? __('Places left: :count', ['count' => $left($open[0])]) : __('Full: join the waiting list') }}</p>@endif
                @endif
                @guest
                    <label>{{ __('Name') }} <input type="text" name="name" value="{{ old('name') }}" required maxlength="150" autocomplete="name"></label>
                    <label>{{ __('Email') }} <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"></label>
                @endguest
                <label>{{ __('How many are coming') }} <input type="number" name="people" value="{{ old('people', 1) }}" min="1" max="{{ $event->party }}" required></label>
                <label>{{ __('Anything we should know') }} <textarea name="note" rows="2" maxlength="1000">{{ old('note') }}</textarea></label>
                <x-captcha />
                <button type="submit">{{ __('Sign up') }}</button>
            </form>
        </div>
    @endif
    </div>
</x-templated>
