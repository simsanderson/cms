<x-templated type="account" :title="__('My account')">
    @include('courses.styles')
    @include('account-styles')
    <div class="form account">
        <div class="account-who">
            @include('avatar')
            <p><strong>{{ $user->name }}</strong><span>{{ $user->email }}</span>
                @if ($user->number)<span>{{ __('Your member number') }}: <b>{{ $user->number }}</b></span>@endif</p>
        </div>
        <div class="account-cards">
        @if ($courses->isNotEmpty() || $anyCourses)
            <section class="card-box" id="courses">
            <h2>{{ __('My courses') }}</h2>
            @if ($courses->isNotEmpty())
                <ul class="cart">
                    @foreach ($courses as $one)
                        <li>
                            <span class="cart-what"><a href="{{ url('/courses/'.$one->course->slug) }}">{{ $one->course->shown('title') }}</a></span>
                            @if ($one->progress->started)<span>{{ $one->progress->complete ? __('Completed') : __(':done of :total lessons', ['done' => $one->progress->done, 'total' => $one->progress->of]) }}</span>@endif
                            @if ($one->ends)<span>{{ __('Open until :date', ['date' => $one->ends->translatedFormat('j F Y')]) }}</span>@endif
                            @if ($one->progress->started)@include('courses.bar', ['progress' => $one->progress])@endif
                            @if ($one->lesson)<a class="account-go" href="{{ url('/courses/'.$one->course->slug.'/'.$one->lesson->id) }}">{{ __('Continue') }}: {{ $one->lesson->shown('title') }}</a>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
            <p><a class="account-go quiet" href="{{ url('/courses') }}">{{ __('All courses') }}</a></p>
            </section>
        @endif
        @if ($programs->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('My programs') }}</h2>
            <ul class="cart">
                @foreach ($programs as $one)
                    <li>
                        <span class="cart-what"><a href="{{ url('/programs/'.$one->program->slug) }}">{{ $one->program->shown('title') }}</a></span>
                        @if ($one->finished)<span>{{ __('Finished') }}</span>@endif
                        @if ($one->ends)<span>{{ __('Open until :date', ['date' => $one->ends->translatedFormat('j F Y')]) }}</span>@endif
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
        @if ($hasVideos || $subscriptions->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('Video library') }}</h2>
            @if (session('stopped'))<p class="sent" role="status">{{ __('Your subscription has stopped. You will not be charged again.') }}</p>@endif
            @error('library')<p class="errors" role="alert">{{ $message }}</p>@enderror
            @foreach ($subscriptions as $one)
                <p>{{ $one->terms() }} · {{ $one->statusLabel() }}@if ($one->charging() && $one->next_at) · {{ __('Next on :date', ['date' => $one->next_at->translatedFormat('j F Y')]) }}@endif
                    @if ($one->charging()) <a href="{{ url('/library/cancel') }}">{{ __('Stop my subscription') }}</a>@endif</p>
            @endforeach
            <p><a class="account-go" href="{{ url('/library') }}">{{ $library->open ? __('Watch the video library') : __('See the video library') }}</a></p>
            </section>
        @endif
        @if ($memberships->isNotEmpty() || $canJoin)
            <section class="card-box">
            <h2>{{ __('My membership') }}</h2>
            <ul class="cart">
                @foreach ($memberships as $one)
                    <li>
                        <span class="cart-what">{{ \App\Support\Own::t($one->memberLevel->name) }}</span>
                        @if ($one->ends_at)<span>{{ __('Open until :date', ['date' => $one->ends_at->translatedFormat('j F Y')]) }}</span>@endif
                    </li>
                @endforeach
            </ul>
            @if ($canJoin)<p><a href="{{ url('/membership') }}">{{ $memberships->isEmpty() ? __('See memberships') : __('Renew or change') }}</a></p>@endif
            </section>
        @endif
        @if ($repeating->isNotEmpty() || session('repeating_said'))
            <section class="card-box">
            <h2>{{ __('Repeating payments') }}</h2>
            @if (session('repeating_said'))<p class="sent" role="status">{{ session('repeating_said') }}</p>@endif
            <ul class="cart">
                @foreach ($repeating as $one)
                    <li>
                        <span class="cart-what">{{ \App\Support\Own::t($one->form->name) }}</span>
                        <span>{{ $one->payment['amount'] }} {{ $one->payment['currency'] }} {{ $one->every() }}</span>
                        <a href="{{ url('/account/repeating/'.$one->id) }}">{{ __('Stop taking payments') }}</a>
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
        @if ($coming->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('My events') }}</h2>
            <ul class="cart">
                @foreach ($coming as $one)
                    <li>
                        <span class="cart-what"><a href="{{ url('/events/'.$one->event->slug) }}">{{ $one->event->shown('title') }}</a></span>
                        <span>{{ $one->starts_at->copy()->setTimezone($one->event->timezone)->translatedFormat('j F Y') }}@if ($one->waiting) · {{ __('On the waiting list') }}@endif</span>
                        <a href="{{ url('/events/signup/'.$one->token) }}">{{ __('Cancel your sign-up') }}</a>
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
        @if ($work->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('My assignments and tests') }}</h2>
            <ul class="cart">
                @foreach ($work as $one)
                    <li>
                        <span class="cart-what"><a href="{{ url('/courses/'.$one->work->course->slug.'/work/'.$one->work_id) }}">{{ $one->work->shown('title') }}</a></span>
                        <span>{{ $one->statusLabel() }}@if ($one->score !== null) · {{ $one->score }}%@endif</span>
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
        @if ($applications->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('My applications') }}</h2>
            <ul class="cart">
                @foreach ($applications as $one)
                    <li>
                        <span class="cart-what"><a href="{{ url(($one->course ? '/courses/' : '/programs/').$one->what()->slug) }}">{{ $one->what()->shown('title') }}</a></span>
                        <span>{{ $one->statusLabel() }}</span>
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
        @if ($certificates->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('My certificates') }}</h2>
            <ul class="cart">
                @foreach ($certificates as $one)
                    <li>
                        <span class="cart-what"><a href="{{ $one->url() }}">{{ $one->shownTitle() }}</a></span>
                        <span>{{ $one->issued_at->translatedFormat('j F Y') }}</span>
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
        @if ($plans->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('My payments') }}</h2>
            <ul class="cart">
                @foreach ($plans as $plan)
                    <li>
                        <span class="cart-what"><a href="{{ url('/order/'.$plan->order->token) }}">{{ $plan->order->items->first()?->title }}</a></span>
                        <span>{{ $plan->progress() }}</span>
                        <span>{{ $plan->statusLabel() }}</span>
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
        @if ($downloads->isNotEmpty())
            <section class="card-box">
            <h2>{{ __('My downloads') }}</h2>
            <ul class="cart">
                @foreach ($downloads as $item)
                    <li>
                        <span class="cart-what">{{ $item->label() }}</span>
                        <a href="{{ url('/order/'.$item->order->token.'/file/'.$item->id) }}" aria-label="{{ __('Download') }}: {{ $item->label() }}">{{ __('Download') }}</a>
                    </li>
                @endforeach
            </ul>
            </section>
        @endif
            @if (\App\Services\Academy::on())@include('academy.account')@endif
            <section class="card-box" id="orders">
        <h2>{{ __('My orders') }}</h2>
        @if ($orders->isEmpty())
            <p>{{ __('You have not ordered anything yet.') }}</p>
        @else
            <ul class="cart">
                @foreach ($orders as $order)
                    <li>
                        <span class="cart-what"><a href="{{ url('/order/'.$order->token) }}">{{ __('Order :number', ['number' => $order->number()]) }}</a> · {{ $order->created_at->translatedFormat('j F Y') }}</span>
                        <span>{{ $order->statusLabel() }}</span>
                        <span>{{ $order->money($order->total) }}</span>
                    </li>
                @endforeach
            </ul>
            {{ $orders->links() }}
        @endif
            </section>
            <section class="card-box" id="picture">
        <h2>{{ __('My details') }}</h2>
        @if (session('picture'))<p class="sent" role="status">{{ session('picture') }}</p>@endif
        @error('picture')<p class="errors" role="alert">{{ $message }}</p>@enderror
        <div class="my-picture">
            <form method="post" action="{{ url('/account/picture') }}" enctype="multipart/form-data">
                @csrf
                <label>{{ __('Your picture') }} <input type="file" name="picture" accept="image/jpeg,image/png,image/webp" required></label>
                <button type="submit">{{ __('Save picture') }}</button>
            </form>
            @if ($user->avatar)
                <form method="post" action="{{ url('/account/picture') }}">@csrf @method('DELETE')<button type="submit">{{ __('Remove picture') }}</button></form>
            @endif
        </div>
        <p><a class="account-go quiet" href="{{ url('/admin/profile') }}">{{ __('Password, two-step sign-in and notices') }}</a></p>
            </section>
            @if (\App\Support\Community::directory())
            <section class="card-box" id="directory">
        <h2>{{ __('Member directory') }}</h2>
        @if (session('listing_saved'))<p class="sent" role="status">{{ __('Saved') }}</p>@endif
        <form class="form" method="post" action="{{ url('/account/listing') }}">
            @csrf
            <label class="check"><input type="checkbox" name="listed" value="1" @checked($user->listed)> {{ __('List me, with my name and picture') }}</label>
            <label class="check"><input type="checkbox" name="listed_email" value="1" @checked($user->listed_email)> {{ __('Show my email address too') }}</label>
            <label>{{ __('A few words about you') }} <textarea name="about" rows="2" maxlength="500">{{ $user->about }}</textarea></label>
            <button type="submit">{{ __('Save') }}</button>
        </form>
        <p><a href="{{ url('/member-directory') }}">{{ __('See the directory') }}</a></p>
            </section>
            @endif
            <section class="card-box" id="my-data">
        <h2>{{ __('My information') }}</h2>
        @if (\App\Services\Money\Report::donations($user, now()->year)->isNotEmpty() || \App\Services\Money\Report::donations($user, now()->year - 1)->isNotEmpty())
            <p>{{ __('My donations') }}: <a href="{{ url('/account/donations?year=' . now()->year) }}">{{ now()->year }}</a> · <a href="{{ url('/account/donations?year=' . (now()->year - 1)) }}">{{ now()->year - 1 }}</a></p>
        @endif
        <p><a href="{{ url('/account/data') }}">{{ __('Download what this site holds about me') }}</a></p>
        @if (session('removal_asked') || $user->removal_asked_at)
            <p class="sent" role="status">{{ __('You asked for your account to be removed. Staff have been told.') }}</p>
        @else
            <p><a href="{{ url('/account/removal') }}">{{ __('Ask for my account to be removed') }}</a></p>
        @endif
            </section>
            <section class="card-box">
        <h2>{{ __('Notifications') }}</h2>
        {{-- Whether this device gets them is something only the browser knows, so the script says which line to show. --}}
        <p data-push="on" hidden>{{ __('Notifications are on for this device.') }}</p>
        <p data-push="off" hidden>{{ __('Notifications are off for this device.') }}</p>
        <p data-push="blocked" hidden>{{ __('Notifications are blocked for this site. Allow them in your browser settings for this site.') }}</p>
        <p data-push="unsupported" hidden>{{ __('This browser cannot receive notifications.') }}</p>
        <button type="button" data-push="off" data-turn="turnOn" hidden>{{ __('Turn on for this device') }}</button>
        <button type="button" data-push="on" data-turn="turnOff" hidden>{{ __('Turn off for this device') }}</button>
            </section>
        </div>
    </div>
    <script>
        (() => {
            const show = () => window.cmsPush?.state().then((state) => document.querySelectorAll('[data-push]').forEach((el) => { el.hidden = el.dataset.push !== state; }));
            document.querySelectorAll('[data-turn]').forEach((button) => button.addEventListener('click', () => window.cmsPush[button.dataset.turn]()));
            window.addEventListener('cms-push-changed', show);
            show();
        })();
    </script>
</x-templated>
