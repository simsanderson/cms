@php($user = auth()->user())
@php($mine = $user ? \App\Models\ProductReview::where('product_id', $product->id)->where('user_id', $user->id)->first() : null)
@php($may = $user && \App\Models\ProductReview::bought($user, $product))
@if ($reviews->isNotEmpty() || $may || $mine)
    <section class="card-box" id="reviews">
        <h2>{{ __('Reviews') }}</h2>
        @if ($reviews->isNotEmpty())<p class="note">{{ __(':average out of 5, from :count reviews', ['average' => number_format($reviews->avg('stars'), 1), 'count' => $reviews->count()]) }}</p>@endif
        @foreach ($reviews as $review)
            <div>
                <p><span aria-label="{{ __(':count out of 5 stars', ['count' => $review->stars]) }}">{{ str_repeat('★', $review->stars) }}{{ str_repeat('☆', 5 - $review->stars) }}</span> <strong>{{ \Illuminate\Support\Str::before($review->user->name, ' ') }}</strong> · {{ $review->created_at->translatedFormat('j F Y') }}</p>
                @if ($review->body)<p>{{ $review->body }}</p>@endif
            </div>
        @endforeach
        @if (session('reviewed'))<p class="sent" role="status">{{ __('Thank you. Your review shows once it has been looked at.') }}</p>@endif
        @if ($may)
            <form class="form" method="post" action="{{ url('/shop/'.$product->slug.'/review') }}">
                @csrf
                <label>{{ $mine ? __('Change your review') : __('Write a review') }}
                    <select name="stars" required>
                        @foreach ([5, 4, 3, 2, 1] as $stars)
                            <option value="{{ $stars }}" @selected(($mine->stars ?? 5) === $stars)>{{ str_repeat('★', $stars) }} {{ __(':count out of 5 stars', ['count' => $stars]) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('What you thought') }} <textarea name="body" rows="3" maxlength="2000">{{ old('body', $mine?->body) }}</textarea></label>
                <button type="submit">{{ __('Send') }}</button>
            </form>
        @endif
    </section>
@endif
