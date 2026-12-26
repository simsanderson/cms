@php($mine = old('_form') === $form->slug)
<div class="form" id="form-{{ $form->slug }}">
    @if (session('form_sent') === $form->slug)
        <p class="sent" role="status">{{ $form->thanks ?: __('Thank you. Your message has been sent.') }}</p>
    @else
        <form method="post" action="{{ url('/form/' . $form->slug) }}">
            @csrf
            <input type="hidden" name="_form" value="{{ $form->slug }}">
            <input type="hidden" name="hp_at" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) now()->timestamp) }}">
            <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
            @if ($mine && $errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @foreach ($form->fields as $field)
                @php($id = $form->slug . '-' . $field['key'])
                @php($name = 'f[' . $field['key'] . ']')
                @php($value = $mine ? old('f.' . $field['key']) : null)
                @if ($field['type'] === 'checkbox')
                    <label class="check"><input type="checkbox" name="{{ $name }}" value="1" @checked($value) @required($field['required'])> {{ $field['label'] }}</label>
                @else
                    <label for="{{ $id }}">{{ $field['label'] }}@if ($field['required']) <span aria-hidden="true">*</span>@endif</label>
                    @if ($field['type'] === 'textarea')
                        <textarea id="{{ $id }}" name="{{ $name }}" rows="5" maxlength="5000" @required($field['required'])>{{ $value }}</textarea>
                    @elseif ($field['type'] === 'select')
                        <select id="{{ $id }}" name="{{ $name }}" @required($field['required'])>
                            <option value="">{{ __('Choose') }}</option>
                            @foreach ($field['options'] as $option)
                                <option @selected($value === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    @else
                        <input id="{{ $id }}" type="{{ $field['type'] }}" name="{{ $name }}" value="{{ $value }}" maxlength="500" @required($field['required'])
                            @if ($field['type'] === 'email') autocomplete="email" @elseif ($field['type'] === 'tel') autocomplete="tel" @endif>
                    @endif
                @endif
            @endforeach
            <button type="submit">{{ $form->button ?: __('Send') }}</button>
        </form>
    @endif
</div>
