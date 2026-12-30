<div class="asks">
@foreach ($fields as $field)
    @if ($field['type'] === 'heading')
        <h3 class="ask">{{ \App\Support\Own::t($field['label']) }}</h3>
        @continue
    @endif
    <div class="ask {{ $field['width'] ?? '' }}">
    @php($id = $prefix . '-' . $field['key'])
    @php($name = 'f[' . $field['key'] . ']')
    @php($value = $mine ? old('f.' . $field['key']) : ($kept[$field['key']] ?? null))
    @if ($field['type'] === 'checkbox')
        <label class="check"><input type="checkbox" name="{{ $name }}" value="1" @checked($value) @required($field['required'])> {{ \App\Support\Own::t($field['label']) }}</label>
    @else
        <label for="{{ $id }}">{{ \App\Support\Own::t($field['label']) }}@if (! empty($field['price']) && ! empty($priced)) — {{ __(':price each', ['price' => number_format($field['price'], 2).' '.$priced]) }}@endif @if ($field['required']) <span aria-hidden="true">*</span>@endif</label>
        @if ($field['type'] === 'textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="5" maxlength="5000" @required($field['required'])>{{ $value }}</textarea>
        @elseif ($field['type'] === 'select')
            <select id="{{ $id }}" name="{{ $name }}" @required($field['required'])>
                <option value="">{{ __('Choose') }}</option>
                @foreach ($field['options'] as $option)
                    {{-- What is kept stays as the site wrote it, whatever language it was read in. --}}
                    <option value="{{ $option }}" @selected($value === $option)>{{ \App\Support\Own::t($option) }}</option>
                @endforeach
            </select>
        @elseif ($field['type'] === 'number')
            <input id="{{ $id }}" type="number" name="{{ $name }}" value="{{ $value }}" min="0" max="1000" step="1" inputmode="numeric" @required($field['required'])
                @if (! empty($field['price'])) data-price="{{ $field['price'] }}" @endif>
        @elseif ($field['type'] === 'file')
            <input id="{{ $id }}" type="file" name="{{ $name }}" accept=".{{ implode(',.', \App\Support\Uploads::KINDS) }}" @required($field['required'])>
            <p class="note">{{ __('A document or picture, up to :size MB.', ['size' => intdiv(\App\Support\Uploads::limit(), 1024)]) }}</p>
        @else
            <input id="{{ $id }}" type="{{ $field['type'] }}" name="{{ $name }}" value="{{ $value }}" maxlength="500" @required($field['required'])
                @if ($field['type'] === 'email') autocomplete="email" @elseif ($field['type'] === 'tel') autocomplete="tel" @endif>
        @endif
    @endif
    </div>
@endforeach
</div>
