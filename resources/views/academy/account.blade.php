@php($places = \App\Models\Registration::with(['schoolClass.course', 'schoolClass.term'])->where('user_id', auth()->id())->whereIn('status', ['registered', 'waiting'])->get()
    ->filter(fn ($one) => $one->schoolClass->term->ends_on->gte(\App\Support\Today::date()))->sortBy(fn ($one) => [$one->schoolClass->term->starts_on->timestamp, mb_strtolower($one->schoolClass->name())]))
@php($came = \Illuminate\Support\Facades\DB::table('academy_attendance')->where('user_id', auth()->id())->whereIn('class_id', $places->pluck('class_id'))->get()->groupBy('class_id'))
<section class="card-box" id="classes">
    <h2>{{ __('My classes') }}</h2>
    @forelse ($places as $place)
        <p>
            <a href="{{ url('/academy#class-'.$place->class_id) }}">{{ $place->schoolClass->name() }}</a><br>
            <span class="note">{{ implode(' · ', array_filter([$place->schoolClass->term->name, $place->schoolClass->when(), $place->status === 'waiting' ? $place->statusLabel() : null])) }}</span>
            @if ($marks = $came->get($place->class_id))<br><span class="note">{{ __('Came :came, missed :missed', ['came' => $marks->whereIn('state', ['present', 'late'])->count(), 'missed' => $marks->where('state', 'absent')->count()]) }}</span>@endif
        </p>
    @empty
        <p>{{ __('You are not registered for any class.') }}</p>
    @endforelse
    @foreach (\App\Models\DormAssignment::with(['room', 'term'])->where('user_id', auth()->id())->whereIn('term_id', \App\Models\Term::current()->select('id'))->get() as $bed)
        <p>{{ __('My room') }}: {{ __(':room, bed :bed', ['room' => $bed->room->label(), 'bed' => $bed->bed]) }} <span class="note">· {{ $bed->term->name }}</span></p>
    @endforeach
    <p><a class="account-go" href="{{ url('/academy') }}">{{ __('Register for classes') }}</a> <a class="account-go quiet" href="{{ url('/academy/grades') }}">{{ __('My grades') }}</a> <a class="account-go quiet" href="{{ url('/academy/account') }}">{{ __('My tuition') }}@if ($owe = \App\Services\Tuition::due(auth()->id())) · {{ \App\Support\Money::show($owe) }}@endif</a></p>
</section>
