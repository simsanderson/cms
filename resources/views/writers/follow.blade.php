<div class="form" id="follow">
    @if (session('asked'))<p class="sent" role="status">{{ __('Check your email and open the link to start following.') }}</p>@endif
    @if (session('followed'))<p class="sent" role="status">{{ __('You are now following.') }}</p>@endif
    @if (session('left'))<p class="sent" role="status">{{ __('You have stopped following.') }}</p>@endif
    @if ($following)
        <p>{{ __('You follow this by email.') }}</p>
        <form method="post" action="{{ url('/blogs/'.$blog->slug.'/unfollow') }}">@csrf<button type="submit">{{ __('Stop following') }}</button></form>
    @else
        <form method="post" action="{{ url('/blogs/'.$blog->slug.'/follow') }}">
            @csrf
            <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
            @if ($errors->has('email'))<p class="errors" role="alert">{{ $errors->first('email') }}</p>@endif
            @guest<label>{{ __('Email') }} <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"></label>@endguest
            <x-captcha />
            <button type="submit">{{ __('Follow by email') }}</button>
        </form>
    @endif
</div>
