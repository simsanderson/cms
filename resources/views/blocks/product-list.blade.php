@if ($products)
    @if ($total > 1 || $search !== '')
        <form class="shop-find" method="get" action="{{ url('shop') }}" role="search">
            @if ($category)<input type="hidden" name="category" value="{{ $category }}">@endif
            <input type="search" name="q" value="{{ $search }}" maxlength="80" placeholder="{{ __('Search the shop') }}" aria-label="{{ __('Search the shop') }}">
            <select name="sort" aria-label="{{ __('Sort by') }}" onchange="this.form.submit()">
                @foreach (['new' => __('Newest first'), 'name' => __('Name'), 'low' => __('Price: low to high'), 'high' => __('Price: high to low')] as $key => $label)
                    <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit">{{ __('Search') }}</button>
        </form>
    @endif
    @if ($tiles ?? [])
        <ul class="shop-categories">
            @foreach ($tiles as $tile)
                <li><a href="{{ url('shop').'?'.http_build_query(['category' => $tile['name']]) }}">
                    @if ($tile['picture'])<img src="{{ $tile['picture'] }}" alt="" loading="lazy">@endif
                    <span>{{ \App\Support\Own::t($tile['name']) }} ({{ $tile['count'] }})</span>
                </a></li>
            @endforeach
        </ul>
        <p class="shop-every"><a href="{{ url('shop?all=1') }}">{{ __('See every product') }} ({{ $total }})</a></p>
    @elseif (count($categories) > 0)
        @php($to = fn (?string $one) => url('shop').(($with = http_build_query(array_filter(['category' => $one, 'q' => $search, 'sort' => $sort === 'new' ? null : $sort]) ?: (($byCategory ?? false) && $one === null ? ['all' => 1] : []))) === '' ? '' : '?'.$with))
        <nav class="shop-filter" aria-label="{{ __('Category') }}">
            @if ($byCategory ?? false)<a href="{{ url('shop') }}">{{ __('Categories') }}</a>@endif
            <a href="{{ $to(null) }}" @if (! $category) aria-current="page" @endif>{{ __('All') }} <span>{{ $total }}</span></a>
            @foreach ($categories as $one => $count)
                <a href="{{ $to((string) $one) }}" @if ($category === (string) $one) aria-current="page" @endif>{{ \App\Support\Own::t((string) $one) }} <span>{{ $count }}</span></a>
            @endforeach
        </nav>
    @endif
    @if ($tiles ?? [])
    @elseif ($products->count())
        <ul class="shop products">
            @foreach ($products as $product)
                @include('shop.card')
            @endforeach
        </ul>
        {{ $products->links('pagination') }}
    @else
        <p>{{ $search !== '' ? __('Nothing matches that.') : __('Nothing is for sale yet.') }}</p>
    @endif
@endif
