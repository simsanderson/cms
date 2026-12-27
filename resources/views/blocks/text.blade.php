@if ($editing)<div{{ $at('html') }} data-rich>{!! \App\Support\Html::clean($p['html']) !!}</div>@else{!! \App\Models\Form::place(\App\Support\Html::clean($p['html'])) !!}@endif
