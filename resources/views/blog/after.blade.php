@php($related = $post->exists ? \App\Models\Post::for(auth()->user())->whereKeyNot($post->id)->with('image')
    ->orderByRaw('case when section_id = ? then 0 else 1 end', [$post->section_id ?? 0])->latest('published_at')->latest('id')->limit(3)->get() : collect())
@if ($related->isNotEmpty())
    <section class="card-box related">
        <h2>{{ __('Read next') }}</h2>
        <ul>
            @foreach ($related as $one)
                <li><a href="{{ url('/blog/'.$one->slug) }}">{{ $one->shown('title') }}</a>@if ($one->published_at) <span class="note">{{ $one->published_at->translatedFormat('j F Y') }}</span>@endif</li>
            @endforeach
        </ul>
    </section>
@endif
@if (\App\Support\Community::comments() && $post->isOut())
    @php($comments = \App\Models\Comment::where('post_id', $post->id)->where('approved', true)->oldest('id')->get())
    <section class="card-box" id="comments">
        <h2>{{ __('Comments') }}</h2>
        @foreach ($comments as $comment)
            <div>
                <p><strong>{{ $comment->name }}</strong> · <span class="note">{{ $comment->created_at->translatedFormat('j F Y') }}</span></p>
                <p style="white-space: pre-line">{{ $comment->body }}</p>
            </div>
        @endforeach
        @if (session('commented'))<p class="sent" role="status">{{ __('Thank you. Your comment shows once it has been looked at.') }}</p>@endif
        @if (auth()->check() || \App\Support\Community::guests())
            <form class="form" method="post" action="{{ url('/blog/'.$post->slug.'/comment') }}">
                @csrf
                <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
                @if ($errors->any())<p class="errors" role="alert">{{ $errors->first() }}</p>@endif
                @guest
                    <label>{{ __('Name') }} <input type="text" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name"></label>
                    <label>{{ __('Email') }} <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"></label>
                @endguest
                <label>{{ __('Comment') }} <textarea name="body" rows="4" required maxlength="3000">{{ old('body') }}</textarea></label>
                <x-captcha />
                <button type="submit">{{ __('Send') }}</button>
            </form>
        @else
            <p><a href="{{ url('/login') }}">{{ __('Sign in to comment.') }}</a></p>
        @endif
    </section>
@endif
