<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A form on the public site, and what visitors send through it. */
class FormController extends Controller
{
    /** Quicker than this, after the form was shown, is not a person. */
    private const SECONDS = 3;

    public function show(string $slug)
    {
        return view('forms.show', ['form' => Form::where('slug', $slug)->where('open', true)->firstOrFail()]);
    }

    public function send(Request $request, string $slug)
    {
        $form = Form::where('slug', $slug)->where('open', true)->firstOrFail();
        $done = fn () => back()->with('form_sent', $form->slug)->withFragment('form-'.$form->slug);

        // A box no person can see: whatever fills it is told all went well.
        if (filled($request->input('hp_web'))) {
            return $done();
        }

        $rules = $names = [];

        foreach ($form->fields as $field) {
            $key = 'f.'.$field['key'];
            $names[$key] = $field['label'];
            $rules[$key] = array_merge(
                [$field['required'] ? ($field['type'] === 'checkbox' ? 'accepted' : 'required') : 'nullable'],
                match ($field['type']) {
                    'email' => ['string', 'email', 'max:254'],
                    'tel' => ['string', 'max:40', 'regex:/^[0-9+().\-\s]+$/'],
                    'textarea' => ['string', 'max:5000'],
                    'select' => [Rule::in($field['options'])],
                    'checkbox' => [],
                    default => ['string', 'max:500'],
                },
            );
        }

        $validator = Validator::make($request->all(), $rules, [], $names);

        $validator->after(function ($validator) use ($request) {
            try {
                $shown = (int) Crypt::decryptString((string) $request->input('hp_at'));
            } catch (DecryptException) {
                $shown = 0;
            }

            if ($shown === 0 || now()->timestamp - $shown < self::SECONDS) {
                $validator->errors()->add('form', __('That was very quick. Please send it again.'));
            }
        });

        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo(url()->previous().'#form-'.$form->slug);
        }

        $sent = $validator->validated()['f'] ?? [];
        $answers = collect($form->fields)->map(fn (array $field) => [
            'label' => $field['label'],
            'value' => $field['type'] === 'checkbox' ? (empty($sent[$field['key']]) ? __('No') : __('Yes')) : (string) ($sent[$field['key']] ?? ''),
        ])->all();

        $form->entries()->create(['answers' => $answers]);
        $this->tell($form, $answers);

        return $done();
    }

    /** After the visitor has their answer, so a slow mail server never keeps them waiting. */
    private function tell(Form $form, array $answers): void
    {
        $users = User::whereIn('id', $form->notify)->get()->filter(fn (User $user) => Gate::forUser($user)->allows('content'));

        if ($users->isEmpty()) {
            return;
        }

        $body = Str::limit(collect($answers)->map(fn ($answer) => $answer['label'].': '.$answer['value'])->implode("\n"), 600);
        $url = url("/admin/forms/{$form->id}/entries");

        dispatch(function () use ($users, $form, $body, $url) {
            // In the site's own language, not whichever the visitor was reading.
            app()->setLocale(config('app.fallback_locale'));
            app(Notifier::class)->send($users, __('New entry: :form', ['form' => $form->name]), $body, $url);
        })->afterResponse();
    }
}
