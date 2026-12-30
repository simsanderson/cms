<?php

namespace App\Http\Controllers\Admin;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Program;
use App\Models\User;
use App\Services\Certificates;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Every certificate given, to correct, withdraw or give by hand. */
class CertificatesController extends ListController
{
    protected array $sortable = ['id', 'name'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected array $searchable = ['name', 'title', 'code'];

    protected function title(): string
    {
        return __('Certificates');
    }

    protected function query(Request $request): Builder
    {
        return Certificate::query();
    }

    protected function columns(): array
    {
        return ['name' => __('Name on certificate'), 'what' => __('For'), 'id' => __('Given'), 'code' => __('Number'), 'status' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'name' => $one->name, 'what' => $one->title, 'id' => $one->issued_at->translatedFormat('j F Y'), 'code' => $one->code,
            'status' => $one->withdrawn_at ? __('Withdrawn') : __('Valid'),
        ];
    }

    protected function headerActions(): array
    {
        $choices = Course::orderBy('title')->get()->mapWithKeys(fn (Course $one) => ["course:{$one->id}" => __('Course: :name', ['name' => $one->title])])->all()
            + Program::orderBy('title')->get()->mapWithKeys(fn (Program $one) => ["program:{$one->id}" => __('Program: :name', ['name' => $one->title])])->all();

        return [$choices ? Act::form(__('Give a certificate'), '/admin/certificates', [
            Field::make('email', __('Email of their account'), 'email'),
            Field::make('what', __('For'), 'select', $choices),
        ], ['email' => '', 'what' => array_key_first($choices)], submit: __('Give certificate')) : null];
    }

    protected function actions(Model $one): array
    {
        return [
            Act::go(__('View'), "/certificate/{$one->code}", true),
            Act::go(__('Wallet card'), "/certificate/{$one->code}?as=sheet", true),
            Act::form(__('Correct the name'), "/admin/certificates/{$one->id}/name", [
                Field::make('name', __('Name on certificate'), 'text'),
            ], ['name' => $one->name], submit: __('Save')),
            $one->withdrawn_at
                ? Act::send(__('Restore'), "/admin/certificates/{$one->id}/restore")
                : Act::send(__('Withdraw'), "/admin/certificates/{$one->id}", 'delete', __('Withdraw this certificate? Its page will say it was withdrawn.'), true),
        ];
    }

    public function store(Request $request, Certificates $certificates)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'what' => ['required', 'regex:/^(course|program):\d+$/']]);
        $user = User::where('email', mb_strtolower(trim($data['email'])))->first();

        if (! $user) {
            throw ValidationException::withMessages(['email' => __('No account has that email address.')]);
        }

        [$kind, $id] = explode(':', $data['what']);
        $certificate = $certificates->award($kind === 'course' ? Course::findOrFail($id) : Program::findOrFail($id), $user->id);
        $certificate->update(['withdrawn_at' => null]);
        Notice::success(__('Certificate given'));

        return back();
    }

    public function name(Request $request, int $id)
    {
        Certificate::findOrFail($id)->update($request->validate(['name' => ['required', 'string', 'max:200']]));
        Notice::success(__('Saved'));

        return back();
    }

    public function restore(int $id)
    {
        Certificate::findOrFail($id)->update(['withdrawn_at' => null]);
        Notice::success(__('Restored'));

        return back();
    }

    public function destroy(int $id)
    {
        Certificate::findOrFail($id)->update(['withdrawn_at' => now()]);
        Notice::success(__('Withdrawn'));

        return back();
    }

    protected function about(): ?string
    {
        return __('Certificates given out, each with its number.');
    }
}
