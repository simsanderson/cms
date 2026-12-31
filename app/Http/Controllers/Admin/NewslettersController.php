<?php

namespace App\Http\Controllers\Admin;

use App\Support\Today;
use App\Models\Ad;
use App\Models\Newsletter;
use App\Models\Post;
use App\Models\Setting;
use App\Services\CopyMode;
use App\Services\Newsletter\Services;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class NewslettersController extends SimpleController
{
    protected string $model = Newsletter::class;

    protected string $path = '/admin/newsletters';

    protected array $searchable = ['subject'];

    protected array $sortable = ['id', 'subject'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Newsletters');
    }

    protected function newLabel(): string
    {
        return __('New newsletter');
    }

    protected function query(Request $request): Builder
    {
        return Newsletter::query();
    }

    protected function columns(): array
    {
        return ['subject' => __('Subject'), 'posts' => __('Posts'), 'state' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'subject' => $one->subject, 'posts' => count($one->post_ids),
            'state' => match (true) {
                ! $one->sent_at => __('Draft'),
                (bool) $one->send_at?->isFuture() => __('Set for :date', ['date' => $one->send_at->copy()->setTimezone(Today::zone())->translatedFormat('j M Y, H:i')]),
                default => __('Sent :date', ['date' => ($one->send_at ?? $one->sent_at)->translatedFormat('j M Y')]),
            },
        ];
    }

    protected function actions(Model $one): array
    {
        $url = "{$this->path}/{$one->id}";
        $preview = Act::go(__('Preview'), "$url/preview", true);

        // Once the service has it, it is changed there.
        if ($one->sent_at) {
            return [$preview, Act::delete($url, __('Delete :name?', ['name' => $one->subject]))];
        }

        return [
            $preview,
            Services::ready() ? Act::send(__('Send'), "$url/send", 'post', $one->send_at?->isFuture()
                ? __('Hand this to the email service to send on :date?', ['date' => $one->send_at->copy()->setTimezone(Today::zone())->translatedFormat('j M Y, H:i')])
                : __('Send this to everyone on the list now?')) : null,
            Act::form(__('Edit'), $url, $this->fields(), $this->values($one), 'put', heading: __('Edit :name', ['name' => $one->subject])),
            Act::delete($url, __('Delete :name?', ['name' => $one->subject])),
        ];
    }

    protected function fields(): array
    {
        return [
            Field::make('subject', __('Subject')),
            Field::make('intro', __('Opening words'), 'textarea'),
            ['list' => 'posts'] + Field::make('post_ids', __('Posts'), 'multiselect', help: __('In the order you pick them. Only posts anyone can read are offered.')),
            ['list' => 'ads'] + Field::make('ad_id', __('Ad'), 'select'),
            Field::make('send_at', __('Send at'), 'datetime', help: __('Leave empty to send when you press Send.')),
        ];
    }

    protected function lists(): array
    {
        return [
            'posts' => Post::out()->where('audience', 'all')->latest('published_at')->limit(100)->get(['id', 'title'])
                ->map(fn (Post $post) => ['value' => (string) $post->id, 'label' => $post->title])->all(),
            'ads' => Ad::running()->orderBy('name')->get(['id', 'name'])->map(fn (Ad $ad) => ['value' => (string) $ad->id, 'label' => $ad->name])
                ->prepend(['value' => '', 'label' => __('None')])->all(),
        ];
    }

    protected function values(?Model $one): array
    {
        return [
            'subject' => $one?->subject ?? '', 'intro' => $one?->intro ?? '', 'post_ids' => array_map(strval(...), $one?->post_ids ?? []),
            'ad_id' => (string) $one?->ad_id, 'send_at' => $one?->send_at?->toIso8601String() ?? '',
        ];
    }

    protected function rules(?Model $one): array
    {
        abort_if((bool) $one?->sent_at, 403);

        return [
            'subject' => ['required', 'string', 'max:150'],
            'intro' => ['nullable', 'string', 'max:5000'],
            'post_ids' => ['required', 'array', 'max:30'],
            'post_ids.*' => [Rule::exists('posts', 'id')],
            'ad_id' => ['nullable', 'exists:ads,id'],
            'send_at' => ['nullable', 'date'],
        ];
    }

    protected function prepared(array $data): array
    {
        $data['post_ids'] = array_map(intval(...), $data['post_ids']);
        $data['send_at'] = filled($data['send_at'] ?? null) ? \Illuminate\Support\Carbon::parse($data['send_at'])->setTimezone(config('app.timezone')) : null;

        return $data;
    }

    public function preview(int $id)
    {
        // What the service fills in is left out here.
        return response(str_replace('[[trackingImage]]', '', Newsletter::findOrFail($id)->html()))->header('Content-Security-Policy', "script-src 'none'");
    }

    public function send(int $id)
    {
        abort_unless(Services::ready(), 404);
        $newsletter = Newsletter::findOrFail($id);

        // Its email service holds the list, so nothing here could keep this from real readers.
        if (CopyMode::on()) {
            Notice::error(__('Newsletters are not sent from a test site.'));

            return back();
        }

        if ($newsletter->posts()->isEmpty()) {
            Notice::error(__('None of its posts can be read by everyone.'));

            return back();
        }

        // Claimed first, so that two presses cannot send it twice.
        if (! Newsletter::whereKey($id)->whereNull('sent_at')->update(['sent_at' => now()])) {
            return back();
        }

        $saved = Setting::group('newsletter');

        try {
            Services::current()->deliver($newsletter, $saved['list'], $saved['from'], $saved['from_name'] ?? config('app.name'));
            Notice::success($newsletter->send_at?->isFuture() ? __('Set to be sent') : __('Sent'));
        } catch (\Throwable $e) {
            Newsletter::whereKey($id)->update(['sent_at' => null]);
            report($e);
            Notice::error($e instanceof RuntimeException ? $e->getMessage() : __('It could not be sent.'));
        }

        return back();
    }

    protected function about(): ?string
    {
        return __('Emails sent to the people on your list.');
    }
}
